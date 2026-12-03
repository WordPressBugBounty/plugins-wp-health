<?php
namespace WPUmbrella\Services\License\Detectors;

use WPUmbrella\Services\License\LicenseStatus;
use WPUmbrella\Services\License\LicenseType;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * License detector for Admin Columns Pro
 *
 * Admin Columns Pro stores its activation key in `acp_activation_key`
 * (legacy: `acp_subscription_key` or `ACP_LICENCE`) and activation details
 * in `acp_subscription_details`.
 */
class AdminColumnsProLicenseDetector extends AbstractLicenseDetector
{
    protected $pluginSlug = 'admin-columns-pro/admin-columns-pro.php';
    protected $pluginName = 'Admin Columns Pro';
    protected $licenseType = LicenseType::CUSTOM;

    /**
     * {@inheritdoc}
     */
    public function detect(array $options = []): ?array
    {
        $activationKey = $this->getStoredOption('acp_activation_key');
        $token = $this->isValidToken($activationKey) ? $activationKey : $this->findLicenseKey();

        if (empty($token)) {
            return null;
        }

        $details = $this->getStoredOption('acp_subscription_details');
        $status = LicenseStatus::UNKNOWN;
        $expires = null;

        if (!is_array($details) || $this->getStoredOption('acp_subscription_details_key') !== $token) {
            $details = [];
        }

        if (!empty($details['status']) && is_string($details['status'])) {
            $status = $details['status'] === 'cancelled'
                ? LicenseStatus::DISABLED
                : $this->normalizeStatus($details['status']);
            $expiryTimestamp = $details['expiry_date'] ?? null;

            if (!empty($expiryTimestamp) && is_numeric($expiryTimestamp)) {
                $expiryTimestamp = (int) $expiryTimestamp;
                $expires = $expiryTimestamp > strtotime('2037-12-30')
                    ? 'lifetime'
                    : date('Y-m-d H:i:s', $expiryTimestamp);
                $grace = ($details['renewal_method'] ?? null) === 'auto' ? 2 * DAY_IN_SECONDS : 0;

                if ($status === LicenseStatus::VALID && $expires !== 'lifetime' && $expiryTimestamp + $grace < time()) {
                    $status = LicenseStatus::EXPIRED;
                }
            }
        }

        return $this->buildLicenseData($token, $status, [
            'license_expires' => $expires,
            'extra_data' => [
                'renewal_method' => $details['renewal_method'] ?? null,
            ],
        ]);
    }

    /**
     * Find license key from possible storage locations
     *
     * @return string
     */
    private function findLicenseKey(): string
    {
        if (defined('ACP_LICENCE') && $this->isValidToken((string) constant('ACP_LICENCE'))) {
            return (string) constant('ACP_LICENCE');
        }

        $key = $this->getStoredOption('acp_subscription_key');

        if ($this->isValidToken($key)) {
            return $key;
        }

        return '';
    }

    /**
     * @param mixed $token
     * @return bool
     */
    protected function isValidToken($token): bool
    {
        return is_string($token) && strlen($token) > 12 && strpos($token, '-') !== false;
    }

    /**
     * @param string $name
     * @return mixed
     */
    protected function getStoredOption(string $name)
    {
        if (is_multisite() && function_exists('is_plugin_active_for_network') && is_plugin_active_for_network($this->pluginSlug)) {
            return get_site_option($name);
        }

        return get_option($name);
    }
}
