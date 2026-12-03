<?php
namespace WPUmbrella\Services\Connect;

if (!defined('ABSPATH')) {
    exit;
}

class HttpAuthProbe
{
    /**
     * @param string|null $httpAuthUser
     * @param string|null $httpAuthPassword
     *
     * @return array{determined: bool, needed?: bool, missing?: bool, valid?: bool}
     */
    public function probe($httpAuthUser, $httpAuthPassword)
    {
        $restUrl = rest_url();

        $args = [
            'timeout' => 5,
            'sslverify' => apply_filters('https_local_ssl_verify', false),
            'redirection' => 0,
        ];

        $responseNoAuth = wp_remote_get($restUrl, $args);

        if (is_wp_error($responseNoAuth)) {
            wp_umbrella_debug_log('[probeHttpAuthRequirement] no-auth probe failed: ' . $responseNoAuth->get_error_message());
            return ['determined' => false];
        }

        $status = (int) wp_remote_retrieve_response_code($responseNoAuth);
        $wwwAuth = wp_remote_retrieve_header($responseNoAuth, 'www-authenticate');
        wp_umbrella_debug_log('[probeHttpAuthRequirement] url=' . $restUrl . ' no-auth status=' . $status . ' www-authenticate=' . (is_array($wwwAuth) ? implode(',', $wwwAuth) : ($wwwAuth ?: '<none>')));

        if ($status >= 200 && $status < 400) {
            return ['determined' => true, 'needed' => false];
        }

        if ($status !== 401) {
            return ['determined' => false];
        }

        if (empty($wwwAuth) || stripos((is_array($wwwAuth) ? implode(',', $wwwAuth) : $wwwAuth), 'basic') === false) {
            return ['determined' => false];
        }

        if (empty($httpAuthUser) || empty($httpAuthPassword)) {
            return ['determined' => true, 'needed' => true, 'missing' => true];
        }

        $argsWithAuth = $args;
        $argsWithAuth['headers'] = [
            'Authorization' => 'Basic ' . base64_encode($httpAuthUser . ':' . $httpAuthPassword),
        ];

        $responseWithAuth = wp_remote_get($restUrl, $argsWithAuth);

        if (is_wp_error($responseWithAuth)) {
            wp_umbrella_debug_log('[probeHttpAuthRequirement] with-auth probe failed: ' . $responseWithAuth->get_error_message());
            return ['determined' => false];
        }

        $statusWithAuth = (int) wp_remote_retrieve_response_code($responseWithAuth);
        wp_umbrella_debug_log('[probeHttpAuthRequirement] with-auth status=' . $statusWithAuth);

        if ($statusWithAuth >= 200 && $statusWithAuth < 400) {
            return ['determined' => true, 'needed' => true, 'valid' => true];
        }

        return ['determined' => true, 'needed' => true, 'valid' => false];
    }

    /**
     * Same reading of the probe as the API key form: null credentials when the
     * site needs none, an error code when they are missing or refused.
     *
     * @param string|null $httpAuthUser
     * @param string|null $httpAuthPassword
     *
     * @return array{error: string|null, http_auth_user: string|null, http_auth_password: string|null}
     */
    public function resolve($httpAuthUser, $httpAuthPassword)
    {
        $probe = $this->probe($httpAuthUser, $httpAuthPassword);

        if ($probe['determined']) {
            if (!$probe['needed']) {
                $httpAuthUser = null;
                $httpAuthPassword = null;
            } elseif (!empty($probe['missing'])) {
                return ['error' => 'http_auth_required', 'http_auth_user' => null, 'http_auth_password' => null];
            } elseif (empty($probe['valid'])) {
                return ['error' => 'http_auth_invalid', 'http_auth_user' => null, 'http_auth_password' => null];
            }
        }

        return ['error' => null, 'http_auth_user' => $httpAuthUser, 'http_auth_password' => $httpAuthPassword];
    }
}
