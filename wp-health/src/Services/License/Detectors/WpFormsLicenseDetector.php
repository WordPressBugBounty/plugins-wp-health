<?php
namespace WPUmbrella\Services\License\Detectors;

use WPUmbrella\Services\License\LicenseStatus;
use WPUmbrella\Services\License\LicenseType;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * License detector for WPForms Pro
 */
class WpFormsLicenseDetector extends AbstractLicenseDetector
{
    protected $pluginSlug = 'wpforms/wpforms.php';
    protected $pluginName = 'WPForms Pro';
    protected $licenseType = LicenseType::CUSTOM;

    /**
     * {@inheritdoc}
     */
    public function detect(array $options = []): ?array
    {
        $license = get_option('wpforms_license');

        if (!is_array($license)) {
            $license = [];
        }

        $storedKey = $license['key'] ?? '';
        $licenseKey = defined('WPFORMS_LICENSE_KEY') && WPFORMS_LICENSE_KEY
            ? (string) WPFORMS_LICENSE_KEY
            : (is_scalar($storedKey) ? (string) $storedKey : '');

        if (empty($licenseKey)) {
            return null;
        }

        if (!empty($license['is_expired'])) {
            $status = LicenseStatus::EXPIRED;
        } elseif (!empty($license['is_disabled'])) {
            $status = LicenseStatus::DISABLED;
        } elseif (!empty($license['is_invalid'])) {
            $status = LicenseStatus::INVALID;
        } elseif (!empty($license['type'])) {
            $status = LicenseStatus::VALID;
        } else {
            $status = LicenseStatus::UNKNOWN;
        }

        return $this->buildLicenseData($licenseKey, $status, [
            'license_expires' => $license['expires'] ?? null,
            'extra_data' => [
                'license_type' => $license['type'] ?? null,
            ],
        ]);
    }
}
