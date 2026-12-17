<?php
namespace WPUmbrella\Actions\Hardening;

use WPUmbrella\Core\Hooks\ExecuteHooks;

if (!defined('ABSPATH')) {
    exit;
}

class HideWpVersion implements ExecuteHooks
{
    public function hooks()
    {
        if (!wp_umbrella_get_service('HardeningSettings')->isEnabled('hide_wp_version')) {
            return;
        }

        remove_action('wp_head', 'wp_generator');
        add_filter('the_generator', '__return_empty_string');

        // WooCommerce appends its version to these two.
        add_filter('get_the_generator_html', '__return_empty_string', PHP_INT_MAX);
        add_filter('get_the_generator_xhtml', '__return_empty_string', PHP_INT_MAX);

        add_action('wp_head', [$this, 'removeWpmlGenerator'], 0);
    }

    public function removeWpmlGenerator()
    {
        if (!class_exists('SitePress') || !isset($GLOBALS['sitepress']) || !($GLOBALS['sitepress'] instanceof \SitePress)) {
            return;
        }

        $callback = [$GLOBALS['sitepress'], 'meta_generator_tag'];
        $priority = has_action('wp_head', $callback);

        if ($priority !== false) {
            remove_action('wp_head', $callback, $priority);
        }
    }
}
