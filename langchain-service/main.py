"""
LangChain FastAPI Service for Magento 2 Semantic Search
"""

from fastapi import FastAPI, HTTPException
from fastapi.middleware.cors import CORSMiddleware
from pydantic import BaseModel
from typing import List, Optional
import logging
import time
import os
import numpy as np
from datetime import datetime

# Embedding imports
from sentence_transformers import SentenceTransformer

# OpenSearch imports
from opensearchpy import OpenSearch, RequestsHttpConnection
import json

# Configure logging
logging.basicConfig(level=logging.INFO)
logger = logging.getLogger(__name__)

# FastAPI app
app = FastAPI(
    title="Magento Semantic Search API",
    description="LangChain-based semantic search service for Magento 2",
    version="1.0.0"
)

# CORS middleware
app.add_middleware(
    CORSMiddleware,
    allow_origins=["*"],
    allow_credentials=True,
    allow_methods=["*"],
    allow_headers=["*"],
)

# Global variables
embeddings = None
opensearch_client = None

# Pydantic models
class SearchRequest(BaseModel):
    query: str
    max_results: Optional[int] = 50
    store_id: Optional[int] = 0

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

@app.on_event("startup")
async def startup_event():
    """Initialize services on startup"""
    global embeddings, opensearch_client
    
    try:
        logger.info("Initializing embedding model...")
        embeddings = SentenceTransformer(
            "all-MiniLM-L6-v2",
            cache_folder="./models"
        )
        logger.info("Embedding model initialized successfully")
        
        logger.info("Connecting to OpenSearch...")
        # Use environment variables for configuration
        opensearch_host = os.getenv('OPENSEARCH_HOST', 'localhost')
        opensearch_port = int(os.getenv('OPENSEARCH_PORT', '9200'))
        
        opensearch_client = OpenSearch(
            hosts=[{'host': opensearch_host, 'port': opensearch_port}],
            http_compress=True,
            connection_class=RequestsHttpConnection,
            timeout=30,
            max_retries=3,
            retry_on_timeout=True,
            use_ssl=False,
            verify_certs=False
        )
        
        # Test connection
        info = opensearch_client.info()
        logger.info(f"Connected to OpenSearch: {info['version']['number']}")
        
        # Create index if not exists
        await create_index_if_not_exists()
        
    except Exception as e:
        logger.error(f"Startup error: {str(e)}")
        logger.warning("Will continue without OpenSearch - some features may not work")
        # Don't raise error to allow service to start

async def create_index_if_not_exists():
    """Create OpenSearch index if it doesn't exist"""
    index_name = "magento_products"
    
    if not opensearch_client.indices.exists(index=index_name):
        logger.info(f"Creating index: {index_name}")
        
        index_mapping = {
            "mappings": {
                "properties": {
                    "id": {"type": "integer"},
                    "sku": {"type": "keyword"},
                    "name": {"type": "text", "analyzer": "standard"},
                    "description": {"type": "text", "analyzer": "standard"},
                    "content": {"type": "text", "analyzer": "standard"},
                    "price": {"type": "float"},
                    "category_names": {"type": "keyword"},
                    "store_id": {"type": "integer"},
                    "status": {"type": "integer"},
                    "visibility": {"type": "integer"},
                    "updated_at": {"type": "date"}
                }
            },
            "settings": {
                "index": {
                    "number_of_shards": 1,
                    "number_of_replicas": 0
                }
            }
        }
        
        opensearch_client.indices.create(index=index_name, body=index_mapping)
        logger.info(f"Index {index_name} created successfully")

@app.get("/health")
async def health_check():
    """Health check endpoint"""
    try:
        # Test OpenSearch connection
        opensearch_client.info()
        return {
            "status": "healthy",
            "timestamp": datetime.utcnow().isoformat(),
            "services": {
                "embedding_model": "ready" if embeddings else "not_ready",
                "opensearch": "connected"
            }
        }
    except Exception as e:
        logger.error(f"Health check failed: {str(e)}")
        raise HTTPException(status_code=503, detail="Service unavailable")

