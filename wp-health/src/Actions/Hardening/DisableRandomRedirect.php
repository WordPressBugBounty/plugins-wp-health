<?php
namespace WPUmbrella\Actions\Hardening;

use WPUmbrella\Core\Hooks\ExecuteHooks;
use WPUmbrella\Services\HardeningSettings;

if (!defined('ABSPATH')) {
    exit;
}

class DisableRandomRedirect implements ExecuteHooks
{
    public function hooks()
    {
        add_filter('wp_enable_random_content_redirect', [$this, 'filterRandomRedirect']);
    }

    /**
     * Reads the setting on each call so rules regenerated in the request that
     * changes it see the new value.
     *
     * @param bool $enabled
     * @return bool
     */
    public function filterRandomRedirect($enabled)
    {
        if (wp_umbrella_get_service('HardeningSettings')->isEnabled(HardeningSettings::RANDOM_REDIRECT_KEY)) {
            return false;
        }

        return $enabled;
    }
}
