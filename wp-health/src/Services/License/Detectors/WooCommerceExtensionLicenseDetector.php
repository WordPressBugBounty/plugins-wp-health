<?php
namespace WPUmbrella\Services\License\Detectors;

use WPUmbrella\Services\License\LicenseStatus;
use WPUmbrella\Services\License\LicenseType;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * License detector for WooCommerce extensions (Subscriptions, etc.)
 */
class WooCommerceExtensionLicenseDetector extends AbstractLicenseDetector
{
    protected $pluginSlug = 'woocommerce-subscriptions/woocommerce-subscriptions.php';
    protected $pluginName = 'WooCommerce Subscriptions';
    protected $licenseType = LicenseType::WOOCOMMERCE;

    const WOO_PRODUCT_ID = 27147;

    /**
     * {@inheritdoc}
     */
    public function detect(array $options = []): ?array
    {
        // WooCommerce extensions use wc_helper for license management
        $authData = get_option('woocommerce_helper_data');

        if (empty($authData) || !is_array($authData)) {
            return null;
        }

        // Get subscription data
        $subscriptions = get_transient('_woocommerce_helper_subscriptions');

        if (empty($subscriptions) || !is_array($subscriptions)) {
            return null;
        }

        $pluginSubscription = $this->findPluginSubscription($subscriptions);

        if ($pluginSubscription === null) {
            return null;
        }

        $siteId = is_array($authData['auth'] ?? null) ? ($authData['auth']['site_id'] ?? null) : null;
        $connections = $pluginSubscription['connections'] ?? null;

        if (!empty($pluginSubscription['expired'])) {
            $status = LicenseStatus::EXPIRED;
        } elseif (is_array($connections) && !in_array((int) $siteId, array_map('intval', $connections), true)) {
            $status = LicenseStatus::INVALID;
        } else {
            $status = LicenseStatus::VALID;
        }

        return $this->buildLicenseData(
            is_string($pluginSubscription['product_key'] ?? null) ? $pluginSubscription['product_key'] : '',
            $status,
            [
                'license_expires' => $pluginSubscription['expires'] ?? null,
                'extra_data' => [
                    'product_id' => $pluginSubscription['product_id'] ?? null,
                ],
            ]
        );
    }

    /**
     * Find subscription for this specific plugin
     *
     * @param array $subscriptions
     * @return array|null
     */
    private function findPluginSubscription(array $subscriptions): ?array
    {
        $found = null;

        foreach ($subscriptions as $subscription) {
            if (!is_array($subscription) || (int) ($subscription['product_id'] ?? 0) !== self::WOO_PRODUCT_ID) {
                continue;
            }

            if ($found === null || (!empty($found['expired']) && empty($subscription['expired']))) {
                $found = $subscription;
            }
        }

        return $found;
    }
}
