<?php
namespace WPUmbrella\Actions\Admin;

use WPUmbrella\Core\Hooks\ExecuteHooksBackend;

class HardeningOptions implements ExecuteHooksBackend
{
    const ACTION = 'wp_umbrella_hardening_options';

    const NONCE = 'wp_umbrella_hardening_options';

    public function hooks()
    {
        add_action('admin_post_' . self::ACTION, [$this, 'handle']);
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

        if (!wp_verify_nonce($_POST['_wpnonce'], self::NONCE)) {
            wp_redirect(admin_url());
            return;
        }

        $hardening = wp_umbrella_get_service('HardeningSettings');
        $submitted = isset($_POST['hardening']) && is_array($_POST['hardening']) ? $_POST['hardening'] : [];
        $rendered = isset($_POST['hardening_keys']) && is_array($_POST['hardening_keys'])
            ? array_map('strval', $_POST['hardening_keys'])
            : [];

        $editable = array_intersect(array_keys($hardening->getDefaultSettings()), $rendered);

        if (!$hardening->canEditNetworkScopedKeys()) {
            $editable = array_diff($editable, $hardening->getNetworkScopedKeys());
        }

        $params = [];

        foreach ($editable as $key) {
            $params[$key] = isset($submitted[$key]) && $submitted[$key] === '1';
        }

        $hardening->updateSettings($params);

        wp_redirect(wp_umbrella_get_service('SettingsPage')->getUrl(['support' => 1]));
        return;
    }
}
