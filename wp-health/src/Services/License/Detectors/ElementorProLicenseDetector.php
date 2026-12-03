<?php
namespace WPUmbrella\Services\License\Detectors;

use WPUmbrella\Services\License\LicenseStatus;
use WPUmbrella\Services\License\LicenseType;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * License detector for Elementor Pro
 */
class ElementorProLicenseDetector extends AbstractLicenseDetector
{
    protected $pluginSlug = 'elementor-pro/elementor-pro.php';
    protected $pluginName = 'Elementor Pro';
    protected $licenseType = LicenseType::CUSTOM;

    /**
     * Possible option names for Elementor Pro license key
     */
    private const LICENSE_KEY_OPTIONS = [
        'elementor_pro_license_key',
        'elementor_license_key',
        '_elementor_pro_license_key',
    ];

    /**
     * Option names for Elementor Pro license data, main, fallback, then the one used before v2
     */
    private const LICENSE_DATA_OPTIONS = [
        '_elementor_pro_license_v2_data',
        '_elementor_pro_license_v2_data_fallback',
        '_elementor_pro_license_data',
    ];

    /**
     * Option names used by older Elementor Pro versions
     */
    protected const LEGACY_LICENSE_DATA_OPTIONS = [
        'elementor_pro_license_data',
        'elementor_license_data',
        '_elementor_pro_license_data',
    ];

    /**
     * Elementor Pro license errors not handled by LicenseStatus::normalize()
     */
    protected const ERROR_STATUSES = [
        'cancelled' => LicenseStatus::EXPIRED,
        'site_inactive' => LicenseStatus::INVALID,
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

        $licenseData = $this->findLicenseData();
        $status = LicenseStatus::UNKNOWN;
        $expires = null;
        $features = [];

        if ($licenseData !== null) {
            if (!empty($licenseData['success'])) {
                $status = LicenseStatus::VALID;
            } elseif (!empty($licenseData['error']) && is_string($licenseData['error'])) {
                $status = self::ERROR_STATUSES[$licenseData['error']] ?? $this->normalizeStatus($licenseData['error']);
            } elseif (!empty($licenseData['license']) && is_string($licenseData['license'])) {
                $status = $this->normalizeStatus($licenseData['license']);
            }

            $expires = isset($licenseData['expires']) && is_string($licenseData['expires']) ? $licenseData['expires'] : null;
            $features = $licenseData['features'] ?? [];
        }

        return $this->buildLicenseData($licenseKey, $status, [
            'license_expires' => $expires,
            'extra_data' => [
                'features' => $features,
            ],
        ]);
    }

    /**
     * Find license key from possible option names
     *
     * @return string
     */
    private function findLicenseKey(): string
    {
        foreach (self::LICENSE_KEY_OPTIONS as $optionName) {
            $value = get_option($optionName);
            if (!empty($value) && is_string($value)) {
                return $value;
            }
        }

        return '';
    }

    /**
     * Find license data from possible option names
     *
     * @return array|null
     */
    private function findLicenseData(): ?array
    {
        foreach (self::LICENSE_DATA_OPTIONS as $optionName) {
            $value = get_option($optionName);

            if (!is_array($value) || !isset($value['value']) || !is_string($value['value'])) {
                continue;
            }

            $licenseData = json_decode($value['value'], true);

            if (is_array($licenseData)) {
                return $licenseData;
            }
        }

        foreach (self::LEGACY_LICENSE_DATA_OPTIONS as $optionName) {
            $value = get_option($optionName);

            if (is_object($value)) {
                $value = get_object_vars($value);
            }

            if (!empty($value) && is_array($value)) {
                return $value;
            }
        }

        return null;
    }
}
