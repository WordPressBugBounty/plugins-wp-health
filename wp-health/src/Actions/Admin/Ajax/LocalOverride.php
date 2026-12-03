<?php
namespace WPUmbrella\Actions\Admin\Ajax;

use WPUmbrella\Actions\Admin\Option;
use WPUmbrella\Core\Hooks\ExecuteHooksBackend;

class LocalOverride implements ExecuteHooksBackend
{
    public function hooks()
    {
        add_action('wp_ajax_wp_umbrella_local_override', [$this, 'set']);
        add_action('wp_ajax_wp_umbrella_local_override_reset', [$this, 'reset']);
    }

    protected function authorize($action)
    {
        if (!wp_umbrella_current_user_can_manage_settings()) {
            wp_send_json_error([
                'code' => 'not_authorized',
            ]);
            exit;
        }

        if (!isset($_POST['_wpnonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_wpnonce'])), $action)) {
            wp_send_json_error([
                'code' => 'not_authorized',
            ]);
            exit;
        }

        if (!Option::canWriteCredentials()) {
            wp_send_json_error([
                'code' => 'network_admin_required',
            ]);
            exit;
        }
    }

    public function set()
    {
        $this->authorize('wp_umbrella_local_override');

        wp_umbrella_get_service('LocalSite')->setOverride();

        wp_send_json_success();
    }

    public function reset()
    {
        $this->authorize('wp_umbrella_local_override_reset');

        wp_umbrella_get_service('LocalSite')->resetOverride();

        wp_send_json_success();
    }
}
