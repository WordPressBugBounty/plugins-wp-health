<?php
namespace WPUmbrella\Actions\Admin\Ajax;

use WPUmbrella\Core\Hooks\ExecuteHooksBackend;
use WPUmbrella\Actions\Admin\Option;
use WPUmbrella\Actions\Tls\ApiCertificateRetry;

class ValidationApiKey implements ExecuteHooksBackend
{
    protected $optionService;

    protected $getOwnerService;

    protected $httpAuthProbe;

    protected $connectionFinisher;

    public function __construct()
    {
        $this->optionService = \wp_umbrella_get_service('Option');
        $this->getOwnerService = wp_umbrella_get_service('Owner');
        $this->httpAuthProbe = wp_umbrella_get_service('HttpAuthProbe');
        $this->connectionFinisher = wp_umbrella_get_service('ConnectionFinisher');
    }

    public function hooks()
    {
        add_action('wp_ajax_wp_umbrella_valid_api_key', [$this, 'validate']);
        add_action('wp_ajax_wp_umbrella_check_api_key', [$this, 'check']);
    }

    public function validate()
    {
        if (!wp_umbrella_current_user_can_manage_settings()) {
            wp_send_json_error([
                'code' => 'not_authorized',
            ]);
            exit;
        }

        if (!isset($_POST['_wpnonce']) || !wp_verify_nonce($_POST['_wpnonce'], 'wp_umbrella_valid_api_key')) {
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

        if (!isset($_POST['api_key'])) {
            wp_send_json_error([
                'code' => 'missing_parameters',
            ]);
            exit;
        }

        $apiKey = sanitize_text_field($_POST['api_key']);
        $httpAuthUser = isset($_POST['http_auth_user']) ? sanitize_text_field(wp_unslash($_POST['http_auth_user'])) : null;
        $httpAuthPassword = isset($_POST['http_auth_password']) && is_string($_POST['http_auth_password']) ? wp_unslash($_POST['http_auth_password']) : null;

        if ($httpAuthUser === Option::SECURED_VALUE || empty($httpAuthUser)) {
            $httpAuthUser = null;
        }
        if ($httpAuthPassword === Option::SECURED_VALUE || empty($httpAuthPassword)) {
            $httpAuthPassword = null;
        }

        $probe = $this->httpAuthProbe->probe($httpAuthUser, $httpAuthPassword);

        if ($probe['determined']) {
            if (!$probe['needed']) {
                $httpAuthUser = null;
                $httpAuthPassword = null;
            } elseif (!empty($probe['missing'])) {
                wp_send_json_error([
                    'code' => 'http_auth_required',
                ]);
                return;
            } elseif (empty($probe['valid'])) {
                wp_send_json_error([
                    'code' => 'http_auth_invalid',
                ]);
                return;
            }
        }

        $options['allowed'] = false;
        if (empty($apiKey)) {
            wp_send_json_error([
                'code' => 'missing_parameters',
            ]);
            exit;
        }

        if ($apiKey === Option::SECURED_VALUE) {
            wp_send_json_success([
                'code' => 'success',
                'unchanged' => true,
            ]);
            return;
        }

        $optionsBdd = $this->optionService->getOptions();
        $newOptions = wp_parse_args($options, $optionsBdd);

        try {
            $data = $this->getOwnerService->validateApiKeyOnApplication([
                'api_key' => $apiKey,
            ]);

            if (ApiCertificateRetry::consumeCertificateRefusal()) {
                wp_send_json_error([
                    'code' => 'certificate_unverified',
                ]);
                return;
            }

            if (isset($data['code'])) {
                $newOptions['allowed'] = false;
                $newOptions['api_key'] = '';
                $this->optionService->setOptions($newOptions);

                wp_send_json_error([
                    'code' => 'api_key_invalid',
                ]);
                return;
            }

            if (!isset($data['result'])) {
                wp_send_json_success([
                    'user' => null,
                    'api_key' => $apiKey,
                    'project_id' => null
                ]);

                return;
            }

            $owner = $data['result'];

            if (isset($owner['total_projects']) && isset($owner['limit_projects'])) {
                if ($owner['total_projects'] >= $owner['limit_projects']) {
                    wp_send_json_success([
                        'user' => $owner,
                        'api_key' => $apiKey,
                        'projects' => null,
                        'code' => 'limit_excedeed',
                    ]);
                    return;
                }
            }

            $projectId = isset($owner['project']['id']) ? $owner['project']['id'] : null;
            $code = isset($data['code']) ? $data['code'] : null;

            $result = $this->connectionFinisher->finishWithApiKey([
                'api_key' => $apiKey,
                'owner' => $owner,
                'project_id' => $projectId,
                'code' => $code,
                'options' => $optionsBdd,
                'new_options' => $newOptions,
                'http_auth_user' => $httpAuthUser,
                'http_auth_password' => $httpAuthPassword,
            ]);

            if ($result === null) {
                return;
            }

            if ($result['success']) {
                wp_send_json_success($result['data']);
                return;
            }

            wp_send_json_error($result['data']);
        } catch (\Exception $e) {
            wp_send_json_error([
                'code' => 'unknown_error',
            ]);
            exit;
        }
    }

    public function check()
    {
        if (!wp_umbrella_current_user_can_manage_settings()) {
            wp_send_json_error([
                'code' => 'not_authorized',
            ]);
            exit;
        }

        if (!isset($_POST['_wpnonce']) || !wp_verify_nonce($_POST['_wpnonce'], 'wp_umbrella_check_api_key')) {
            wp_send_json_error([
                'code' => 'not_authorized',
            ]);
            exit;
        }

        if (!isset($_POST['api_key'])) {
            wp_send_json_error([
                'code' => 'missing_parameters',
            ]);
            exit;
        }

        $apiKey = sanitize_text_field($_POST['api_key']);

        if (empty($apiKey)) {
            wp_send_json_error([
                'code' => 'missing_parameters',
            ]);
            exit;
        }

        if ($apiKey === Option::SECURED_VALUE) {
            wp_send_json_success([
                'api_key' => null,
                'user' => null,
                'project_id' => null,
                'code' => 'success',
                'unchanged' => true,
            ]);
            return;
        }

        try {
            $data = $this->getOwnerService->validateApiKeyOnApplication([
                'api_key' => $apiKey,
            ]);

            if (ApiCertificateRetry::consumeCertificateRefusal()) {
                wp_send_json_error([
                    'code' => 'certificate_unverified',
                ]);
                return;
            }

            if (isset($data['code'])) {
                wp_send_json_error([
                    'code' => 'api_key_invalid',
                ]);
                return;
            }

            if (!isset($data['result'])) {
                wp_send_json_success([
                    'api_key' => $apiKey,
                    'user' => null,
                    'project_id' => null
                ]);

                return;
            }

            $owner = $data['result'];

            if (isset($owner['total_projects']) && isset($owner['limit_projects'])) {
                if ($owner['total_projects'] >= $owner['limit_projects']) {
                    wp_send_json_success([
                        'user' => $owner,
                        'api_key' => $apiKey,
                        'projects' => null,
                        'code' => 'limit_excedeed',
                    ]);
                    return;
                }
            }

            $workspaces = isset($data['result']['workspaces']) ? $data['result']['workspaces'] : [];

            if ($data && !isset($data['code']) && isset($data['result']['project']['id'])) {
                wp_send_json_success([
                    'code' => 'success',
                    'project_id' => $data['result']['project']['id'],
                    'workspaces' => $workspaces
                ]);

                return;
            } elseif (!isset($data['result']['project']['id'])) {
                wp_send_json_success([
                    'code' => 'project_not_exist',
                    'project_id' => null,
                    'workspaces' => $workspaces
                ]);
            }
        } catch (\Exception $e) {
            wp_send_json_error([
                'code' => 'unknown_error',
            ]);
            exit;
        }
    }
}
