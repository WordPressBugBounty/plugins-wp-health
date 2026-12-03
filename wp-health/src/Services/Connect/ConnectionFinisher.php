<?php
namespace WPUmbrella\Services\Connect;

use WPUmbrella\Actions\Tls\ApiCertificateRetry;

if (!defined('ABSPATH')) {
    exit;
}

class ConnectionFinisher
{
    protected $optionService;

    protected $pairingSigningKey;

    protected $pendingSecretHash = null;

    public function __construct()
    {
        $this->optionService = wp_umbrella_get_service('Option');
        $this->pairingSigningKey = wp_umbrella_get_service('PairingSigningKey');
    }

    /**
     * @param array $params [
     *      api_key: string,
     *      owner: array,
     *      project_id: mixed,
     *      code: string|null,
     *      options: array,
     *      new_options: array,
     *      http_auth_user: string|null,
     *      http_auth_password: string|null,
     * ]
     *
     * @return array{success: bool, data: array}
     */
    public function finishWithApiKey($params)
    {
        $apiKey = $params['api_key'];
        $owner = $params['owner'];
        $projectId = $params['project_id'];
        $code = $params['code'];
        $optionsBdd = $params['options'];
        $newOptions = $params['new_options'];
        $httpAuthUser = $params['http_auth_user'];
        $httpAuthPassword = $params['http_auth_password'];

        $storedProjectId = isset($optionsBdd['project_id']) ? $optionsBdd['project_id'] : '';
        $clearsSigningKey = $projectId === null || $this->pairingSigningKey->isProjectChanged($storedProjectId, $projectId);

        if ($clearsSigningKey && !$this->pairingSigningKey->canClearSigningKey($optionsBdd)) {
            wp_umbrella_debug_log('validate api key: project change refused');

            return $this->error([
                'code' => 'unverified_channel',
            ]);
        }

        $secretToken = $this->generateSecretToken();

        $newOptions['secret_token'] = wp_umbrella_get_service('WordPressContext')->getHash($secretToken);
        $newOptions['allowed'] = true;
        $newOptions['api_key'] = $apiKey;
        $newOptions['project_id'] = $projectId;

        $newOptions['request_token'] = '';

        $newOptions = $this->pairingSigningKey->clearWhenProjectChanged(
            $newOptions,
            isset($optionsBdd['project_id']) ? $optionsBdd['project_id'] : '',
            $projectId
        );

        $this->optionService->setOptions($newOptions);

        wp_cache_flush(); // Flush cache to get new options
        wp_load_alloptions(true);

        // Project exist, need to regenerate secret token
        if ($code === null && $projectId !== null) {
            $responseValidateSecret = wp_umbrella_get_service('Projects')->validateSecretToken([
                'base_url' => site_url(),
                'rest_url' => rest_url(),
                'secret_token' => $secretToken,
                'http_auth_user' => $httpAuthUser,
                'http_auth_password' => $httpAuthPassword,
                'save' => true
            ], $apiKey);

            $code = isset($responseValidateSecret['data']['code']) ? $responseValidateSecret['data']['code'] : null;

            if ($code === null && isset($responseValidateSecret['code'])) {
                $code = $responseValidateSecret['code'];
            } elseif ($code === null) {
                $code = 'failed_authorize_wordpress';
            }

            $criticalError = null;
            if (
                isset($responseValidateSecret['data']['critical_error']) &&
                is_array($responseValidateSecret['data']['critical_error'])
            ) {
                $criticalError = $responseValidateSecret['data']['critical_error'];
                $code = 'wordpress_critical_error';
            }

            if (!is_array($responseValidateSecret) || !isset($responseValidateSecret['success'])) {
                $errorCode = $this->unreachableCode();
                $this->rollback($newOptions);

                return $this->error([
                    'code' => $errorCode,
                ]);
            }

            if (!$responseValidateSecret['success']) {
                $this->rollback($newOptions);

                $errorPayload = ['code' => $code];
                if ($criticalError !== null) {
                    $errorPayload['critical_error'] = $criticalError;
                }

                return $this->error($errorPayload);
            }

            $requestToken = wp_umbrella_request_token_from_response($responseValidateSecret);
            if ($requestToken) {
                $newOptions['request_token'] = $requestToken;
                $newOptions['api_key'] = '';
            }

            $newOptions = $this->applySigningKey(
                $newOptions,
                wp_umbrella_signing_key_from_response($responseValidateSecret),
                'validate api key'
            );

            $this->optionService->setOptions($newOptions);

            return $this->success([
                'code' => 'success',
                'user' => $owner,
                'api_key' => $apiKey,
            ]);
        }

        if ($projectId !== null) {
            return null;
        }

        // Api is valid but project not exist
        $newOptions = $this->pairingSigningKey->clearForNewProject($newOptions);
        $this->optionService->setOptions($newOptions);
        wp_cache_flush();
        wp_load_alloptions(true);

        $data = $this->buildProjectPayload($secretToken, $httpAuthUser, $httpAuthPassword);

        $response = wp_umbrella_get_service('Projects')->createProjectOnApplication($data, $apiKey);

        if (!is_array($response)) {
            $errorCode = $this->unreachableCode();
            $this->rollback($newOptions);

            return $this->error([
                'code' => $errorCode,
                'user' => $owner,
                'api_key' => $apiKey,
            ]);
        }

        $projectId = isset($response['result']['id']) ? $response['result']['id'] : null;

        if (isset($response['success']) && $response['success'] === 'success' && $projectId !== null) {
            $newOptions['project_id'] = $projectId;

            $result = isset($response['result']) && is_array($response['result']) ? $response['result'] : [];

            $requestToken = wp_umbrella_request_token_from_response($result);
            if ($requestToken) {
                $newOptions['request_token'] = $requestToken;
                $newOptions['api_key'] = '';
            }

            $newOptions = $this->applySigningKey(
                $newOptions,
                wp_umbrella_signing_key_from_response($result),
                'validate api key'
            );

            $this->optionService->setOptions($newOptions);

            // Force update option to v4 for new project only
            update_option('wp_umbrella_backup_version', 'v4', false);

            return $this->success([
                'code' => 'success',
                'user' => $owner,
                'api_key' => $apiKey,
            ]);
        }

        $this->rollback($newOptions);

        $errorPayload = [
            'code' => isset($response['code']) ? $response['code'] : 'failed_create_project',
            'user' => $owner,
            'api_key' => $apiKey,
        ];

        if (
            isset($response['result']['critical_error']) &&
            is_array($response['result']['critical_error'])
        ) {
            $errorPayload['critical_error'] = $response['result']['critical_error'];
        }

        return $this->error($errorPayload);
    }

