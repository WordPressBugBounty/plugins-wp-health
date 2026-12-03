<?php
namespace WPUmbrella\Services\License\Detectors;

use WPUmbrella\Services\License\LicenseStatus;
use WPUmbrella\Services\License\LicenseType;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * License detector for Advanced Custom Fields PRO
 */
class AcfProLicenseDetector extends AbstractLicenseDetector
{
    protected $pluginSlug = 'advanced-custom-fields-pro/acf.php';
    protected $pluginName = 'Advanced Custom Fields PRO';
    protected $licenseType = LicenseType::CUSTOM;

    /**
     * {@inheritdoc}
     */
    public function detect(array $options = []): ?array
    {
        $storedLicense = $this->getLicenseOption('acf_pro_license');
        $licenseData = false;

        if (!empty($storedLicense) && is_string($storedLicense)) {
            // ACF stores license as base64 encoded serialized array
            $licenseData = @unserialize(@base64_decode($storedLicense), ['allowed_classes' => false]);
        }

        $licenseKey = is_array($licenseData) && !empty($licenseData['key']) && is_string($licenseData['key']) ? $licenseData['key'] : '';

        if ($licenseKey === '' && defined('ACF_PRO_LICENSE') && is_string(ACF_PRO_LICENSE)) {
            $licenseKey = ACF_PRO_LICENSE;
        }

        if ($licenseKey === '') {
            return empty($storedLicense) ? null : $this->buildLicenseData('', LicenseStatus::UNKNOWN);
        }

        $status = LicenseStatus::UNKNOWN;
        $expires = null;
        $licenseStatus = $this->getLicenseOption('acf_pro_license_status');

        if (is_array($licenseStatus)) {
            $status = $this->resolveStatus($licenseStatus);

            if (empty($licenseStatus['lifetime']) && !empty($licenseStatus['expiry']) && is_numeric($licenseStatus['expiry'])) {
                $expires = gmdate('c', (int) $licenseStatus['expiry']);
            }
        } elseif (is_string($licenseStatus) && $licenseStatus !== '') {
            $status = $this->normalizeStatus($licenseStatus);
        }

        return $this->buildLicenseData($licenseKey, $status, [
            'license_expires' => $expires,
            'extra_data' => [
                'url' => is_array($licenseData) ? ($licenseData['url'] ?? '') : '',
            ],
        ]);
    }

    /**
     * @param array $licenseStatus
     * @return string
     */
    protected function resolveStatus(array $licenseStatus): string
    {
        if (!empty($licenseStatus['refunded'])) {
            return LicenseStatus::DISABLED;
        }

        $status = is_string($licenseStatus['status'] ?? null) ? $licenseStatus['status'] : '';

        if ($status === 'cancelled') {
            return LicenseStatus::EXPIRED;
        }

        return $this->normalizeStatus($status);
    }

    /**
     * @param string $optionName
     * @return mixed
     */
    protected function getLicenseOption(string $optionName)
    {
        if (function_exists('acf_pro_get_license_option')) {
            return acf_pro_get_license_option($optionName);
        }

        return get_option($optionName);
    }
}
