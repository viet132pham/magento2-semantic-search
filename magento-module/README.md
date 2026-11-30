# Magento 2 Semantic Search Module

## Tổng quan

Module **Viet_SemanticSearch** cho phép tìm kiếm sản phẩm bằng ngôn ngữ tự nhiên và semantic search thay vì chỉ khớp từ khóa truyền thống.

## Kiến trúc

```
[Magento 2 Frontend] 
    ↓ (search query)
[Semantic Search Plugin]
    ↓ (HTTP request)
[LangChain FastAPI Service]
    ↓ (vector search)
[OpenSearch/Elasticsearch]
    ↓ (product_ids)
[Magento Product Collection]
    ↓ (product data)
[Search Results Page]
```

## Tính năng

- ✅ **Semantic Search**: Tìm kiếm theo ngữ nghĩa thay vì từ khóa
- ✅ **Hybrid Mode**: Kết hợp semantic + keyword search
- ✅ **Auto Sync**: Tự động đồng bộ khi sản phẩm thay đổi
- ✅ **Bulk Sync**: Command line để sync toàn bộ sản phẩm
- ✅ **Fallback**: Tự động chuyển về search mặc định khi có lỗi
- ✅ **Admin Config**: Cấu hình đầy đủ từ admin panel

## Cài đặt

### 1. Cài đặt Module Magento 2

```bash
# Copy module vào thư mục code
mkdir -p app/code/Viet && cp -r magento-module app/code/Viet/SemanticSearch

# Enable module
php bin/magento module:enable Viet_SemanticSearch

# Run setup
php bin/magento setup:upgrade
php bin/magento setup:di:compile
php bin/magento cache:flush
```

### 2. Cấu hình Admin

Đi tới: **Stores > Configuration > Vendor Extensions > Semantic Search**

- **Enable Semantic Search**: Yes
- **Search Mode**: 
  - `Semantic Only`: Chỉ dùng semantic search
  - `Hybrid`: Kết hợp semantic + keyword
- **LangChain API URL**: `http://your-api-server:8000`
- **API Timeout**: `10` seconds
- **Maximum Results**: `50`
- **Fallback to Default Search**: Yes

### 3. Sync dữ liệu sản phẩm

```bash
# Sync toàn bộ sản phẩm
php bin/magento semantic-search:product:sync

# Sync với batch size tùy chỉnh
php bin/magento semantic-search:product:sync --batch-size=100

# Sync cho store cụ thể
php bin/magento semantic-search:product:sync --store-id=1
```

## LangChain FastAPI Service

### Cài đặt Python Service

```python
# requirements.txt
fastapi==0.104.1
uvicorn==0.24.0
langchain==0.0.350
sentence-transformers==2.2.2
opensearch-py==2.4.0
python-multipart==0.0.6
```

### API Endpoints

#### 1. Health Check
```http
GET /health
```

#### 2. Semantic Search
```http
POST /semantic-search
Content-Type: application/json

{
    "query": "giày chạy bộ thoáng khí cho nam",
    "max_results": 50,
    "store_id": 1
}
```

**Response:**
```json
{
    "product_ids": [123, 456, 789],
    "total": 3,
    "query_time": 0.25
}
```

#### 3. Index Product
```http
POST /product/index
Content-Type: application/json

{
    "id": 123,
    "name": "Nike Air Max",
    "description": "Giày chạy bộ thoáng khí...",
    "content": "Nike Air Max giày chạy bộ thoáng khí...",
    "sku": "NIKE-001",
    "price": 2500000
}
```

#### 4. Bulk Index
```http
POST /product/bulk-index
Content-Type: application/json

{
    "products": [
        {
            "id": 123,
            "name": "Product 1",
            "content": "..."
        },
        {
            "id": 124,
            "name": "Product 2", 
            "content": "..."
        }
    ]
}
```