@app.post("/semantic-search")
async def semantic_search(request: SearchRequest):
    """Perform semantic search"""
    start_time = time.time()
    
    try:
        logger.info(f"Semantic search query: {request.query}")
        
        if not request.query.strip():
            raise HTTPException(status_code=400, detail="Query cannot be empty")
        
        # Generate embedding for query
        query_vector = embeddings.encode(request.query).tolist()
        
        # For now, use text search combined with semantic similarity
        # Get more results for reranking with embeddings
        search_body = {
            "query": {
                "bool": {
                    "should": [
                        {"match": {"name": {"query": request.query, "boost": 3}}},
                        {"match": {"description": {"query": request.query, "boost": 2}}},
                        {"match": {"content": {"query": request.query, "boost": 1}}}
                    ],
                    "filter": [
                        {"term": {"status": 1}},  # Only enabled products
                        {"range": {"visibility": {"gte": 2}}}  # Visible products
                    ],
                    "minimum_should_match": 1
                }
            },
            "size": min(request.max_results * 3, 100),  # Get more for reranking
            "_source": ["id", "name", "sku", "content"]
        }
        
        # Add store filter if specified
        if request.store_id is not None and request.store_id > 0:
            search_body["query"]["bool"]["filter"].append(
                {"term": {"store_id": request.store_id}}
            )
        
        # Execute search
        response = opensearch_client.search(
            index="magento_products",
            body=search_body
        )
        
        # Get initial results
        hits = response["hits"]["hits"]
        
        if not hits:
            return {
                "product_ids": [],
                "total": 0,
                "query_time": round(time.time() - start_time, 3),
                "max_score": 0
            }
        
        # Rerank using semantic similarity
        query_embedding = embeddings.encode(request.query)
        scored_products = []
        
        for hit in hits:
            content = hit["_source"].get("content", "")
            if content:
                content_embedding = embeddings.encode(content)
                # Calculate cosine similarity
                similarity = np.dot(query_embedding, content_embedding) / (
                    np.linalg.norm(query_embedding) * np.linalg.norm(content_embedding)
                )
                scored_products.append({
                    "id": hit["_source"]["id"],
                    "similarity": float(similarity),
                    "text_score": hit["_score"]
                })
            else:
                scored_products.append({
                    "id": hit["_source"]["id"],
                    "similarity": 0.0,
                    "text_score": hit["_score"]
                })
        
        # Sort by semantic similarity
        scored_products.sort(key=lambda x: x["similarity"], reverse=True)
        
        # Extract top product IDs
        product_ids = [p["id"] for p in scored_products[:request.max_results]]
        
        query_time = time.time() - start_time
        
        logger.info(f"Search completed: {len(product_ids)} results in {query_time:.3f}s")
        
        return {
            "product_ids": product_ids,
            "total": len(product_ids),
            "query_time": round(query_time, 3),
            "max_score": response["hits"]["max_score"] if response["hits"]["hits"] else 0
        }
        
    except Exception as e:
        logger.error(f"Search error: {str(e)}")
        raise HTTPException(status_code=500, detail=f"Search failed: {str(e)}")

@app.post("/product/index")
async def index_product(product: ProductData):
    """Index a single product"""
    try:
        logger.info(f"Indexing product: {product.id}")
        
        # Generate embedding for product content
        content_vector = embeddings.encode(product.content).tolist()
        
        # Prepare document (no vector storage for now)
        doc = {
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
            "updated_at": product.updated_at or datetime.utcnow().isoformat()
        }
        
        # Index document
        response = opensearch_client.index(
            index="magento_products",
            id=product.id,
            body=doc,
            refresh=True
        )
        
        logger.info(f"Product {product.id} indexed successfully")
        
        return {
            "status": "indexed",
            "id": product.id,
            "result": response["result"]
        }
        
    except Exception as e:
        logger.error(f"Indexing error for product {product.id}: {str(e)}")
        raise HTTPException(status_code=500, detail=f"Indexing failed: {str(e)}")

