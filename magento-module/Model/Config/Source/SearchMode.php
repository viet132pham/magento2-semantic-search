<?php
/**
 * Search Mode Source Model
 *
 * @category    Viet
 * @package     Viet_SemanticSearch
 */

namespace Viet\SemanticSearch\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

class SearchMode implements OptionSourceInterface
{
    const SEMANTIC_ONLY = 'semantic_only';
    const HYBRID = 'hybrid';

    /**
     * Return array of options as value-label pairs
     *
     * @return array
     */
    public function toOptionArray()
    {
        return [
            ['value' => self::SEMANTIC_ONLY, 'label' => __('Semantic Only')],
            ['value' => self::HYBRID, 'label' => __('Hybrid (Keyword + Semantic)')],
        ];
    }

    /**
     * Get options in "key-value" format
     *
     * @return array
     */
    public function toArray()
    {
        return [
            self::SEMANTIC_ONLY => __('Semantic Only'),
            self::HYBRID => __('Hybrid (Keyword + Semantic)'),
        ];
    }
}
