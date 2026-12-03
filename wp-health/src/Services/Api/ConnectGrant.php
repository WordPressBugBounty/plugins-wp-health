<?php
namespace WPUmbrella\Services\Api;


if (!defined('ABSPATH')) {
    exit;
}

class ConnectGrant extends BaseClient
{
    /**
     * @param array $data Same payload as Projects::createProjectOnApplication
     * @param string $code
     * @param string $codeVerifier
     *
     * @return array|null
     */
    public function redeem($data, $code, $codeVerifier)
    {
        $headers = $this->getHeadersV2();
        unset($headers['Authorization']);

        $data['code'] = $code;
        $data['code_verifier'] = $codeVerifier;

        try {
            $response = wp_umbrella_handle_outbound_response(wp_remote_post(WP_UMBRELLA_NEW_API_URL . '/v1/wordpress-connect/redeem', [
                'headers' => $headers,
                'body' => json_encode($data),
                'sslverify' => wp_umbrella_should_verify_ssl(),
                'timeout' => 50,
            ]));
        } catch (\Exception $e) {
            return null;
        }

        if (is_wp_error($response)) {
            return null;
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);

        return is_array($body) ? $body : null;
    }
}
