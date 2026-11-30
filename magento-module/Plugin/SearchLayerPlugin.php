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
use Magento\Catalog\Model\ResourceModel\Product\Collection as ProductCollection;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\DB\Sql\ExpressionFactory;
use Magento\Search\Model\QueryFactory;
use Psr\Log\LoggerInterface;
use Viet\SemanticSearch\Helper\Config;
use Viet\SemanticSearch\Service\SemanticSearchService;

/**
 * Replaces the search results collection with products returned by the semantic search service
 */
class SearchLayerPlugin
{
    /**
     * @param SemanticSearchService $semanticSearchService
     * @param Config $config
     * @param LoggerInterface $logger
     * @param CollectionFactory $collectionFactory
     * @param RequestInterface $request
     * @param QueryFactory $queryFactory
     * @param ExpressionFactory $expressionFactory
     */
    public function __construct(
        private readonly SemanticSearchService $semanticSearchService,
        private readonly Config $config,
        private readonly LoggerInterface $logger,
        private readonly CollectionFactory $collectionFactory,
        private readonly RequestInterface $request,
        private readonly QueryFactory $queryFactory,
        private readonly ExpressionFactory $expressionFactory,
    ) {
    }

    /**
     * Use semantic results when the module is enabled; fall back to the default collection otherwise
     *
     * The service is called directly (no separate health check): when it fails or returns nothing,
     * the default search collection is returned.
     *
     * @param SearchLayer $subject
     * @param callable $proceed
     * @return ProductCollection
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function aroundGetProductCollection(SearchLayer $subject, callable $proceed)
    {
        $originalCollection = $proceed();
        $storeId = (int) $originalCollection->getStoreId();

        if (!$this->config->isEnabled($storeId)) {
            return $originalCollection;
        }

        $query = $this->getSearchQuery();
        if ($query === '') {
            return $originalCollection;
        }

        try {
            $productIds = $this->semanticSearchService->search($query, $storeId);
        } catch (\Exception $e) {
            $this->logger->error('Semantic search failed, using default search', ['exception' => $e]);

            return $originalCollection;
        }

        if (!$productIds) {
            return $originalCollection;
        }

        return $this->createSemanticCollection($productIds, $storeId);
    }

    /**
     * Build a product collection limited to the given IDs, keeping their semantic order
     *
     * @param int[] $productIds
     * @param int $storeId
     * @return ProductCollection
     */
    private function createSemanticCollection(array $productIds, int $storeId): ProductCollection
    {
        $collection = $this->collectionFactory->create();
        $collection->setStoreId($storeId);
        $collection->addAttributeToSelect('*');
        $collection->addFieldToFilter('entity_id', ['in' => $productIds]);
        $collection->addFieldToFilter('visibility', ['in' => [2, 3, 4]]);
        $collection->addFieldToFilter('status', 1);
        $collection->joinField(
            'stock_status',
            'cataloginventory_stock_status',
            'stock_status',
            'product_id=entity_id',
            'stock_status=1'
        );

        // IDs are integers (cast in SemanticSearchService), so FIELD() is safe to build here.
        $collection->getSelect()->order(
            $this->expressionFactory->create([
                'expression' => 'FIELD(e.entity_id, ' . implode(',', array_map('intval', $productIds)) . ')',
            ])
        );

        return $collection;
    }

    /**
     * Get the search text from the request or the current search query
     *
     * @return string
     */
    private function getSearchQuery(): string
    {
        $query = trim((string) $this->request->getParam('q', ''));
        if ($query !== '') {
            return $query;
        }

        return trim((string) $this->queryFactory->get()->getQueryText());
    }
}
