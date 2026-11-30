<?php
/**
 * Configuration Helper
 *
 * @category    Viet
 * @package     Viet_SemanticSearch
 */

namespace Viet\SemanticSearch\Helper;

use Magento\Framework\App\Helper\AbstractHelper;
use Magento\Framework\App\Helper\Context;
use Magento\Store\Model\ScopeInterface;

class Config extends AbstractHelper
{
    const XML_PATH_ENABLED = 'semantic_search/general/enabled';
    const XML_PATH_SEARCH_MODE = 'semantic_search/general/search_mode';
    const XML_PATH_API_URL = 'semantic_search/general/api_url';
    const XML_PATH_API_TIMEOUT = 'semantic_search/general/api_timeout';
    const XML_PATH_MAX_RESULTS = 'semantic_search/general/max_results';
    const XML_PATH_FALLBACK_TO_DEFAULT = 'semantic_search/general/fallback_to_default';

    /**
     * Check if semantic search is enabled
     *
     * @param int|null $storeId
     * @return bool
     */
    public function isEnabled($storeId = null)
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_PATH_ENABLED,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Get search mode
     *
     * @param int|null $storeId
     * @return string
     */
    public function getSearchMode($storeId = null)
    {
        return $this->scopeConfig->getValue(
            self::XML_PATH_SEARCH_MODE,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Get API URL
     *
     * @param int|null $storeId
     * @return string
     */
    public function getApiUrl($storeId = null)
    {
        return $this->scopeConfig->getValue(
            self::XML_PATH_API_URL,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Get API timeout
     *
     * @param int|null $storeId
     * @return int
     */
    public function getApiTimeout($storeId = null)
    {
        return (int) $this->scopeConfig->getValue(
            self::XML_PATH_API_TIMEOUT,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Get maximum results
     *
     * @param int|null $storeId
     * @return int
     */
    public function getMaxResults($storeId = null)
    {
        return (int) $this->scopeConfig->getValue(
            self::XML_PATH_MAX_RESULTS,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Check if fallback to default search is enabled
     *
     * @param int|null $storeId
     * @return bool
     */
    public function isFallbackToDefaultEnabled($storeId = null)
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_PATH_FALLBACK_TO_DEFAULT,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }
}
