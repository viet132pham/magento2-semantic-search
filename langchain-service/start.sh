#!/bin/bash

echo "🚀 Starting Semantic Search Service..."
echo "=================================="

# Check if OpenSearch is accessible
echo "🔍 Checking OpenSearch connection..."
if curl -s http://localhost:9200/_cluster/health > /dev/null; then
    echo "✅ OpenSearch is accessible"
    curl -s http://localhost:9200/_cluster/health | jq '.status' 2>/dev/null || echo "Status: $(curl -s http://localhost:9200/_cluster/health | grep -o '"status":"[^"]*"' | cut -d'"' -f4)"
else
    echo "❌ OpenSearch is not accessible at localhost:9200"
    echo "Please ensure your existing OpenSearch container is running:"
    echo "  docker ps | grep opensearch"
    exit 1
fi

# Stop existing container if running
echo "🧹 Cleaning up existing containers..."
docker stop langchain-semantic-api 2>/dev/null || true
docker rm langchain-semantic-api 2>/dev/null || true

# Build the Docker image
echo "🏗️ Building Docker image..."
docker build -t semantic-search-api . || {
    echo "❌ Docker build failed"
    exit 1
}

# Create logs directory
mkdir -p logs models

echo "🚀 Starting service on port 8001..."
echo "📊 Service URLs:"
echo "  - API Health: http://localhost:8001/health"
echo "  - API Docs: http://localhost:8001/docs"
echo "  - Stats: http://localhost:8001/stats"
echo ""

# Run using docker-compose
echo "🚀 Starting service with docker-compose..."
docker-compose up -d

# Wait for service to start
echo "⏳ Waiting for service to start..."
sleep 5

# Check if container is running
if docker-compose ps | grep -q "Up"; then
    echo "✅ Container is running"
    
    # Wait for health check
    echo "🔍 Checking service health..."
    for i in {1..30}; do
        if curl -s http://localhost:8001/health > /dev/null 2>&1; then
            echo "✅ Service is healthy!"
            echo ""
            echo "🎉 Semantic Search API is ready!"
            echo "📝 View logs: docker logs -f langchain-semantic-api"
            echo "🛑 Stop service: docker stop langchain-semantic-api"
            echo ""
            echo "Next steps:"
            echo "  1. Run tests: ./test_api.sh"
            echo "  2. Configure Magento Admin: http://localhost:8001"
            echo "  3. Sync products: php bin/magento semantic-search:product:sync"
            exit 0
        fi
        echo "⏳ Waiting for health check... ($i/30)"
        sleep 2
    done
    
    echo "❌ Service health check failed"
    echo "📝 Container logs:"
    docker logs langchain-semantic-api
    exit 1
else
    echo "❌ Container failed to start"
    echo "📝 Docker logs:"
    docker logs langchain-semantic-api 2>/dev/null || echo "No logs available"
    exit 1
fi