    /**
     * @param array $params [
     *      code: string,
     *      code_verifier: string,
     *      http_auth_user: string|null,
     *      http_auth_password: string|null,
     * ]
     *
     * @return array{success: bool, data: array}
     */
    public function finishWithGrant($params)
    {
        $optionsBdd = $this->optionService->getOptions();

        if (!$this->pairingSigningKey->canClearSigningKey($optionsBdd)) {
            wp_umbrella_debug_log('connect with umbrella: project change refused');

            return $this->error([
                'code' => 'unverified_channel',
            ]);
        }

        $storedProjectId = isset($optionsBdd['project_id']) ? $optionsBdd['project_id'] : '';

        $secretToken = $this->generateSecretToken();
        $secretHash = wp_umbrella_get_service('WordPressContext')->getHash($secretToken);

        $newOptions = wp_parse_args([
            'allowed' => false,
            'secret_token' => $secretHash,
            'api_key' => '',
            'project_id' => '',
            'request_token' => '',
        ], $optionsBdd);

        $newOptions = $this->pairingSigningKey->clearForNewProject($newOptions);
        $this->optionService->setOptions($newOptions);
        wp_cache_flush();
        wp_load_alloptions(true);

        $this->pendingSecretHash = $secretHash;
        register_shutdown_function([$this, 'abandonPending']);

        $data = $this->buildProjectPayload($secretToken, $params['http_auth_user'], $params['http_auth_password']);

        $response = wp_umbrella_get_service('ConnectGrant')->redeem($data, $params['code'], $params['code_verifier']);

        if (!is_array($response)) {
            $this->abandonPending();

            return $this->error([
                'code' => $this->unreachableCode(),
            ]);
        }

        $result = isset($response['result']) && is_array($response['result']) ? $response['result'] : [];
        $projectId = isset($result['id']) ? $result['id'] : null;
        $requestToken = wp_umbrella_request_token_from_response($result);
        $succeeded = isset($response['success']) && $response['success'] === 'success' && $projectId !== null;

        if ($succeeded && $requestToken) {
            $this->pendingSecretHash = null;

            $newOptions['allowed'] = true;
            $newOptions['project_id'] = $projectId;
            $newOptions['request_token'] = $requestToken;

            $newOptions = $this->applySigningKey(
                $newOptions,
                wp_umbrella_signing_key_from_response($result),
                'connect with umbrella'
            );

            $this->optionService->setOptions($newOptions);

            if (!$this->pairingSigningKey->isSameProject($storedProjectId, $projectId)) {
                update_option('wp_umbrella_backup_version', 'v4', false);
            }

            return $this->success([
                'code' => 'success',
            ]);
        }

        $this->abandonPending();

        if ($succeeded) {
            return $this->error([
                'code' => 'failed_pairing',
            ]);
        }

        $errorPayload = [
            'code' => isset($response['code']) && is_string($response['code']) ? $response['code'] : 'failed_create_project',
        ];

        if (isset($result['critical_error']) && is_array($result['critical_error'])) {
            $errorPayload['code'] = 'wordpress_critical_error';
            $errorPayload['critical_error'] = $result['critical_error'];
        }

        return $this->error($errorPayload);
    }

