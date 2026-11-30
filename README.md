# Magento 2 Semantic Search

Semantic re-ranking for Magento 2 product search. The Magento module sends the shopper's query to a small Python service: it fetches keyword (BM25) candidates from OpenSearch, then re-ranks them by meaning with a SentenceTransformers model, so the most relevant products come first instead of the ones that only repeat the keyword.

![Magento](https://img.shields.io/badge/Magento-2.4.7-ee672f?logo=magento&logoColor=white)
![PHP](https://img.shields.io/badge/PHP-8.1+-777bb4?logo=php&logoColor=white)
![Python](https://img.shields.io/badge/Python-FastAPI-009688?logo=fastapi&logoColor=white)
![OpenSearch](https://img.shields.io/badge/OpenSearch-BM25-005eb8?logo=opensearch&logoColor=white)

## How it works

```text
Storefront search ──► Viet_SemanticSearch (Magento plugin on the search layer)
                          │  HTTP: POST /semantic-search
                          ▼
                     langchain-service (FastAPI)
                          │  1. BM25 candidates (name, description, content)
                          ▼
                     OpenSearch
                          │  2. re-rank by cosine similarity (all-MiniLM-L6-v2)
                          │  product IDs in semantic order
                          ▼
Magento product collection ◄── results page
```

Products are kept in sync automatically: save and delete observers push changes to the service, and a CLI command re-indexes the whole catalog.

## Repository layout

| Folder | Content |
|---|---|
| [`magento-module/`](magento-module) | `Viet_SemanticSearch` module: search plugin, OpenSearch adapter, sync service, product observers, admin config, CLI command. Detailed docs in its [README](magento-module/README.md) (Vietnamese). |
| [`langchain-service/`](langchain-service) | FastAPI service: product indexing, BM25 candidate search and semantic re-ranking. Docs in its [README](langchain-service/README.md). |

## Features

- **Semantic re-ranking**: keyword candidates are re-ordered by how close their meaning is to the query.
- **Store-aware**: only enabled, visible products of the current store are returned.
- **Automatic sync** on product save and delete, plus a bulk sync command.
- **Fallback**: if the service is down, Magento's default search takes over.
- **Admin settings**: enable/disable, service URL, timeout, max results, fallback.

## Roadmap

- True vector retrieval (OpenSearch k-NN) so products can be found even without shared keywords
- Wire the existing "Hybrid" admin option to a weighted BM25 + vector score
- Store product embeddings at index time instead of encoding candidates per query

## Quick start

**1. Start the search service** (needs OpenSearch reachable at `OPENSEARCH_HOST:OPENSEARCH_PORT`)

```bash
cd langchain-service
docker compose up -d          # or ./start.sh to run it with a local Python env
./test_api.sh                 # smoke-test the endpoints
```

The embedding model is downloaded into `langchain-service/models/` on first start.

**2. Install the Magento module**

```bash
mkdir -p <magento-root>/app/code/Viet
cp -r magento-module <magento-root>/app/code/Viet/SemanticSearch
cd <magento-root>
bin/magento module:enable Viet_SemanticSearch
bin/magento setup:upgrade && bin/magento cache:flush
```

**3. Configure and index**

- Admin: **Stores > Configuration > Vendor Extensions > Semantic Search**: enable it and set the service URL (for example `http://localhost:8000`).
- Index the catalog: `bin/magento semantic-search:product:sync`

## Service API

| Method | Path | Purpose |
|---|---|---|
| GET | `/health` | Service and OpenSearch status |
| POST | `/semantic-search` | Search a query and return product IDs in semantic order |
| POST | `/product/index` | Index or update one product |
| POST | `/product/bulk-index` | Index many products |
| POST | `/product/delete` | Remove a product from the index |
| GET | `/stats` | Index statistics |

## Tech stack

Magento 2.4.7 · PHP · Python · FastAPI · SentenceTransformers (`all-MiniLM-L6-v2`) · OpenSearch · Docker
