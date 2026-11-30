# Magento 2 Semantic Search

Natural-language product search for Magento 2. Every product is turned into a vector with a SentenceTransformers model when it is indexed; a search embeds only the query and runs a k-NN vector search in OpenSearch, so products are found by meaning even when they share no keyword with the query. A hybrid mode mixes vector similarity with BM25 keyword relevance.

![Magento](https://img.shields.io/badge/Magento-2.4.7-ee672f?logo=magento&logoColor=white)
![PHP](https://img.shields.io/badge/PHP-8.1+-777bb4?logo=php&logoColor=white)
![Python](https://img.shields.io/badge/Python-FastAPI-009688?logo=fastapi&logoColor=white)
![OpenSearch](https://img.shields.io/badge/OpenSearch-k--NN-005eb8?logo=opensearch&logoColor=white)

## How it works

```text
Storefront search ──► Viet_SemanticSearch (Magento plugin on the search layer)
                          │  HTTP: POST /semantic-search
                          ▼
                     langchain-service (FastAPI)
                          │  embed the query (all-MiniLM-L6-v2, 384 dimensions)
                          ▼
                     OpenSearch  (knn_vector, HNSW, cosine)
                          │  semantic_only: k-NN filtered by status / visibility / store
                          │  hybrid:        k-NN + BM25 (name^3, description^2, content)
                          │  product IDs ordered by score
                          ▼
Magento product collection ◄── results page
```

Products are kept in sync automatically: save and delete observers push changes to the service, which embeds the product text (name, description, categories, attributes) and stores the vector with the document. A CLI command re-indexes the whole catalog in batches.

## Repository layout

| Folder | Content |
|---|---|
| [`magento-module/`](magento-module) | `Viet_SemanticSearch` module: search plugin, OpenSearch adapter, sync service, product observers, admin config, CLI command. Detailed docs in its [README](magento-module/README.md) (Vietnamese). |
| [`langchain-service/`](langchain-service) | FastAPI service: embeddings, k-NN / hybrid search and product indexing. Docs in its [README](langchain-service/README.md). |

## Features

- **Vector search (k-NN)**: products are matched by meaning, not by shared keywords.
- **Hybrid mode**: vector similarity plus BM25 keyword relevance, selected in the admin.
- **Store-aware**: only enabled, visible products of the current store are returned.
- **Automatic sync** on product save and delete, plus a bulk sync command.
- **Fallback**: if the service is down, Magento's default search takes over.
- **Admin settings**: enable/disable, search mode, service URL, timeout, max results, fallback.
- **Safe by default**: IDs from the service are cast to integers before they reach SQL, and the service is called once per search (no extra health request).

## Roadmap

- Score normalisation for hybrid mode (OpenSearch search pipelines)
- Multilingual embedding model option for Vietnamese catalogs
- Authentication between Magento and the service

## Quick start

**1. Start the search service** (needs OpenSearch 2.x with the k-NN plugin, which ships with the default distribution, reachable at `OPENSEARCH_HOST:OPENSEARCH_PORT`)

```bash
cd langchain-service
docker compose up -d          # or ./start.sh to run it with a local Python env
./test_api.sh                 # smoke-test the endpoints
```

The embedding model is downloaded into `langchain-service/models/` on first start. The service creates the `magento_products_v2` index (vector mapping) if it does not exist; change it with `INDEX_NAME`.

**2. Install the Magento module**

```bash
mkdir -p <magento-root>/app/code/Viet
cp -r magento-module <magento-root>/app/code/Viet/SemanticSearch
cd <magento-root>
bin/magento module:enable Viet_SemanticSearch
bin/magento setup:upgrade && bin/magento cache:flush
```

**3. Configure and index**

- Admin: **Stores > Configuration > Vendor Extensions > Semantic Search**: enable it, choose **Semantic only** or **Hybrid**, and set the service URL (for example `http://localhost:8000`).
- Index the catalog: `bin/magento semantic-search:product:sync` (run it again after upgrading from 1.x: the new index stores vectors)

## Service API

| Method | Path | Purpose |
|---|---|---|
| GET | `/health` | Service and OpenSearch status |
| POST | `/semantic-search` | `{query, max_results, store_id, mode}` → product IDs ordered by relevance |
| POST | `/product/index` | Embed and index (or update) one product |
| POST | `/product/bulk-index` | Embed and index many products (batched encoding) |
| POST | `/product/delete` | Remove a product from the index |
| GET | `/stats` | Index statistics |

## Tech stack

Magento 2.4.7 · PHP · Python · FastAPI · SentenceTransformers (`all-MiniLM-L6-v2`) · OpenSearch · Docker
