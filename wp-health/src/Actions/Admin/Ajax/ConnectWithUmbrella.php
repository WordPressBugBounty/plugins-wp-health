<?php
namespace WPUmbrella\Actions\Admin\Ajax;

use WPUmbrella\Actions\Admin\Option;
use WPUmbrella\Core\Hooks\ExecuteHooksBackend;
use WPUmbrella\Core\Scheduler\TimeLimit;

class ConnectWithUmbrella implements ExecuteHooksBackend
{
    use TimeLimit;

    const FINISH_TIME_LIMIT = 120;

    const START_ACTION = 'wp_umbrella_connect_start';

    const FINISH_ACTION = 'wp_umbrella_connect_finish';

    const CALLBACK_ACTION = 'wp_umbrella_connect_callback';

    public function hooks()
    {
        add_action('wp_ajax_' . self::START_ACTION, [$this, 'start']);
        add_action('wp_ajax_' . self::FINISH_ACTION, [$this, 'finish']);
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

    protected function hasCredentials()
    {
        return wp_umbrella_get_service('ConnectionState')->isConfigured(wp_umbrella_get_options([
            'secure' => false,
        ]));
    }

    public function start()
    {
        $this->authorize(self::START_ACTION);

        if ($this->hasCredentials() || wp_umbrella_get_service('WhiteLabel')->isBranded() || wp_umbrella_get_service('LocalSite')->isLocal()) {
            wp_send_json_error([
                'code' => 'connect_unavailable',
            ]);
            return;
        }

        $httpAuthUser = isset($_POST['http_auth_user']) ? sanitize_text_field(wp_unslash($_POST['http_auth_user'])) : null;
        $httpAuthPassword = isset($_POST['http_auth_password']) && is_string($_POST['http_auth_password']) ? wp_unslash($_POST['http_auth_password']) : null;

        if ($httpAuthUser === Option::SECURED_VALUE || empty($httpAuthUser)) {
            $httpAuthUser = null;
        }
        if ($httpAuthPassword === Option::SECURED_VALUE || empty($httpAuthPassword)) {
            $httpAuthPassword = null;
        }

        $httpAuth = wp_umbrella_get_service('HttpAuthProbe')->resolve($httpAuthUser, $httpAuthPassword);

        if ($httpAuth['error'] !== null) {
            wp_send_json_error([
                'code' => $httpAuth['error'],
            ]);
            return;
        }

        $flow = wp_umbrella_get_service('ConnectFlowStore')->create($httpAuth['http_auth_user'], $httpAuth['http_auth_password']);

        if ($flow === null) {
            wp_send_json_error([
                'code' => 'http_auth_unavailable',
            ]);
            return;
        }

        $returnUrl = admin_url('admin-post.php?action=' . self::CALLBACK_ACTION . '&_wpnonce=' . wp_create_nonce(self::CALLBACK_ACTION));

        wp_send_json_success([
            'authorize_url' => WP_UMBRELLA_APP_URL . '/connect/wordpress?' . http_build_query([
                'site_url' => site_url(),
                'home_url' => home_url(),
                'state' => $flow['state'],
                'code_challenge' => $flow['code_challenge'],
                'code_challenge_method' => 'S256',
                'return_url' => $returnUrl,
            ]),
        ]);
    }

    public function finish()
    {
        $this->authorize(self::FINISH_ACTION);

        if ($this->hasCredentials()) {
            wp_send_json_error([
                'code' => 'connect_unavailable',
            ]);
            return;
        }

        $this->raiseTimeLimit(self::FINISH_TIME_LIMIT);

        $store = wp_umbrella_get_service('ConnectFlowStore');
        $flow = $store->takeCode();

        if ($flow === null) {
            $this->logInvalidGrant('no_code');
            wp_send_json_error([
                'code' => 'invalid_grant',
            ]);
            return;
        }

        try {
            $result = wp_umbrella_get_service('ConnectionFinisher')->finishWithGrant([
                'code' => $flow['code'],
                'code_verifier' => $flow['verifier'],
                'http_auth_user' => isset($flow['http_auth_user']) ? $flow['http_auth_user'] : null,
                'http_auth_password' => $store->revealPassword($flow),
            ]);
        } catch (\Exception $e) {
            wp_send_json_error([
                'code' => 'unknown_error',
            ]);
            exit;
        }

        if ($result['success']) {
            wp_send_json_success($result['data']);
            return;
        }

        if (isset($result['data']['code']) && $result['data']['code'] === 'invalid_grant') {
            $this->logInvalidGrant('refused');
        }

        wp_send_json_error($result['data']);
    }

    protected function logInvalidGrant($reason)
    {
        wp_umbrella_debug_log('connect with umbrella: finish invalid_grant reason=' . $reason . ' user=' . get_current_user_id() . ' blog=' . get_current_blog_id());
    }
}
