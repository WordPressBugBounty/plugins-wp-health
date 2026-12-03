<?php
namespace WPUmbrella\Actions\Admin;

use WPUmbrella\Actions\Admin\Ajax\ConnectWithUmbrella;
use WPUmbrella\Core\Hooks\ExecuteHooksBackend;

class ConnectWithUmbrellaCallback implements ExecuteHooksBackend
{
    public function hooks()
    {
        add_action('admin_post_' . ConnectWithUmbrella::CALLBACK_ACTION, [$this, 'handle']);
    }

    public function handle()
    {
        $this->sendHeaders();
        $this->redirect($this->resolve());
    }

    /**
     * @return string
     */
    public function resolve()
    {
        if (!wp_umbrella_current_user_can_manage_settings()) {
            return $this->settingsUrl(['wpu_connect_error' => 'not_authorized']);
        }

        $nonce = isset($_GET['_wpnonce']) ? sanitize_text_field(wp_unslash($_GET['_wpnonce'])) : '';
        if ($nonce === '' || !wp_verify_nonce($nonce, ConnectWithUmbrella::CALLBACK_ACTION)) {
            return $this->settingsUrl(['wpu_connect_error' => 'not_authorized']);
        }

        if (!Option::canWriteCredentials()) {
            return $this->settingsUrl(['wpu_connect_error' => 'network_admin_required']);
        }

        $store = wp_umbrella_get_service('ConnectFlowStore');
        $state = isset($_GET['state']) && is_string($_GET['state']) ? wp_unslash($_GET['state']) : '';

        if (!$store->burnState($state)) {
            $this->logInvalidState($store->exists() ? 'state_mismatch' : 'no_flow');

            return $this->settingsUrl(['wpu_connect_error' => 'invalid_state']);
        }

        if (isset($_GET['error'])) {
            $store->clear();

            return $this->settingsUrl(['wpu_connect_error' => 'access_denied']);
        }

        $code = isset($_GET['code']) && is_string($_GET['code']) ? wp_unslash($_GET['code']) : '';

        if (!preg_match('/^[A-Za-z0-9_-]{32,128}$/', $code) || !$store->attachCode($code)) {
            $store->clear();
            $this->logInvalidState('invalid_code');

            return $this->settingsUrl(['wpu_connect_error' => 'invalid_state']);
        }

        return $this->settingsUrl(['wpu_connect' => 'finish']);
    }

    protected function logInvalidState($reason)
    {
        wp_umbrella_debug_log('connect with umbrella: callback invalid_state reason=' . $reason . ' user=' . get_current_user_id() . ' blog=' . get_current_blog_id());
    }

    protected function settingsUrl($args)
    {
        return wp_umbrella_get_service('SettingsPage')->getUrl($args);
    }

    protected function sendHeaders()
    {
        if (headers_sent()) {
            return;
        }

        nocache_headers();
        header('Referrer-Policy: no-referrer');
    }

    protected function redirect($url)
    {
        wp_safe_redirect($url);
        exit;
    }
}
