"""
FastAPI service for Magento 2 semantic search.

Products are embedded once, at index time, and stored in OpenSearch as `knn_vector`.
A search embeds only the query and runs a k-NN query (semantic_only) or a k-NN + BM25
query (hybrid), filtered by status, visibility and store.
"""

import logging
import os
import time
from datetime import datetime
from typing import List, Literal, Optional

from fastapi import FastAPI, HTTPException
from fastapi.middleware.cors import CORSMiddleware
from opensearchpy import NotFoundError, OpenSearch, RequestsHttpConnection
from pydantic import BaseModel, Field
from sentence_transformers import SentenceTransformer

logging.basicConfig(level=logging.INFO)
logger = logging.getLogger(__name__)

MODEL_NAME = os.getenv("EMBEDDING_MODEL", "all-MiniLM-L6-v2")
# A new index name per mapping version: an old text-only index is left untouched,
# and the new one is filled by re-running the Magento sync command.
INDEX_NAME = os.getenv("INDEX_NAME", "magento_products_v2")
MAX_CANDIDATES = 200

app = FastAPI(
    title="Magento Semantic Search API",
    description="Vector (k-NN) and hybrid product search for Magento 2",
    version="2.0.0",
)

app.add_middleware(
    CORSMiddleware,
    allow_origins=os.getenv("CORS_ALLOW_ORIGINS", "").split(",") if os.getenv("CORS_ALLOW_ORIGINS") else [],
    allow_methods=["GET", "POST"],
    allow_headers=["Content-Type", "Accept"],
)

embeddings: Optional[SentenceTransformer] = None
opensearch_client: Optional[OpenSearch] = None


class SearchRequest(BaseModel):
    query: str
    max_results: int = Field(50, ge=1, le=MAX_CANDIDATES)
    store_id: Optional[int] = 0
    mode: Literal["semantic_only", "hybrid"] = "semantic_only"


class ProductData(BaseModel):
    id: int
    sku: str
    name: str
    description: Optional[str] = ""
    content: str
    price: Optional[float] = 0.0
    category_names: Optional[List[str]] = []
    store_id: Optional[int] = 0
    status: Optional[int] = 1
    visibility: Optional[int] = 4
    updated_at: Optional[str] = None


class BulkIndexRequest(BaseModel):
    products: List[ProductData]


class DeleteRequest(BaseModel):
    id: int


def embed(texts: List[str]) -> List[List[float]]:
    """Encode texts into unit-length vectors (cosine similarity == dot product)."""
    vectors = embeddings.encode(texts, batch_size=32, normalize_embeddings=True, show_progress_bar=False)
    return [vector.tolist() for vector in vectors]


def build_document(product: ProductData, vector: List[float]) -> dict:
    return {
        "id": product.id,
        "sku": product.sku,
        "name": product.name,
        "description": product.description,
        "content": product.content,
        "price": product.price,
        "category_names": product.category_names,
        "store_id": product.store_id,
        "status": product.status,
        "visibility": product.visibility,
        "updated_at": product.updated_at or datetime.utcnow().isoformat(),
        "embedding": vector,
    }


def require_ready() -> None:
    if embeddings is None or opensearch_client is None:
        raise HTTPException(status_code=503, detail="Service is not ready")


@app.on_event("startup")
def startup_event() -> None:
    global embeddings, opensearch_client

    try:
        logger.info("Loading embedding model %s", MODEL_NAME)
        embeddings = SentenceTransformer(MODEL_NAME, cache_folder="./models")

        opensearch_client = OpenSearch(
            hosts=[{
                "host": os.getenv("OPENSEARCH_HOST", "localhost"),
                "port": int(os.getenv("OPENSEARCH_PORT", "9200")),
            }],
            http_compress=True,
            connection_class=RequestsHttpConnection,
            timeout=30,
            max_retries=3,
            retry_on_timeout=True,
            use_ssl=False,
            verify_certs=False,
        )
        info = opensearch_client.info()
        logger.info("Connected to OpenSearch %s", info["version"]["number"])
        create_index_if_not_exists()
    except Exception as e:
        logger.error("Startup error: %s", e)
        logger.warning("Service started without OpenSearch; search and indexing return 503 until it is reachable")


def create_index_if_not_exists() -> None:
    if opensearch_client.indices.exists(index=INDEX_NAME):
        return

    dimension = embeddings.get_sentence_embedding_dimension()
    logger.info("Creating index %s (vector dimension %d)", INDEX_NAME, dimension)
    opensearch_client.indices.create(index=INDEX_NAME, body={
        "settings": {
            "index": {
                "knn": True,
                "number_of_shards": 1,
                "number_of_replicas": 0,
            }
        },
        "mappings": {
            "properties": {
                "id": {"type": "integer"},
                "sku": {"type": "keyword"},
                "name": {"type": "text"},
                "description": {"type": "text"},
                "content": {"type": "text"},
                "price": {"type": "float"},
                "category_names": {"type": "keyword"},
                "store_id": {"type": "integer"},
                "status": {"type": "integer"},
                "visibility": {"type": "integer"},
                "updated_at": {"type": "date"},
                "embedding": {
                    "type": "knn_vector",
                    "dimension": dimension,
                    "method": {
                        "name": "hnsw",
                        "engine": "lucene",
                        "space_type": "cosinesimil",
                    },
                },
            }
        },
    })


def search_filters(store_id: Optional[int]) -> List[dict]:
    filters = [
        {"term": {"status": 1}},
        {"range": {"visibility": {"gte": 2}}},
    ]
    if store_id:
        filters.append({"term": {"store_id": store_id}})

    return filters


