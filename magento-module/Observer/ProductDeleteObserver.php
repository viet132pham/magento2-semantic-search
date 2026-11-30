<?php
/**
 * Product Delete Observer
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

class ProductDeleteObserver implements ObserverInterface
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
     * Handle product delete event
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
                $this->logger->info('Removing product from semantic search: ' . $product->getId());
                $this->productSyncService->removeProduct($product->getId());
            }
        } catch (\Exception $e) {
            $this->logger->error('Error removing product from semantic search: ' . $e->getMessage());
        }
    }
}
