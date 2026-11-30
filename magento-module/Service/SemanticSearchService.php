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
use Viet\SemanticSearch\Model\Config\Source\SearchMode;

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
                'max_results' => $maxResults,
                'mode' => $this->config->getSearchMode($storeId) ?: SearchMode::SEMANTIC_ONLY,
            ];
            
            // Only include store_id if it's not null
            if ($storeId !== null) {
                $requestData['store_id'] = $storeId;
            }


            // Make API request
            $this->curl->post($apiUrl . '/semantic-search', $this->json->serialize($requestData));

            $responseCode = $this->curl->getStatus();
            $responseBody = $this->curl->getBody();


            if ($responseCode !== 200) {
                throw new LocalizedException(
                    __('API request failed with status code: %1', $responseCode)
                );
            }

            $response = $this->json->unserialize($responseBody);

            if (!isset($response['product_ids']) || !is_array($response['product_ids'])) {
                throw new LocalizedException(__('Invalid API response format.'));
            }

            // Only positive integer IDs are accepted from the service (they end up in SQL).
            $productIds = array_filter(
                array_map('intval', $response['product_ids']),
                static fn (int $id): bool => $id > 0
            );

            return array_values(array_unique($productIds));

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
}
