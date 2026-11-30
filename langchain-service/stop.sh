#!/bin/bash

echo "🛑 Stopping Semantic Search Service..."

# Stop using docker-compose
docker-compose down

# Clean up image (optional)
read -p "🗑️ Remove Docker image as well? (y/N): " -n 1 -r
echo
if [[ $REPLY =~ ^[Yy]$ ]]; then
    docker rmi semantic-search-api 2>/dev/null || echo "Image not found"
    echo "✅ Image removed"
fi

echo "✅ Semantic Search Service stopped"