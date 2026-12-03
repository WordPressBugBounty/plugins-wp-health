<?php
namespace WPUmbrella\Actions\Admin;

if (!defined('ABSPATH')) {
    exit;
}

use WPUmbrella\Core\Hooks\ExecuteHooksBackend;

class Enqueue implements ExecuteHooksBackend
{
    public function hooks()
    {
        add_action('admin_enqueue_scripts', [$this, 'adminEnqueueScripts']);
        add_action('admin_enqueue_scripts', [$this, 'adminEnqueueCSS']);
        add_filter('admin_body_class', [$this, 'bodyClass'], 100);
    }

    public function bodyClass($classes)
    {
        if (!isset($_GET['page'])) {
            return $classes;
        }

        if ($_GET['page'] === wp_umbrella_get_service('SettingsPage')->getSlug()) {
            $classes .= ' wp-umbrella-styles ';
        }
        return $classes;
    }

    public function adminEnqueueCSS($page)
    {
        if ($page !== wp_umbrella_get_service('SettingsPage')->getHookSuffix() && false === strpos($page, 'wp-umbrella')) {
            return;
        }

        $version = WP_UMBRELLA_DEBUG ? md5(time()) : WP_UMBRELLA_VERSION;

        wp_enqueue_style('wp-umbrella-tw', WP_UMBRELLA_URL_DIST . '/style.css', [], $version);
    }

    /**
     * @see admin_enqueue_scripts
     *
     * @param string $page
     */
    public function adminEnqueueScripts($page)
    {
        if ($page !== wp_umbrella_get_service('SettingsPage')->getHookSuffix() && false === strpos($page, 'wp-umbrella')) {
            return;
        }
        $version = WP_UMBRELLA_DEBUG ? md5(time()) : WP_UMBRELLA_VERSION;

        wp_enqueue_script('wp-umbrella-settings', WP_UMBRELLA_DIRURL . 'app/javascripts/settings.js', [], $version, true);
    }
}
