<?php
/**
 * Search Layer Plugin to integrate Semantic Search
 *
 * @category    Viet
 * @package     Viet_SemanticSearch
 */
declare(strict_types=1);

namespace Viet\SemanticSearch\Plugin;

use Magento\Catalog\Model\Layer\Search as SearchLayer;
use Magento\CatalogSearch\Model\ResourceModel\Fulltext\Collection as FulltextCollection;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Viet\SemanticSearch\Service\SemanticSearchService;
use Viet\SemanticSearch\Helper\Config;
use Psr\Log\LoggerInterface;

class SearchLayerPlugin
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
     * @var CollectionFactory
     */
    private $collectionFactory;

    /**
     * @param SemanticSearchService $semanticSearchService
     * @param Config $config
     * @param LoggerInterface $logger
     * @param CollectionFactory $collectionFactory
     */
    public function __construct(
        SemanticSearchService $semanticSearchService,
        Config $config,
        LoggerInterface $logger,
        CollectionFactory $collectionFactory
    ) {
        $this->semanticSearchService = $semanticSearchService;
        $this->config = $config;
        $this->logger = $logger;
        $this->collectionFactory = $collectionFactory;
    }

    /**
     * Apply semantic search to search layer collection by creating a new filtered collection
     *
     * @param SearchLayer $subject
     * @param callable $proceed
     * @return FulltextCollection
     */
    public function aroundGetProductCollection(SearchLayer $subject, callable $proceed)
    {
        $this->logger->info('SearchLayerPlugin: aroundGetProductCollection called');

        // Check if semantic search should be applied
        if (!$this->config->isEnabled() || !$this->semanticSearchService->isApiAvailable()) {
            return $proceed();
        }

        // Get search query
        $query = $this->getSearchQuery();
        if (empty($query)) {
            $this->logger->info('SearchLayerPlugin: No search query found');
            return $proceed();
        }

        $this->logger->info('SearchLayerPlugin: Applying semantic search for query: ' . $query);

        // Get the original collection to copy its properties
        $originalCollection = $proceed();

        try {
            // Get semantic search results
            $storeId = $originalCollection->getStoreId();
            $productIds = $this->semanticSearchService->search($query, $storeId);

            if (empty($productIds)) {
                $this->logger->info('SearchLayerPlugin: No semantic results found');
                return $originalCollection;
            }

            $this->logger->info('SearchLayerPlugin: Found product IDs: ' . json_encode($productIds));

            // Create a fresh product collection 
            $semanticCollection = $this->collectionFactory->create();
            
            // Copy essential properties from original collection
            $semanticCollection->setStoreId($storeId);
            
            // Add product attribute data
            $semanticCollection->addAttributeToSelect('*');
            
            // Filter by semantic product IDs
            $semanticCollection->addFieldToFilter('entity_id', ['in' => $productIds]);
            
            // Add basic visibility and status filters
            $semanticCollection->addFieldToFilter('visibility', ['in' => [2, 3, 4]]);
            $semanticCollection->addFieldToFilter('status', 1);
            
            // Add stock status filter
            $semanticCollection->joinField(
                'stock_status',
                'cataloginventory_stock_status',
                'stock_status',
                'product_id=entity_id',
                'stock_status=1'
            );
            
            // Apply proper ordering based on semantic relevance
            $orderCase = 'CASE e.entity_id ';
            foreach ($productIds as $index => $productId) {
                $orderCase .= 'WHEN ' . $productId . ' THEN ' . $index . ' ';
            }
            $orderCase .= 'END';
            $semanticCollection->getSelect()->order(new \Zend_Db_Expr($orderCase));

            $this->logger->info('SearchLayerPlugin: Created semantic collection with ' . count($productIds) . ' products');

            return $semanticCollection;

        } catch (\Exception $e) {
            $this->logger->error('SearchLayerPlugin error: ' . $e->getMessage());
            // Return original collection if semantic search fails
            return $originalCollection;
        }
    }



    /**
     * Get search query from request
     *
     * @return string|null
     */
    private function getSearchQuery()
    {
        $objectManager = \Magento\Framework\App\ObjectManager::getInstance();
        $request = $objectManager->get(\Magento\Framework\App\RequestInterface::class);
        
        // Try 'q' parameter (standard search)
        $query = $request->getParam('q');
        if (!empty($query)) {
            return $query;
        }

        // Try query factory
        try {
            $queryFactory = $objectManager->get(\Magento\Search\Model\QueryFactory::class);
            $queryModel = $queryFactory->get();
            $queryText = $queryModel->getQueryText();
            if (!empty($queryText)) {
                return $queryText;
            }
        } catch (\Exception $e) {
            // Continue
        }

        return null;
    }
}