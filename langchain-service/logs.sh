#!/bin/bash

echo "📝 Viewing Semantic Search Service Logs..."
echo "========================================="
echo "Press Ctrl+C to exit"
echo ""

# Check if container is running
if ! docker ps | grep -q langchain-semantic-api; then
    echo "❌ Container 'langchain-semantic-api' is not running"
    echo ""
    echo "Available containers:"
    docker ps --format "table {{.Names}}\t{{.Status}}\t{{.Ports}}"
    exit 1
fi

# Show logs with follow
docker logs -f langchain-semantic-api