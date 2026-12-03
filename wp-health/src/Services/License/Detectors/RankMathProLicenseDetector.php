<?php
namespace WPUmbrella\Services\License\Detectors;

use WPUmbrella\Services\License\LicenseStatus;
use WPUmbrella\Services\License\LicenseType;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * License detector for Rank Math Pro
 */
class RankMathProLicenseDetector extends AbstractLicenseDetector
{
    protected $pluginSlug = 'seo-by-rank-math-pro/rank-math-pro.php';
    protected $pluginName = 'Rank Math Pro';
    protected $licenseType = LicenseType::CUSTOM;

    /**
     * {@inheritdoc}
     */
    public function detect(array $options = []): ?array
    {
        $licenseData = $this->getConnectData();

        if (empty($licenseData) || !is_array($licenseData)) {
            return $this->detectFromConstant();
        }

        $apiKey = $this->decrypt($licenseData['api_key'] ?? '');

        if (empty($apiKey)) {
            return $this->detectFromConstant();
        }

        $plan = $this->decrypt($licenseData['plan'] ?? '');

        if (empty($licenseData['connected']) || $plan === '') {
            $status = LicenseStatus::INVALID;
        } elseif ($plan === 'free') {
            $status = LicenseStatus::EXPIRED;
        } else {
            $status = LicenseStatus::VALID;
        }

        return $this->buildLicenseData($apiKey, $status, [
            'extra_data' => [
                'plan' => $plan !== '' ? $plan : null,
            ],
        ]);
    }

    /**
     * @return array|null
     */
    protected function detectFromConstant(): ?array
    {
        if (!defined('RANK_MATH_LICENCE_KEY') || !is_string(RANK_MATH_LICENCE_KEY) || RANK_MATH_LICENCE_KEY === '') {
            return null;
        }

        return $this->buildLicenseData(RANK_MATH_LICENCE_KEY, LicenseStatus::UNKNOWN);
    }

    /**
     * @return mixed
     */
    protected function getConnectData()
    {
        if (is_multisite() && function_exists('is_plugin_active_for_network') && is_plugin_active_for_network('seo-by-rank-math/rank-math.php')) {
            return get_blog_option(get_main_site_id(), 'rank_math_connect_data', false);
        }

        return get_option('rank_math_connect_data', false);
    }

    /**
     * @param mixed $value
     * @return string
     */
    protected function decrypt($value): string
    {
        if (!is_string($value)) {
            return '';
        }

        if (class_exists('\RankMath\Data_Encryption')) {
            return (string) \RankMath\Data_Encryption::decrypt($value);
        }

        return $value;
    }
}
