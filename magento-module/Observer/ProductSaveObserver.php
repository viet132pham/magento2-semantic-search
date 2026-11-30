<?php
/**
 * Product Save Observer
 *
 * @category    Viet
 * @package     Viet_SemanticSearch
 */

namespace Viet\SemanticSearch\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Viet\SemanticSearch\Service\ProductSyncService;
use Viet\SemanticSearch\Helper\Config;
use Psr\Log\LoggerInterface;

class ProductSaveObserver implements ObserverInterface
{
    /**
     * @var ProductSyncService
     */
    private $productSyncService;

    /**
     * @var Config
     */
    private $config;

    /**
     * @var LoggerInterface
     */
    private $logger;

    /**
     * @param ProductSyncService $productSyncService
     * @param Config $config
     * @param LoggerInterface $logger
     */
    public function __construct(
        ProductSyncService $productSyncService,
        Config $config,
        LoggerInterface $logger
    ) {
        $this->productSyncService = $productSyncService;
        $this->config = $config;
        $this->logger = $logger;
    }

    /**
     * Handle product save event
     *
     * @param Observer $observer
     * @return void
     */
    public function execute(Observer $observer)
    {
        if (!$this->config->isEnabled()) {
            return;
        }

        try {
            $product = $observer->getEvent()->getProduct();
            
            if ($product && $product->getId()) {
                $this->logger->info('Syncing product to semantic search: ' . $product->getId());
                $this->productSyncService->syncProduct($product);
            }
        } catch (\Exception $e) {
            $this->logger->error('Error syncing product to semantic search: ' . $e->getMessage());
        }
    }
}
