<?php
namespace WPUmbrella\Services\License\Detectors;

use WPUmbrella\Services\License\LicenseStatus;
use WPUmbrella\Services\License\LicenseType;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * License detector for Really Simple SSL Pro
 *
 * Really Simple SSL Pro uses EDD Software Licensing.
 * The license key is stored via rsssl_get_option('license').
 */
class ReallySimpleSslProLicenseDetector extends AbstractLicenseDetector
{
    protected $pluginSlug = 'really-simple-ssl-pro/really-simple-ssl-pro.php';
    protected $pluginName = 'Really Simple SSL Pro';
    protected $licenseType = LicenseType::EDD;

    /**
     * Cached statuses not handled by LicenseStatus::normalize()
     */
    protected const CACHED_STATUSES = [
        'error' => LicenseStatus::UNKNOWN,
    ];

    /**
     * {@inheritdoc}
     */
    public function detect(array $options = []): ?array
    {
        $licenseKey = $this->findLicenseKey();

        if (empty($licenseKey)) {
            return null;
        }

        $cache = get_site_option('rsssl_cache');
        $status = is_array($cache) ? ($cache['license']['global']['pro_license_status']['value'] ?? null) : null;

        if (!empty($status) && is_string($status)) {
            $status = self::CACHED_STATUSES[$status] ?? $this->normalizeStatus($status);
        } else {
            $status = LicenseStatus::UNKNOWN;
        }

        return $this->buildLicenseData($licenseKey, $status, [
            'license_expires' => $this->findExpires(),
        ]);
    }

    /**
     * @return string|null
     */
    protected function findExpires(): ?string
    {
        $expires = get_site_option('rsssl_pro_license_expires');

        if (empty($expires) || !is_string($expires)) {
            return null;
        }

        if ($expires === 'lifetime') {
            return $expires;
        }

        $date = \DateTime::createFromFormat('!' . get_option('date_format'), $expires);

        return $date ? $date->format('Y-m-d') : null;
    }

    /**
     * Find license key from possible storage locations
     *
     * @return string
     */
    private function findLicenseKey(): string
    {
        // Try the new options wrapper
        $options = get_option('rsssl_options');

        if (is_array($options) && !empty($options['license']) && is_string($options['license'])) {
            return $options['license'];
        }

        // Legacy option
        $key = get_option('rsssl_license_key');

        if (!empty($key) && is_string($key)) {
            return $key;
        }

        return '';
    }
}
