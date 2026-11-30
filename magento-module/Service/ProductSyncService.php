<?php
/**
 * Product Sync Service
 *
 * @category    Viet
 * @package     Viet_SemanticSearch
 */

namespace Viet\SemanticSearch\Service;

use Magento\Catalog\Model\Product;
use Magento\Framework\HTTP\Client\Curl;
use Magento\Framework\Serialize\Serializer\Json;
use Viet\SemanticSearch\Helper\Config;
use Psr\Log\LoggerInterface;
use Magento\Framework\Exception\LocalizedException;

class ProductSyncService
{
    /**
     * @var Curl
     */
    private $curl;

    /**
     * @var Json
     */
    private $json;

    /**
     * @var Config
     */
    private $config;

    /**
     * @var LoggerInterface
     */
    private $logger;

    /**
     * @param Curl $curl
     * @param Json $json
     * @param Config $config
     * @param LoggerInterface $logger
     */
    public function __construct(
        Curl $curl,
        Json $json,
        Config $config,
        LoggerInterface $logger
    ) {
        $this->curl = $curl;
        $this->json = $json;
        $this->config = $config;
        $this->logger = $logger;
    }

    /**
     * Sync single product to semantic search index
     *
     * @param Product $product
     * @return bool
     */
    public function syncProduct(Product $product)
    {
        if (!$this->config->isEnabled()) {
            return false;
        }

        try {
            $productData = $this->prepareProductData($product);
            return $this->sendProductToApi($productData, 'index');
        } catch (\Exception $e) {
            $this->logger->error('Error syncing product ' . $product->getId() . ': ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Remove product from semantic search index
     *
     * @param int $productId
     * @return bool
     */
    public function removeProduct($productId)
    {
        if (!$this->config->isEnabled()) {
            return false;
        }

        try {
            $productData = ['id' => $productId];
            return $this->sendProductToApi($productData, 'delete');
        } catch (\Exception $e) {
            $this->logger->error('Error removing product ' . $productId . ': ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Bulk sync products
     *
     * @param array $products
     * @return bool
     */
    public function bulkSyncProducts(array $products)
    {
        if (!$this->config->isEnabled()) {
            return false;
        }

        try {
            // Use individual product sync instead of bulk to avoid API issues
            $success = true;
            foreach ($products as $product) {
                if (!$this->syncProduct($product)) {
                    $success = false;
                }
            }
            return $success;
        } catch (\Exception $e) {
            $this->logger->error('Error in bulk sync: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Prepare product data for API
     *
     * @param Product $product
     * @return array
     */
    private function prepareProductData(Product $product)
    {
        $description = $product->getDescription() ?: $product->getShortDescription();
        $description = $description ? strip_tags($description) : '';
        
        // Combine name and description for better semantic understanding
        $content = $product->getName() ?: '';
        if ($description) {
            $content .= ' ' . $description;
        }

        // Add category information
        $categoryNames = [];
        $categoryCollection = $product->getCategoryCollection();
        foreach ($categoryCollection as $category) {
            $categoryName = $category->getName();
            if ($categoryName && is_string($categoryName) && trim($categoryName) !== '') {
                $categoryNames[] = trim($categoryName);
            }
        }

        if (!empty($categoryNames)) {
            $content .= ' ' . implode(' ', $categoryNames);
        }

        // Add attribute values
        $attributes = $product->getAttributes();
        foreach ($attributes as $attribute) {
            if ($attribute->getIsUserDefined() && $attribute->getFrontendInput() === 'text') {
                $value = $product->getData($attribute->getAttributeCode());
                if ($value && is_string($value)) {
                    $content .= ' ' . $value;
                }
            }
        }

        return [
            'id' => (int)$product->getId(),
            'sku' => (string)($product->getSku() ?: ''),
            'name' => (string)($product->getName() ?: ''),
            'description' => (string)$description,
            'content' => (string)$content,
            'price' => (float)($product->getPrice() ?: 0),
            'category_names' => $categoryNames, // Already validated as array of strings
            'store_id' => (int)($product->getStoreId() ?: 0),
            'status' => (int)($product->getStatus() ?: 0),
            'visibility' => (int)($product->getVisibility() ?: 0),
            'updated_at' => date('c') // ISO 8601 format
        ];
    }

    /**
     * Send product data to API
     *
     * @param array $productData
     * @param string $action
     * @return bool
     */
    private function sendProductToApi(array $productData, $action = 'index')
    {
        $apiUrl = $this->config->getApiUrl();
        $timeout = $this->config->getApiTimeout();

        if (empty($apiUrl)) {
            throw new LocalizedException(__('API URL is not configured.'));
        }

        $this->curl->setTimeout($timeout);
        $this->curl->addHeader('Content-Type', 'application/json');
        $this->curl->addHeader('Accept', 'application/json');

        $endpoint = $action === 'delete' ? '/product/delete' : '/product/index';
        
        $this->curl->post($apiUrl . $endpoint, $this->json->serialize($productData));

        $responseCode = $this->curl->getStatus();
        $responseBody = $this->curl->getBody();

        $this->logger->info('Product sync API response', [
            'action' => $action,
            'product_id' => $productData['id'],
            'status_code' => $responseCode,
            'response' => $responseBody
        ]);

        return $responseCode === 200;
    }

    /**
     * Send bulk products to API
     *
     * @param array $productsData
     * @return bool
     */
    private function sendBulkProductsToApi(array $productsData)
    {
        $apiUrl = $this->config->getApiUrl();
        $timeout = $this->config->getApiTimeout() * 3; // Longer timeout for bulk operations

        if (empty($apiUrl)) {
            throw new LocalizedException(__('API URL is not configured.'));
        }

        $this->curl->setTimeout($timeout);
        $this->curl->addHeader('Content-Type', 'application/json');
        $this->curl->addHeader('Accept', 'application/json');

        $requestData = ['products' => $productsData];
        
        $this->curl->post($apiUrl . '/product/bulk-index', $this->json->serialize($requestData));

        $responseCode = $this->curl->getStatus();
        $responseBody = $this->curl->getBody();

        $this->logger->info('Bulk product sync API response', [
            'product_count' => count($productsData),
            'status_code' => $responseCode,
            'response' => $responseBody
        ]);

        return $responseCode === 200;
    }
}
