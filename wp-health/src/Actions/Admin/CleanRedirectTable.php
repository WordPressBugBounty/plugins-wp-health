<?php
namespace WPUmbrella\Actions\Admin;

use WPUmbrella\Core\Hooks\ExecuteHooksBackend;
use WPUmbrella\Services\BrokenLinkChecker\RedirectTableManager;

class CleanRedirectTable implements ExecuteHooksBackend
{
    public function hooks()
    {
        add_action('admin_post_wp_umbrella_clean_redirect_table', [$this, 'handle']);
    }

    public function handle()
    {
        if (!isset($_POST['_wpnonce'])) {
            wp_redirect(admin_url());
            return;
        }

        if (!wp_umbrella_current_user_can_manage_settings()) {
            wp_redirect(admin_url());
            return;
        }

        if (!wp_verify_nonce($_POST['_wpnonce'], 'wp_umbrella_clean_redirect_table')) {
            wp_redirect(admin_url());
            return;
        }

        RedirectTableManager::dropTable();
        RedirectTableManager::createTable();

        wp_redirect(wp_umbrella_get_service('SettingsPage')->getUrl(['support' => 1]));
        return;
    }
}