def build_search_body(request: SearchRequest, query_vector: List[float]) -> dict:
    filters = search_filters(request.store_id)
    k = request.max_results

    if request.mode == "hybrid":
        # k-NN and BM25 both contribute to the score; filters apply to both.
        return {
            "size": k,
            "_source": ["id"],
            "query": {
                "bool": {
                    "should": [
                        {"knn": {"embedding": {"vector": query_vector, "k": k}}},
                        {
                            "multi_match": {
                                "query": request.query,
                                "fields": ["name^3", "description^2", "content"],
                            }
                        },
                    ],
                    "filter": filters,
                    "minimum_should_match": 1,
                }
            },
        }

    # semantic_only: pure vector search; the Lucene engine applies the filter during the k-NN search.
    return {
        "size": k,
        "_source": ["id"],
        "query": {
            "knn": {
                "embedding": {
                    "vector": query_vector,
                    "k": k,
                    "filter": {"bool": {"filter": filters}},
                }
            }
        },
    }


@app.get("/health")
def health_check():
    try:
        require_ready()
        opensearch_client.info()
    except HTTPException:
        raise
    except Exception as e:
        logger.error("Health check failed: %s", e)
        raise HTTPException(status_code=503, detail="Service unavailable")

    return {
        "status": "healthy",
        "timestamp": datetime.utcnow().isoformat(),
        "index": INDEX_NAME,
        "model": MODEL_NAME,
    }


@app.post("/semantic-search")
def semantic_search(request: SearchRequest):
    require_ready()
    if not request.query.strip():
        raise HTTPException(status_code=400, detail="Query cannot be empty")

    start_time = time.time()
    try:
        query_vector = embed([request.query])[0]
        response = opensearch_client.search(index=INDEX_NAME, body=build_search_body(request, query_vector))
    except Exception as e:
        logger.error("Search error: %s", e)
        raise HTTPException(status_code=500, detail="Search failed")

    hits = response["hits"]["hits"]
    product_ids = [int(hit["_source"]["id"]) for hit in hits]
    query_time = round(time.time() - start_time, 3)
    logger.info("Search '%s' (%s): %d results in %.3fs", request.query, request.mode, len(product_ids), query_time)

    return {
        "product_ids": product_ids,
        "total": len(product_ids),
        "mode": request.mode,
        "query_time": query_time,
        "max_score": response["hits"]["max_score"] or 0,
    }


@app.post("/product/index")
def index_product(product: ProductData):
    require_ready()
    try:
        vector = embed([product.content])[0]
        response = opensearch_client.index(
            index=INDEX_NAME,
            id=product.id,
            body=build_document(product, vector),
            refresh=True,
        )
    except Exception as e:
        logger.error("Indexing error for product %s: %s", product.id, e)
        raise HTTPException(status_code=500, detail="Indexing failed")

    return {"status": "indexed", "id": product.id, "result": response["result"]}


@app.post("/product/bulk-index")
def bulk_index_products(request: BulkIndexRequest):
    require_ready()
    start_time = time.time()
    try:
        vectors = embed([product.content for product in request.products])
        bulk_body = []
        for product, vector in zip(request.products, vectors):
            bulk_body.append({"index": {"_index": INDEX_NAME, "_id": product.id}})
            bulk_body.append(build_document(product, vector))

        response = opensearch_client.bulk(body=bulk_body, refresh=True)
    except Exception as e:
        logger.error("Bulk indexing error: %s", e)
        raise HTTPException(status_code=500, detail="Bulk indexing failed")

    errors = 0
    for item in response.get("items", []):
        result = item.get("index", {})
        if "error" in result:
            errors += 1
            logger.error("Bulk index error for product %s: %s", result.get("_id"), result["error"])

    processing_time = round(time.time() - start_time, 3)
    logger.info("Bulk indexed %d products in %.3fs, %d errors", len(request.products), processing_time, errors)

    return {
        "status": "completed",
        "total": len(request.products),
        "errors": errors,
        "processing_time": processing_time,
    }


@app.post("/product/delete")
def delete_product(request: DeleteRequest):
    require_ready()
    try:
        response = opensearch_client.delete(index=INDEX_NAME, id=request.id, refresh=True)
    except NotFoundError:
        logger.warning("Product %s not found for deletion", request.id)
        return {"status": "not_found", "id": request.id}
    except Exception as e:
        logger.error("Deletion error for product %s: %s", request.id, e)
        raise HTTPException(status_code=500, detail="Deletion failed")

    return {"status": "deleted", "id": request.id, "result": response["result"]}


@app.get("/stats")
def get_stats():
    require_ready()
    try:
        stats = opensearch_client.indices.stats(index=INDEX_NAME)
        count = opensearch_client.count(index=INDEX_NAME)
    except Exception as e:
        logger.error("Stats error: %s", e)
        raise HTTPException(status_code=500, detail="Stats retrieval failed")

    return {
        "index": INDEX_NAME,
        "total_documents": count["count"],
        "index_size": stats["indices"][INDEX_NAME]["total"]["store"]["size_in_bytes"],
    }


@app.get("/debug/products")
def debug_products():
    require_ready()
    try:
        response = opensearch_client.search(index=INDEX_NAME, body={
            "query": {"match_all": {}},
            "size": 10,
            "_source": ["id", "name", "sku", "content"],
        })
    except Exception as e:
        logger.error("Debug error: %s", e)
        raise HTTPException(status_code=500, detail="Debug failed")

    return {
        "total_indexed": response["hits"]["total"]["value"],
        "sample_products": [
            {
                "id": hit["_source"].get("id"),
                "name": hit["_source"].get("name"),
                "sku": hit["_source"].get("sku"),
                "content_length": len(hit["_source"].get("content", "")),
            }
            for hit in response["hits"]["hits"]
        ],
    }


if __name__ == "__main__":
    import uvicorn

    uvicorn.run("main:app", host="0.0.0.0", port=8000, log_level="info")
