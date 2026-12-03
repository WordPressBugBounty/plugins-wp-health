<?php
namespace WPUmbrella\Controller\Api;

if (!defined('ABSPATH')) {
    exit;
}

use WPUmbrella\Core\Models\AbstractController;
use WPUmbrella\Services\Pairing\PairingService;

class PairChallengeController extends AbstractController
{
    const TOKEN_PREFIX = 'wpu_rt_';

    const TOKEN_BYTE_LENGTH = 32;

    public function executeGet($params)
    {
        $nonce = isset($params['nonce']) ? $params['nonce'] : null;

        if (!is_string($nonce) || $nonce === '') {
            return $this->returnResponse([
                'code' => 'missing_nonce',
            ], 400);
        }

        $headers = wp_umbrella_get_headers();
        $extractor = wp_umbrella_get_service('BearerTokenExtractor');
        $token = $extractor->fromHeaderValue(isset($headers['authorization']) ? $headers['authorization'] : null);

        if ($token === null) {
            $token = $extractor->fromHeaderValue(isset($headers['x-authorization']) ? $headers['x-authorization'] : null);
        }

        $prefix = $this->prefixOf($token);

        if ($prefix === null) {
            return $this->returnResponse([
                'code' => 'missing_bearer',
            ], 400);
        }

        if ($prefix === PairingService::PAIR_NONCE_PREFIX && !wp_umbrella_get_service('PairingService')->isPendingPairNonce($token)) {
            return $this->returnResponse([
                'code' => 'unknown_pair_nonce',
            ], 403);
        }

        $encoded = substr($token, strlen($prefix));
        $standard = strtr($encoded, '-_', '+/');
        $padding = strlen($standard) % 4;
        if ($padding > 0) {
            $standard .= str_repeat('=', 4 - $padding);
        }
        $tokenBytes = base64_decode($standard, true);

        if ($tokenBytes === false || strlen($tokenBytes) !== self::TOKEN_BYTE_LENGTH) {
            return $this->returnResponse([
                'code' => 'invalid_token',
            ], 400);
        }

        $signature = hash_hmac('sha256', $nonce, $tokenBytes);

        return $this->returnResponse([
            'nonce' => $nonce,
            'signature' => $signature,
        ]);
    }

    /**
     * @param string|null $token
     *
     * @return string|null
     */
    protected function prefixOf($token)
    {
        if ($token === null) {
            return null;
        }

        foreach ([self::TOKEN_PREFIX, PairingService::PAIR_NONCE_PREFIX] as $prefix) {
            if (strpos($token, $prefix) === 0) {
                return $prefix;
            }
        }

        return null;
    }
}
