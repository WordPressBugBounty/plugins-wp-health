<?php
namespace WPUmbrella\Actions\Admin\Ajax;

use WPUmbrella\Actions\Admin\PrepareErrorHandler;
use WPUmbrella\Core\Hooks\ExecuteHooksBackend;

class AllowTracking implements ExecuteHooksBackend
{
    public function hooks()
    {
        add_action('wp_ajax_wp_health_allow_tracking', [$this, 'allow']);
        add_action('wp_ajax_wp_health_disallow_tracking', [$this, 'disallow']);
    }

    public function allow()
    {
        if (!wp_umbrella_current_user_can_manage_settings()) {
            wp_send_json_error([
                'code' => 'not_authorized',
            ]);
            exit;
        }

        if (!isset($_POST['_wpnonce']) || !wp_verify_nonce($_POST['_wpnonce'], 'wp_health_allow_tracking')) {
            wp_send_json_error([
                'code' => 'not_authorized',
            ]);
            exit;
        }

        (new PrepareErrorHandler())->updateTracking(true);

        wp_send_json_success();
    }

    public function disallow()
    {
        if (!wp_umbrella_current_user_can_manage_settings()) {
            wp_send_json_error([
                'code' => 'not_authorized',
            ]);
            exit;
        }

        if (!isset($_POST['_wpnonce']) || !wp_verify_nonce($_POST['_wpnonce'], 'wp_health_disallow_tracking')) {
            wp_send_json_error([
                'code' => 'not_authorized',
            ]);
            exit;
        }

        (new PrepareErrorHandler())->updateTracking(false);

        wp_send_json_success();
    }
}