@app.post("/product/bulk-index")
async def bulk_index_products(request: BulkIndexRequest):
    """Bulk index multiple products"""
    try:
        logger.info(f"Bulk indexing {len(request.products)} products")
        start_time = time.time()
        
        # Prepare bulk operations
        bulk_body = []
        
        for product in request.products:
            # For now, don't store vectors - just text content
            # Can add vector storage later when OpenSearch supports it
            
            # Index operation
            bulk_body.append({
                "index": {
                    "_index": "magento_products",
                    "_id": product.id
                }
            })
            
            # Document
            bulk_body.append({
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
                "updated_at": product.updated_at or datetime.utcnow().isoformat()
            })
        
        # Execute bulk operation
        response = opensearch_client.bulk(
            body=bulk_body,
            refresh=True
        )
        
        # Debug: Log the full response
        logger.info(f"Bulk response: {response}")
        
        # Count errors and log details
        errors = 0
        successful = 0
        
        for item in response.get("items", []):
            index_result = item.get("index", {})
            if "error" in index_result:
                errors += 1
                logger.error(f"Bulk index error for product {index_result.get('_id', 'unknown')}: {index_result['error']}")
            else:
                successful += 1
        
        logger.info(f"Bulk operation results: {successful} successful, {errors} errors")
        
        processing_time = time.time() - start_time
        
        logger.info(f"Bulk indexing completed: {len(request.products)} products in {processing_time:.3f}s, {errors} errors")
        
        return {
            "status": "completed",
            "total": len(request.products),
            "errors": errors,
            "processing_time": round(processing_time, 3)
        }
        
    except Exception as e:
        logger.error(f"Bulk indexing error: {str(e)}")
        raise HTTPException(status_code=500, detail=f"Bulk indexing failed: {str(e)}")

@app.post("/product/delete")
async def delete_product(request: DeleteRequest):
    """Delete a product from index"""
    try:
        logger.info(f"Deleting product: {request.id}")
        
        response = opensearch_client.delete(
            index="magento_products",
            id=request.id,
            refresh=True
        )
        
        logger.info(f"Product {request.id} deleted successfully")
        
        return {
            "status": "deleted",
            "id": request.id,
            "result": response["result"]
        }
        
    except Exception as e:
        if "not_found" in str(e).lower():
            logger.warning(f"Product {request.id} not found for deletion")
            return {
                "status": "not_found",
                "id": request.id
            }
        else:
            logger.error(f"Deletion error for product {request.id}: {str(e)}")
            raise HTTPException(status_code=500, detail=f"Deletion failed: {str(e)}")

@app.get("/stats")
async def get_stats():
    """Get index statistics"""
    try:
        stats = opensearch_client.indices.stats(index="magento_products")
        count = opensearch_client.count(index="magento_products")
        
        return {
            "total_documents": count["count"],
            "index_size": stats["indices"]["magento_products"]["total"]["store"]["size_in_bytes"],
            "index_status": "active"
        }
        
    except Exception as e:
        logger.error(f"Stats error: {str(e)}")
        raise HTTPException(status_code=500, detail=f"Stats retrieval failed: {str(e)}")

@app.get("/debug/products")
async def debug_products():
    """Debug: Get sample indexed products"""
    try:
        response = opensearch_client.search(
            index="magento_products",
            body={
                "query": {"match_all": {}},
                "size": 10,
                "_source": ["id", "name", "sku", "content"]
            }
        )
        
        products = []
        for hit in response["hits"]["hits"]:
            source = hit["_source"]
            products.append({
                "id": source.get("id"),
                "name": source.get("name"),
                "sku": source.get("sku"),
                "content_length": len(source.get("content", ""))
            })
        
        return {
            "total_indexed": response["hits"]["total"]["value"],
            "sample_products": products
        }
        
    except Exception as e:
        logger.error(f"Debug error: {str(e)}")
        raise HTTPException(status_code=500, detail=f"Debug failed: {str(e)}")

if __name__ == "__main__":
    import uvicorn
    uvicorn.run(
        "main:app",
        host="0.0.0.0",
        port=8000,
        reload=True,
        log_level="info"
    )
