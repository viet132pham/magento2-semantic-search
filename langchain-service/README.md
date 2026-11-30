# 🚀 Semantic Search Service - Ready to Go!

## Quick Start (3 commands)

```bash
cd langchain-service

# 1. Start service
./start.sh

# 2. Test API
./test_api.sh

# 3. View logs (in another terminal)
./logs.sh
```

## 📊 Service Info

- **API URL**: http://localhost:8001
- **Health Check**: http://localhost:8001/health
- **API Docs**: http://localhost:8001/docs
- **OpenSearch**: Using existing container (port 9200)

## 🛠️ Commands

| Command | Description |
|---------|-------------|
| `./start.sh` | Start the service |
| `./stop.sh` | Stop the service |
| `./logs.sh` | View live logs |
| `./test_api.sh` | Run API tests |

## 🔧 Magento Configuration

1. **Enable Module**:
   ```bash
   cd ../  # Back to Magento root
   php bin/magento module:enable Vendor_SemanticSearch
   php bin/magento setup:upgrade
   php bin/magento cache:flush
   ```

2. **Admin Config**:
   - Go to: Stores > Configuration > Vendor Extensions > Semantic Search
   - Enable: Yes
   - API URL: `http://localhost:8001`
   - Search Mode: Semantic Only
   - Fallback: Yes

3. **Sync Products**:
   ```bash
   php bin/magento semantic-search:product:sync --batch-size=50
   ```

## 🧪 Testing

```bash
# Test search (after sync)
curl -X POST http://localhost:8001/semantic-search \
  -H "Content-Type: application/json" \
  -d '{"query": "điện thoại chụp ảnh đẹp", "max_results": 5}'
```

## 📝 Logs & Debugging

```bash
# Service logs
./logs.sh

# Container status
docker ps | grep semantic

# OpenSearch health
curl http://localhost:9200/_cluster/health?pretty

# Magento logs
tail -f ../var/log/debug.log | grep "Semantic"
```

## 🔍 Troubleshooting

| Issue | Solution |
|-------|----------|
| Port 8001 busy | Change port in docker-compose.yml |
| OpenSearch connection failed | Check `docker ps \| grep opensearch` |
| No search results | Run product sync first |
| API timeout | Increase timeout in Magento admin |

## 🎯 What's Working

✅ FastAPI service on port 8001  
✅ Connected to existing OpenSearch  
✅ Sentence transformer embeddings  
✅ Vietnamese & English search  
✅ Product CRUD operations  
✅ Health monitoring  
✅ Error handling & fallback  

**🎉 Your semantic search is ready!**