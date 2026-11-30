<?php
/**
 * Custom Search Adapter
 *
 * @category    Viet
 * @package     Viet_SemanticSearch
 */

namespace Viet\SemanticSearch\Model\Adapter;

use Magento\Framework\Search\AdapterInterface;
use Magento\Framework\Search\RequestInterface;
use Magento\Framework\Search\Response\QueryResponse;
use Magento\Framework\Search\Response\Aggregation;
use Viet\SemanticSearch\Service\SemanticSearchService;
use Viet\SemanticSearch\Helper\Config;
use Psr\Log\LoggerInterface;
use Magento\OpenSearch\SearchAdapter\Adapter as OpenSearchAdapter;  

class SemanticAdapter implements AdapterInterface
{
    /**
     * @var SemanticSearchService
     */
    private $semanticSearchService;

    /**
     * @var Config
     */
    private $config;

    /**
     * @var LoggerInterface
     */
    private $logger;

    /**
     * @var OpenSearchAdapter
     */
    private $defaultAdapter;

    /**
     * @param SemanticSearchService $semanticSearchService
     * @param Config $config
     * @param LoggerInterface $logger
     * @param OpenSearchAdapter $defaultAdapter
     */
    public function __construct(
        SemanticSearchService $semanticSearchService,
        Config $config,
        LoggerInterface $logger,
        OpenSearchAdapter $defaultAdapter
    ) {
        $this->semanticSearchService = $semanticSearchService;
        $this->config = $config;
        $this->logger = $logger;
        $this->defaultAdapter = $defaultAdapter;
    }

    /**
     * Process Search Request
     *
     * @param RequestInterface $request
     * @return QueryResponse
     */
    public function query(RequestInterface $request)
    {
        // Check if semantic search is enabled and this is a catalog search
        if (!$this->config->isEnabled() || $request->getName() !== 'catalog_view_container') {
            return $this->defaultAdapter->query($request);
        }

        try {
            // Extract search query from request
            $query = $this->extractSearchQuery($request);
            
            if (empty($query)) {
                return $this->defaultAdapter->query($request);
            }

            $this->logger->info('Processing semantic search for query: ' . $query);

            // Get product IDs from semantic search
            $productIds = $this->semanticSearchService->search($query);

            if (empty($productIds)) {
                // Fallback to default search if no results or if fallback is enabled
                if ($this->config->isFallbackToDefaultEnabled()) {
                    $this->logger->info('No semantic results found, falling back to default search');
                    return $this->defaultAdapter->query($request);
                } else {
                    // Return empty results
                    return new QueryResponse([], []);
                }
            }

            // Create response with semantic search results
            $documents = $this->createDocumentsFromProductIds($productIds);
            $aggregation = new Aggregation([]);

            return new QueryResponse($documents, $aggregation);

        } catch (\Exception $e) {
            $this->logger->error('Semantic search adapter error: ' . $e->getMessage());
            
            // Fallback to default search on error
            if ($this->config->isFallbackToDefaultEnabled()) {
                return $this->defaultAdapter->query($request);
            }
            
            throw $e;
        }
    }

    /**
     * Extract search query from request
     *
     * @param RequestInterface $request
     * @return string
     */
    private function extractSearchQuery(RequestInterface $request)
    {
        $query = '';
        
        // Try to get query from request dimensions
        $dimensions = $request->getDimensions();
        foreach ($dimensions as $dimension) {
            if ($dimension->getName() === 'scope' && isset($dimension->getValue()['query'])) {
                $query = $dimension->getValue()['query'];
                break;
            }
        }

        // Try to get from query filters
        if (empty($query)) {
            $queries = $request->getQuery();
            if ($queries && method_exists($queries, 'getValue')) {
                $query = $queries->getValue();
            }
        }

        return trim($query);
    }

    /**
     * Create documents from product IDs
     *
     * @param array $productIds
     * @return array
     */
    private function createDocumentsFromProductIds(array $productIds)
    {
        $documents = [];
        $score = count($productIds); // Higher score for earlier results

        foreach ($productIds as $productId) {
            $documents[] = [
                'entity_id' => $productId,
                'score' => $score--
            ];
        }

        return $documents;
    }
}
