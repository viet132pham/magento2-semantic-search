#!/bin/bash

# Test script for Semantic Search API
API_URL="http://localhost:8001"

echo "🧪 Testing Semantic Search API..."
echo "=================================="
echo "API URL: $API_URL"
echo ""

# Function to test endpoint
test_endpoint() {
    local name="$1"
    local method="$2"
    local endpoint="$3"
    local data="$4"
    
    echo "Testing: $name"
    echo "Endpoint: $method $endpoint"
    
    if [ "$method" = "GET" ]; then
        response=$(curl -s -w "HTTPSTATUS:%{http_code}" "$API_URL$endpoint")
    else
        response=$(curl -s -w "HTTPSTATUS:%{http_code}" -X "$method" "$API_URL$endpoint" \
            -H "Content-Type: application/json" \
            -d "$data")
    fi
    
    http_code=$(echo "$response" | tr -d '\n' | sed -e 's/.*HTTPSTATUS://')
    body=$(echo "$response" | sed -e 's/HTTPSTATUS\:.*//g')
    
    if [ "$http_code" -eq 200 ]; then
        echo "✅ Status: $http_code"
        echo "$body" | jq '.' 2>/dev/null || echo "$body"
    else
        echo "❌ Status: $http_code"
        echo "$body"
    fi
    echo ""
}

# 1. Health Check
test_endpoint "Health Check" "GET" "/health"

# 2. Stats (might fail if no index yet)
test_endpoint "Statistics" "GET" "/stats"

# 3. Index a sample product
test_endpoint "Index Sample Product" "POST" "/product/index" '{
    "id": 1001,
    "sku": "TEST-PHONE-001",
    "name": "iPhone 15 Pro Max",
    "description": "Điện thoại thông minh cao cấp với camera 48MP",
    "content": "iPhone 15 Pro Max điện thoại thông minh cao cấp camera 48MP chụp ảnh đẹp chip A17 Pro hiệu năng mạnh mẽ màn hình Super Retina XDR",
    "price": 1299.99,
    "category_names": ["Electronics", "Smartphones", "Apple"],
    "store_id": 1,
    "status": 1,
    "visibility": 4
}'

# 4. Index another sample product
test_endpoint "Index Another Product" "POST" "/product/index" '{
    "id": 1002,
    "sku": "TEST-PHONE-002", 
    "name": "Samsung Galaxy S24 Ultra",
    "description": "Smartphone cao cấp với camera zoom 100x",
    "content": "Samsung Galaxy S24 Ultra smartphone cao cấp camera zoom 100x chụp ảnh siêu nét bút S Pen màn hình Dynamic AMOLED",
    "price": 1199.99,
    "category_names": ["Electronics", "Smartphones", "Samsung"],
    "store_id": 1,
    "status": 1,
    "visibility": 4
}'

# Wait for indexing
echo "⏳ Waiting for indexing to complete..."
sleep 3

# 5. Test semantic search - Vietnamese query
test_endpoint "Semantic Search (Vietnamese)" "POST" "/semantic-search" '{
    "query": "điện thoại chụp ảnh đẹp",
    "max_results": 10,
    "store_id": 1
}'

# 6. Test semantic search - English query
test_endpoint "Semantic Search (English)" "POST" "/semantic-search" '{
    "query": "smartphone with good camera",
    "max_results": 5,
    "store_id": 1
}'

# 7. Test semantic search - specific features
test_endpoint "Semantic Search (Features)" "POST" "/semantic-search" '{
    "query": "phone with zoom camera",
    "max_results": 3
}'

# 7b. Test hybrid mode (k-NN + BM25)
test_endpoint "Hybrid Search" "POST" "/semantic-search" '{
    "query": "smartphone with good camera",
    "max_results": 5,
    "store_id": 1,
    "mode": "hybrid"
}'

# 8. Bulk indexing test
test_endpoint "Bulk Index Products" "POST" "/product/bulk-index" '{
    "products": [
        {
            "id": 1003,
            "sku": "TEST-LAPTOP-001",
            "name": "MacBook Pro M3",
            "description": "Laptop chuyên nghiệp cho developers",
            "content": "MacBook Pro M3 laptop chuyên nghiệp cho developers lập trình viên chip M3 hiệu năng cao màn hình Retina",
            "price": 1999.99,
            "category_names": ["Electronics", "Laptops", "Apple"],
            "store_id": 1,
            "status": 1,
            "visibility": 4
        },
        {
            "id": 1004,
            "sku": "TEST-WATCH-001",
            "name": "Apple Watch Ultra 2",
            "description": "Smartwatch thể thao chống nước",
            "content": "Apple Watch Ultra 2 smartwatch thể thao chống nước GPS theo dõi sức khỏe chạy bộ bơi lội",
            "price": 799.99,
            "category_names": ["Electronics", "Smartwatch", "Apple"],
            "store_id": 1,
            "status": 1,
            "visibility": 4
        }
    ]
}'

# Wait and get final stats
sleep 2
test_endpoint "Final Statistics" "GET" "/stats"

# 9. Test delete product
test_endpoint "Delete Product" "POST" "/product/delete" '{
    "id": 1004
}'

echo "✅ All API tests completed!"
echo ""
echo "📊 Summary:"
echo "  - Health check completed"
echo "  - Product indexing tested"
echo "  - Semantic search tested (Vietnamese & English)"
echo "  - Bulk operations tested"
echo "  - Product deletion tested"
echo ""
echo "🔗 Next steps:"
echo "  1. Configure Magento Admin with API URL: $API_URL"
echo "  2. Enable semantic search in Magento"
echo "  3. Run product sync: php bin/magento semantic-search:product:sync"
echo ""
