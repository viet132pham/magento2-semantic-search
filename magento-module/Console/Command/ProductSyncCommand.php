<?php
/**
 * Product Sync Console Command
 *
 * @category    Viet
 * @package     Viet_SemanticSearch
 */

namespace Viet\SemanticSearch\Console\Command;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Helper\ProgressBar;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Viet\SemanticSearch\Service\ProductSyncService;
use Viet\SemanticSearch\Helper\Config;
use Magento\Framework\App\State;

class ProductSyncCommand extends Command
{
    const BATCH_SIZE_OPTION = 'batch-size';
    const STORE_ID_OPTION = 'store-id';
    
    /**
     * @var CollectionFactory
     */
    private $productCollectionFactory;

    /**
     * @var ProductSyncService
     */
    private $productSyncService;

    /**
     * @var Config
     */
    private $config;

    /**
     * @var State
     */
    private $appState;

    /**
     * @param CollectionFactory $productCollectionFactory
     * @param ProductSyncService $productSyncService
     * @param Config $config
     * @param State $appState
     */
    public function __construct(
        CollectionFactory $productCollectionFactory,
        ProductSyncService $productSyncService,
        Config $config,
        State $appState
    ) {
        $this->productCollectionFactory = $productCollectionFactory;
        $this->productSyncService = $productSyncService;
        $this->config = $config;
        $this->appState = $appState;
        parent::__construct();
    }

    /**
     * Configure command
     */
    protected function configure()
    {
        $this->setName('semantic-search:product:sync')
            ->setDescription('Sync all products to semantic search index')
            ->addOption(
                self::BATCH_SIZE_OPTION,
                'b',
                InputOption::VALUE_OPTIONAL,
                'Batch size for processing products',
                50
            )
            ->addOption(
                self::STORE_ID_OPTION,
                's',
                InputOption::VALUE_OPTIONAL,
                'Store ID to sync products for',
                0
            );
    }

    /**
     * Execute command
     *
     * @param InputInterface $input
     * @param OutputInterface $output
     * @return int
     */
    protected function execute(InputInterface $input, OutputInterface $output)
    {
        try {
            $this->appState->setAreaCode(\Magento\Framework\App\Area::AREA_ADMINHTML);
        } catch (\Exception $e) {
            // Area code already set
        }

        $batchSize = (int) $input->getOption(self::BATCH_SIZE_OPTION);
        $storeId = (int) $input->getOption(self::STORE_ID_OPTION);

        if (!$this->config->isEnabled($storeId)) {
            $output->writeln('<error>Semantic search is not enabled for store ID: ' . $storeId . '</error>');
            return Command::FAILURE;
        }

        $output->writeln('<info>Starting product sync to semantic search index...</info>');
        $output->writeln('<info>Store ID: ' . $storeId . '</info>');
        $output->writeln('<info>Batch Size: ' . $batchSize . '</info>');

        try {
            // Get total product count - sync all searchable product types  
            $collection = $this->productCollectionFactory->create();
            // Note: Store filter can limit results, skip for global sync
            // Sync simple, configurable, bundle, grouped products
            $collection->addAttributeToFilter('type_id', ['in' => ['simple', 'configurable', 'bundle', 'grouped']]);
            $collection->addAttributeToFilter('status', \Magento\Catalog\Model\Product\Attribute\Source\Status::STATUS_ENABLED);
            $collection->addAttributeToFilter('visibility', ['neq' => \Magento\Catalog\Model\Product\Visibility::VISIBILITY_NOT_VISIBLE]);
            
            $totalProducts = $collection->getSize();
            $output->writeln('<info>Total products to sync: ' . $totalProducts . '</info>');

            if ($totalProducts === 0) {
                $output->writeln('<comment>No products found to sync.</comment>');
                return Command::SUCCESS;
            }

            // Create progress bar
            $progressBar = new ProgressBar($output, $totalProducts);
            $progressBar->setFormat('verbose');
            $progressBar->start();

            $processedCount = 0;
            $successCount = 0;
            $errorCount = 0;

            // Process in batches
            for ($page = 1; $page <= ceil($totalProducts / $batchSize); $page++) {
                $collection = $this->productCollectionFactory->create();
                // Note: Store filter can limit results, skip for global sync
                // Sync simple, configurable, bundle, grouped products
                $collection->addAttributeToFilter('type_id', ['in' => ['simple', 'configurable', 'bundle', 'grouped']]);
                $collection->addAttributeToFilter('status', \Magento\Catalog\Model\Product\Attribute\Source\Status::STATUS_ENABLED);
                $collection->addAttributeToFilter('visibility', ['neq' => \Magento\Catalog\Model\Product\Visibility::VISIBILITY_NOT_VISIBLE]);
                $collection->addAttributeToSelect('*');
                $collection->setPageSize($batchSize);
                $collection->setCurPage($page);

                $products = [];
                foreach ($collection as $product) {
                    $products[] = $product;
                    $processedCount++;
                }

                if (!empty($products)) {
                    try {
                        $result = $this->productSyncService->bulkSyncProducts($products);
                        if ($result) {
                            $successCount += count($products);
                        } else {
                            $errorCount += count($products);
                        }
                    } catch (\Exception $e) {
                        $output->writeln("\n<error>Error processing batch: " . $e->getMessage() . "</error>");
                        $errorCount += count($products);
                    }
                }

                $progressBar->advance(count($products));
            }

            $progressBar->finish();
            $output->writeln('');
            $output->writeln('<info>Sync completed!</info>');
            $output->writeln('<info>Processed: ' . $processedCount . '</info>');
            $output->writeln('<info>Success: ' . $successCount . '</info>');
            
            if ($errorCount > 0) {
                $output->writeln('<error>Errors: ' . $errorCount . '</error>');
            }

            return $errorCount > 0 ? Command::FAILURE : Command::SUCCESS;

        } catch (\Exception $e) {
            $output->writeln('<error>Error during sync: ' . $e->getMessage() . '</error>');
            return Command::FAILURE;
        }
    }
}