    public function abandonPending()
    {
        if ($this->pendingSecretHash === null) {
            return;
        }

        $secretHash = $this->pendingSecretHash;
        $this->pendingSecretHash = null;

        $options = $this->optionService->getOptionsWithoutCache();

        if (!is_array($options) || !isset($options['secret_token']) || !is_string($options['secret_token']) || !hash_equals($secretHash, $options['secret_token'])) {
            return;
        }

        $this->rollback($options);
    }

    protected function generateSecretToken()
    {
        $secretToken = wp_umbrella_generate_random_string(128);

        if (!wp_umbrella_is_new_hash()) {
            wp_umbrella_init_new_hash();
        }

        return $secretToken;
    }

    /**
     * @param string $secretToken
     * @param string|null $httpAuthUser
     * @param string|null $httpAuthPassword
     *
     * @return array
     */
    protected function buildProjectPayload($secretToken, $httpAuthUser, $httpAuthPassword)
    {
        $name = get_bloginfo('name');
        $hosting = wp_umbrella_get_service('HostResolver')->getCurrentHost();

        // Necessary for call rest_url(); with universal request
        wp_umbrella_get_service('WordPressContext')->requireWpRewrite();

        $data = [
            'base_url' => site_url(),
            'home_url' => home_url(),
            'rest_url' => rest_url(),
            'backdoor_url' => plugins_url(),
            'admin_url' => get_admin_url(),
            'wp_umbrella_url' => WP_UMBRELLA_DIRURL,
            'secret_token' => $secretToken,
            'is_multisite' => is_multisite(),
            'name' => empty($name) ? site_url() : $name,
            'hosting' => $hosting,
        ];

        $data = array_merge($data, wp_umbrella_get_service('NetworkIdentity')->getData());

        if ($httpAuthUser !== null && $httpAuthPassword !== null) {
            $data['http_auth_user'] = $httpAuthUser;
            $data['http_auth_password'] = $httpAuthPassword;
        }

        return $data;
    }

    protected function rollback($newOptions)
    {
        $newOptions['allowed'] = false;
        $newOptions['api_key'] = '';
        $newOptions['project_id'] = '';
        $newOptions['secret_token'] = '';
        $this->optionService->setOptions($newOptions);
    }

    protected function applySigningKey($options, $signingKey, $context)
    {
        return $this->pairingSigningKey->applySigningKey($options, $signingKey, $context);
    }

    protected function success($data)
    {
        wp_umbrella_get_service('WhiteLabel')->forget();

        return ['success' => true, 'data' => $data];
    }

    protected function error($data)
    {
        return ['success' => false, 'data' => $data];
    }

    /**
     * @return string
     */
    protected function unreachableCode()
    {
        return ApiCertificateRetry::consumeCertificateRefusal() ? 'certificate_unverified' : 'api_unreachable';
    }
}
