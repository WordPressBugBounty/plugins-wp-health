<?php
namespace WPUmbrella\Services\Api;

use WPUmbrella\Services\Tls\CertificateFallback;

if (!defined('ABSPATH')) {
    exit;
}

class Owner extends BaseClient
{
    protected $ownerImplicit = null;

    /**
     * HTTP status of the last /v1/me call, 0 when no answer came back.
     *
     * @var int|null
     */
    protected $lastStatus = null;

    /**
     * @return int|null
     */
    public function getLastStatus()
    {
        return $this->lastStatus;
    }

    /**
     * Fallback on owner api key wp_remote_get.
     *
     * @param string $apiKey
     * @param string $apiKey
     *
     * @return null|array
     */
    public function getOwnerByApiKeyCURLV2($apiKey, $url = null)
    {
        if (!$url) {
            $url = WP_UMBRELLA_NEW_API_URL . '/v1/me';
        }

        try {
            $authorization = 'Authorization: Bearer ' . $apiKey;
            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_HEADER, 0);
            curl_setopt($ch, CURLOPT_HTTPGET, true);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_USERAGENT, wp_umbrella_worker_user_agent());
            $verify = wp_umbrella_should_verify_ssl();
            curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, $verify ? 2 : 0);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, $verify ? 1 : 0);
            $bundlePath = $verify ? wp_umbrella_get_service('CertificateFallback')->getBundlePath() : null;
            if ($bundlePath !== null) {
                curl_setopt($ch, CURLOPT_CAINFO, $bundlePath);
            }
            curl_setopt($ch, CURLOPT_HTTPHEADER, [
                'Content-Type: application/json', $authorization
            ]);

            $result = curl_exec($ch);
            $this->lastStatus = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
        } catch (\Exception $e) {
            return null;
        }

        $body = json_decode($result, true);

        return $body;
    }

    /**
    * @param string $apiKey
    *
    * @return array
    */
    public function validateApiKeyOnApplication($data)
    {
        try {
            $apiKey = $data['api_key'];

            $response = wp_remote_get(WP_UMBRELLA_NEW_API_URL . '/v1/external/me', [
                'headers' => $this->getHeadersV2($apiKey),
                'sslverify' => wp_umbrella_should_verify_ssl(),
                'timeout' => 40,
            ]);
        } catch (\Exception $e) {
            return null;
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);

        if (isset($body['code']) && apply_filters('wp_umbrella_get_owner_try_curl', false)) {
            return $this->getOwnerByApiKeyCURLV2($apiKey, WP_UMBRELLA_NEW_API_URL . '/v1/external/me');
        }

        return $body;
    }

    /**
     * @param string $apiKey
     *
     * @return array
     */
    public function getOwnerByApiKeyV2($apiKey)
    {
        $this->lastStatus = 0;

        try {
            $response = wp_remote_get(WP_UMBRELLA_NEW_API_URL . '/v1/me', [
                'headers' => $this->getHeadersV2($apiKey),
                'sslverify' => wp_umbrella_should_verify_ssl(),
                'timeout' => 20,
            ]);
        } catch (\Exception $e) {
            return null;
        }

        $this->lastStatus = (int) wp_remote_retrieve_response_code($response);

        $body = json_decode(wp_remote_retrieve_body($response), true);
        if (isset($body['code']) && apply_filters('wp_umbrella_get_owner_try_curl', false)) {
            return $this->getOwnerByApiKeyCURLV2($apiKey);
        }

        return $body;
    }

    /**
     * @return array|null
     */
    public function getOwnerImplicitApiKey()
    {
        if ($this->ownerImplicit !== null) {
            return $this->ownerImplicit;
        }

        $bearer = wp_umbrella_get_outbound_bearer();
        if (!$bearer) {
            return null;
        }

        $response = $this->getOwnerByApiKeyV2($bearer);

        wp_umbrella_get_service('ConnectionState')->recordCheck((int) $this->lastStatus, $response);

        if (!isset($response['result'])) {
            return $response;
        }

        $this->ownerImplicit = $response['result'];

        return $this->ownerImplicit;
    }
}