#### 5. Delete Product
```http
POST /product/delete
Content-Type: application/json

{
    "id": 123
}
```

### Mẫu Python Service

```python
# main.py
from fastapi import FastAPI, HTTPException
from langchain.embeddings import SentenceTransformerEmbeddings
from opensearchpy import OpenSearch
import json

app = FastAPI()

# Initialize embedding model
embeddings = SentenceTransformerEmbeddings(model_name="all-MiniLM-L6-v2")

# OpenSearch client
opensearch_client = OpenSearch([
    {'host': 'localhost', 'port': 9200}
])

@app.get("/health")
async def health_check():
    return {"status": "healthy"}

@app.post("/semantic-search")
async def semantic_search(request: dict):
    query = request.get("query", "")
    max_results = request.get("max_results", 50)
    
    # Generate embedding for query
    query_vector = embeddings.embed_query(query)
    
    # Search in OpenSearch
    search_body = {
        "query": {
            "knn": {
                "content_vector": {
                    "vector": query_vector,
                    "k": max_results
                }
            }
        },
        "_source": ["id"]
    }
    
    response = opensearch_client.search(
        index="magento_products",
        body=search_body
    )
    
    product_ids = [hit["_source"]["id"] for hit in response["hits"]["hits"]]
    
    return {
        "product_ids": product_ids,
        "total": len(product_ids)
    }

@app.post("/product/index")
async def index_product(product: dict):
    # Generate embedding for product content
    content = product.get("content", "")
    content_vector = embeddings.embed_query(content)
    
    # Index in OpenSearch
    doc = {**product, "content_vector": content_vector}
    
    response = opensearch_client.index(
        index="magento_products",
        id=product["id"],
        body=doc
    )
    
    return {"status": "indexed", "id": product["id"]}

if __name__ == "__main__":
    import uvicorn
    uvicorn.run(app, host="0.0.0.0", port=8000)
```

### Chạy Service

```bash
# Install dependencies
pip install -r requirements.txt

# Run server
uvicorn main:app --host 0.0.0.0 --port 8000 --reload
```

## Cách hoạt động

### 1. Khi khách hàng search

1. Khách hàng nhập: `"giày chạy bộ thoáng khí"`
2. Plugin intercept search request
3. Gửi query tới LangChain API
4. API convert query → embedding vector
5. Tìm kiếm vector tương tự trong OpenSearch
6. Trả về danh sách `product_ids`
7. Magento load products từ database
8. Hiển thị kết quả

### 2. Khi sản phẩm thay đổi

1. Admin save/delete product
2. Observer bắt event
3. Gửi dữ liệu sản phẩm tới API
4. API tạo embedding và index vào OpenSearch

## Troubleshooting

### 1. API không kết nối được
```bash
# Check API status
curl http://localhost:8000/health

# Check Magento logs
tail -f var/log/debug.log | grep "Semantic"
```

### 2. Không có kết quả search
- Kiểm tra đã sync sản phẩm chưa
- Kiểm tra API endpoint đúng chưa
- Kiểm tra OpenSearch có dữ liệu không

### 3. Performance issues
- Tăng batch size khi sync
- Optimize embedding model
- Scale API service

## File Structure

```
app/code/Vendor/SemanticSearch/
├── Console/Command/
│   └── ProductSyncCommand.php
├── Helper/
│   └── Config.php
├── Model/Config/Source/
│   └── SearchMode.php
├── Observer/
│   ├── ProductSaveObserver.php
│   └── ProductDeleteObserver.php
├── Plugin/
│   └── SearchResultPlugin.php
├── Service/
│   ├── SemanticSearchService.php
│   └── ProductSyncService.php
├── etc/
│   ├── acl.xml
│   ├── config.xml
│   ├── di.xml
│   ├── events.xml
│   ├── module.xml
│   └── adminhtml/
│       └── system.xml
└── registration.php
```

## Tác giả

Phạm Tuấn Việt
