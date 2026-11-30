<?php
/**
 * Semantic Search Service
 *
 * @category    Viet
 * @package     Viet_SemanticSearch
 */

namespace Viet\SemanticSearch\Service;

use Magento\Framework\HTTP\Client\Curl;
use Magento\Framework\Serialize\Serializer\Json;
use Viet\SemanticSearch\Helper\Config;
use Psr\Log\LoggerInterface;
use Magento\Framework\Exception\LocalizedException;

class SemanticSearchService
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
     * Search products using semantic search
     *
     * @param string $query
     * @param int|null $storeId
     * @return array
     * @throws LocalizedException
     */
    public function search($query, $storeId = null)
    {
        if (!$this->config->isEnabled($storeId)) {
            throw new LocalizedException(__('Semantic search is not enabled.'));
        }

        $apiUrl = $this->config->getApiUrl($storeId);
        $timeout = $this->config->getApiTimeout($storeId);
        $maxResults = $this->config->getMaxResults($storeId);

        if (empty($apiUrl)) {
            throw new LocalizedException(__('API URL is not configured.'));
        }

        try {
            // Configure cURL
            $this->curl->setTimeout($timeout);
            $this->curl->addHeader('Content-Type', 'application/json');
            $this->curl->addHeader('Accept', 'application/json');

            // Prepare request data
            $requestData = [
                'query' => $query,
                'max_results' => $maxResults
            ];
            
            // Only include store_id if it's not null
            if ($storeId !== null) {
                $requestData['store_id'] = $storeId;
            }

            $this->logger->info('Semantic Search Request', [
                'query' => $query,
                'api_url' => $apiUrl,
                'request_data' => $requestData
            ]);

            // Make API request
            $this->curl->post($apiUrl . '/semantic-search', $this->json->serialize($requestData));

            $responseCode = $this->curl->getStatus();
            $responseBody = $this->curl->getBody();

            $this->logger->info('Semantic Search Response', [
                'status_code' => $responseCode,
                'response_body' => $responseBody
            ]);

            if ($responseCode !== 200) {
                throw new LocalizedException(
                    __('API request failed with status code: %1', $responseCode)
                );
            }

            $response = $this->json->unserialize($responseBody);

            if (!isset($response['product_ids']) || !is_array($response['product_ids'])) {
                throw new LocalizedException(__('Invalid API response format.'));
            }

            return $response['product_ids'];

        } catch (\Exception $e) {
            $this->logger->error('Semantic Search Error', [
                'message' => $e->getMessage(),
                'query' => $query,
                'api_url' => $apiUrl
            ]);

            if ($this->config->isFallbackToDefaultEnabled($storeId)) {
                $this->logger->info('Falling back to default search for query: ' . $query);
                return [];
            }

            throw new LocalizedException(
                __('Semantic search failed: %1', $e->getMessage())
            );
        }
    }

    /**
     * Check if API is available
     *
     * @param int|null $storeId
     * @return bool
     */
    public function isApiAvailable($storeId = null)
    {
        if (!$this->config->isEnabled($storeId)) {
            return false;
        }

        $apiUrl = $this->config->getApiUrl($storeId);
        if (empty($apiUrl)) {
            return false;
        }

        try {
            $this->curl->setTimeout(5);
            $this->curl->get($apiUrl . '/health');
            return $this->curl->getStatus() === 200;
        } catch (\Exception $e) {
            $this->logger->warning('API health check failed', [
                'message' => $e->getMessage(),
                'api_url' => $apiUrl
            ]);
            return false;
        }
    }
}
