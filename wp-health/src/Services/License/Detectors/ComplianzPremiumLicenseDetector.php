<?php
namespace WPUmbrella\Services\License\Detectors;

use WPUmbrella\Services\License\LicenseStatus;
use WPUmbrella\Services\License\LicenseType;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * License detector for Complianz GDPR Premium
 *
 * Complianz uses EDD Software Licensing. The license key is stored
 * as a site option (multisite plugin) or in `cmplz_options` (single site),
 * its status in the `cmplz_transients` option.
 */
class ComplianzPremiumLicenseDetector extends AbstractLicenseDetector
{
    protected $pluginSlug = 'complianz-gdpr-premium/complianz-gpdr-premium.php';
    protected $pluginName = 'Complianz GDPR Premium';
    protected $licenseType = LicenseType::EDD;

    /**
     * Stored statuses not handled by LicenseStatus::normalize()
     */
    protected const STORED_STATUSES = [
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

        $status = $this->getLicenseStatus($licenseKey);
        $expires = $this->findExpires();

        if ($status === LicenseStatus::VALID && $expires !== null && $expires !== 'lifetime' && strtotime($expires . ' 23:59:59') < time()) {
            $status = LicenseStatus::EXPIRED;
        }

        return $this->buildLicenseData($licenseKey, $status, [
            'license_expires' => $expires,
        ]);
    }

    /**
     * Find license key from possible storage locations
     *
     * @return string
     */
    private function findLicenseKey(): string
    {
        if ($this->isMultisitePlugin()) {
            $key = get_site_option('cmplz_license_key');

            return !empty($key) && is_string($key) ? $key : '';
        }

        $options = get_option('cmplz_options');

        if (is_array($options) && !empty($options['license']) && is_string($options['license'])) {
            return $options['license'];
        }

        return '';
    }

    /**
     * Get license status from stored data
     *
     * @param string $licenseKey
     * @return string
     */
    private function getLicenseStatus(string $licenseKey): string
    {
        $transients = $this->isMultisitePlugin()
            ? get_site_option('cmplz_transients')
            : get_option('cmplz_transients');
        $status = is_array($transients) ? ($transients['cmplz_license_status']['value'] ?? null) : null;

        if (empty($status) || !is_string($status)) {
            $status = get_option('cmplz_license_status');
        }

        if (!empty($status) && is_string($status)) {
            return self::STORED_STATUSES[$status] ?? $this->normalizeStatus($status);
        }

        // If key exists but no status, assume unknown
        return LicenseStatus::UNKNOWN;
    }

    /**
     * @return string|null
     */
    protected function findExpires(): ?string
    {
        $expires = get_site_option('cmplz_license_expires');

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
     * @return bool
     */
    protected function isMultisitePlugin(): bool
    {
        return is_multisite() && defined('cmplz_premium_multisite');
    }
}
