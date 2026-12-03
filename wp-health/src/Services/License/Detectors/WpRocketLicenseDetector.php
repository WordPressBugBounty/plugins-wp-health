<?php
namespace WPUmbrella\Services\License\Detectors;

use WPUmbrella\Services\License\LicenseStatus;
use WPUmbrella\Services\License\LicenseType;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * License detector for WP Rocket
 */
class WpRocketLicenseDetector extends AbstractLicenseDetector
{
    protected $pluginSlug = 'wp-rocket/wp-rocket.php';
    protected $pluginName = 'WP Rocket';
    protected $licenseType = LicenseType::CUSTOM;

    /**
     * {@inheritdoc}
     */
    public function detect(array $options = []): ?array
    {
        $settings = get_option('wp_rocket_settings');

        if (!is_array($settings)) {
            $settings = [];
        }

        $licenseKey = defined('WP_ROCKET_KEY') ? (string) WP_ROCKET_KEY : $this->getSetting($settings, 'consumer_key');

        if (empty($licenseKey)) {
            return null;
        }

        $email = defined('WP_ROCKET_EMAIL') ? (string) WP_ROCKET_EMAIL : $this->getSetting($settings, 'consumer_email');
        $secretKey = $this->getSetting($settings, 'secret_key');

        $status = LicenseStatus::INVALID;

        if ($secretKey !== '' && strlen($licenseKey) === 8 && hash_equals($secretKey, hash('crc32', $email))) {
            $status = LicenseStatus::VALID;
        }

        $expires = null;
        $customerData = get_transient('wp_rocket_customer_data');

        if (is_object($customerData) && !empty($customerData->licence_expiration) && is_numeric($customerData->licence_expiration)) {
            $expiration = (int) $customerData->licence_expiration;
            $expires = gmdate('c', $expiration);

            if ($status === LicenseStatus::VALID && time() > $expiration) {
                $status = LicenseStatus::EXPIRED;
            }
        }

        if ($status === LicenseStatus::VALID && is_object($customerData) && !empty($customerData->licence->is_revoked)) {
            $status = LicenseStatus::DISABLED;
        }

        return $this->buildLicenseData($licenseKey, $status, [
            'license_expires' => $expires,
        ]);
    }

    /**
     * @param array $settings
     * @param string $name
     * @return string
     */
    protected function getSetting(array $settings, string $name): string
    {
        $value = $settings[$name] ?? '';

        return is_scalar($value) ? (string) $value : '';
    }
}
