<?php
namespace WPUmbrella\Services\License\Detectors;

use WPUmbrella\Services\License\LicenseStatus;
use WPUmbrella\Services\License\LicenseType;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * License detector for Gravity Forms
 */
class GravityFormsLicenseDetector extends AbstractLicenseDetector
{
    protected const CACHED_ERROR_STATUSES = [
        'gravityapi_expired_license' => LicenseStatus::EXPIRED,
        'gravityapi_invalid_license' => LicenseStatus::INVALID,
        'gravityapi_site_revoked' => LicenseStatus::DISABLED,
    ];

    protected $pluginSlug = 'gravityforms/gravityforms.php';
    protected $pluginName = 'Gravity Forms';
    protected $licenseType = LicenseType::CUSTOM;

    /**
     * {@inheritdoc}
     */
    public function detect(array $options = []): ?array
    {
        $licenseKey = $this->getLicenseKey();

        if (empty($licenseKey)) {
            return null;
        }

        $licenseInfo = get_transient('rg_gforms_license');
        $cachedResponse = $this->getCachedLicenseResponse($licenseKey);
        $cachedStatus = $cachedResponse['status'] ?? null;
        $status = LicenseStatus::UNKNOWN;

        if (is_string($cachedStatus) && isset(self::CACHED_ERROR_STATUSES[$cachedStatus])) {
            $status = self::CACHED_ERROR_STATUSES[$cachedStatus];
            $licenseInfo = $cachedResponse['data'][0] ?? [];
            $licenseInfo = is_array($licenseInfo) ? $licenseInfo : [];
        } elseif (!is_array($licenseInfo)) {
            $licenseInfo = [];
        } elseif (isset($licenseInfo['is_valid']) && !$licenseInfo['is_valid']) {
            $status = LicenseStatus::INVALID;
        } else {
            $status = LicenseStatus::VALID;
        }

        $expires = $licenseInfo['date_expires'] ?? null;

        if (!empty($licenseInfo['is_perpetual'])) {
            $expires = 'lifetime';
        }

        return $this->buildLicenseData($licenseKey, $status, [
            'license_expires' => $expires,
            'extra_data' => [
                'license_level' => $licenseInfo['product_code'] ?? null,
            ],
        ]);
    }

    /**
     * @return string
     */
    protected function getLicenseKey(): string
    {
        if (defined('GF_LICENSE_KEY') && !(defined('GD_GF_LICENSE_KEY') && GF_LICENSE_KEY === GD_GF_LICENSE_KEY)) {
            return md5((string) GF_LICENSE_KEY);
        }

        $licenseKey = get_option('rg_gforms_key');

        if (empty($licenseKey) && is_multisite() && !is_main_site()) {
            $licenseKey = get_network_option(null, 'rg_gforms_key');
        }

        return is_string($licenseKey) ? $licenseKey : '';
    }

    /**
     * @param string $licenseKey
     * @return array
     */
    protected function getCachedLicenseResponse(string $licenseKey): array
    {
        $cacheKey = 'rg_gforms_license_info_' . $licenseKey;

        if (is_multisite()) {
            $cached = get_site_transient('GFCache_' . wp_hash(get_current_blog_id() . ':' . $cacheKey));
        } else {
            $cached = get_transient('GFCache_' . wp_hash($cacheKey));
        }

        if (!is_string($cached)) {
            return [];
        }

        if (preg_match('/^C:\d+:"[^"]+":\d+:\{(.*)\}$/s', $cached, $matches)) {
            $cached = $matches[1];
        }

        $response = @unserialize($cached, ['allowed_classes' => false]);

        if (is_object($response)) {
            $response = (array) $response;
        }

        return is_array($response) ? $response : [];
    }
}
