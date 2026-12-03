<?php
namespace WPUmbrella\Actions\Tls;

use WPUmbrella\Core\Hooks\ExecuteHooks;
use WPUmbrella\Services\Api\ApiEndpoints;
use WPUmbrella\Services\Tls\CertificateFallback;

class ApiCertificateRetry implements ExecuteHooks
{
    const HANDLED_ARG = 'wp_umbrella_certificate_retry';

    const RUNG_DIRECT = 'direct';

    const RUNG_BUNDLE = 'bundle';

    const PRE_REQUEST_ERRORS = [
        'could not resolve host',
        'name or service not known',
        'resolving timed out',
        'failed to connect',
        "couldn't connect",
        'connection refused',
        'no route to host',
        'network is unreachable',
        'connection timed out after',
        'connection timeout after',
        'ssl connection timeout',
        'ssl connect error',
        'ssl_connect',
        'temporary failure in name resolution',
        'getaddrinfo',
        'wrong version number',
        'unsupported protocol',
        'handshake',
    ];

    /**
     * @var string|null
     */
    protected static $lastRung = null;

    /**
     * @var string|null
     */
    protected static $lastEndpoint = null;

    /**
     * @var boolean
     */
    protected static $certificateRefused = false;

    /**
     * @return string|null
     */
    public static function consumeLastRung()
    {
        $rung = self::$lastRung;
        self::$lastRung = null;

        return $rung;
    }

    /**
     * @return string|null
     */
    public static function lastEndpoint()
    {
        return self::$lastEndpoint;
    }

    /**
     * @return string|null
     */
    public static function consumeLastEndpoint()
    {
        $endpoint = self::$lastEndpoint;
        self::$lastEndpoint = null;

        return $endpoint;
    }

    /**
     * @return boolean
     */
    public static function consumeCertificateRefusal()
    {
        $refused = self::$certificateRefused;
        self::$certificateRefused = false;

        return $refused;
    }

    public function hooks()
    {
        add_filter('pre_http_request', [$this, 'request'], 10, 3);
    }

    /**
     * @param false|array|\WP_Error $preempt
     * @param array $args
     * @param string $url
     * @return false|array|\WP_Error
     */
    public function request($preempt, $args, $url)
    {
        if ($preempt !== false || !empty($args[self::HANDLED_ARG])) {
            return $preempt;
        }

        self::$lastEndpoint = null;

        $endpoints = $this->endpoints();
        $match = $endpoints->match($url);

        if ($match === null) {
            return $preempt;
        }

        self::$lastRung = null;
        self::$certificateRefused = false;

        if (empty($args['sslverify'])) {
            return $preempt;
        }

        $fallback = wp_umbrella_get_service('CertificateFallback');

        $args[self::HANDLED_ARG] = true;
        $args['redirection'] = 0;

        $single = !empty($args[ApiEndpoints::SINGLE_ENDPOINT_ARG]);
        unset($args[ApiEndpoints::SINGLE_ENDPOINT_ARG]);

        $bases = $match['is_default'] && !$single
            ? $endpoints->preferReachable($endpoints->candidates($match['channel']))
            : [$match['base']];
        $firstError = null;

        foreach ($bases as $base) {
            $response = $this->send($fallback, $base . $match['path'], $args);

            if (!is_wp_error($response)) {
                self::$lastEndpoint = $base;
                self::$certificateRefused = false;
                $endpoints->markUp($base);

                return $response;
            }

            if (count($bases) > 1 && $this->canTryAnotherEndpoint($fallback, $response)) {
                $endpoints->markDown($base);
            }

            if ($firstError === null) {
                $firstError = $response;
            }

            if ($this->failedOnCertificate($fallback, $response) && !$fallback->isHostnameMismatch($response->get_error_message())) {
                self::$certificateRefused = true;
            }

            if (!$this->canTryAnotherEndpoint($fallback, $response)) {
                break;
            }
        }

        return $firstError;
    }

    /**
     * @param CertificateFallback $fallback
     * @param string $url
     * @param array $args
     * @return array|\WP_Error
     */
    protected function send($fallback, $url, $args)
    {
        $response = wp_remote_request($url, $args);

        if (!$this->failedOnCertificate($fallback, $response)) {
            $this->rememberRung($response, self::RUNG_DIRECT);

            return $response;
        }

        $bundlePath = $fallback->getBundlePath();

        if ($bundlePath === null) {
            return $response;
        }

        $response = wp_remote_request($url, array_merge($args, [
            'sslcertificates' => $bundlePath,
        ]));

        if (!$this->failedOnCertificate($fallback, $response)) {
            $this->rememberRung($response, self::RUNG_BUNDLE);
        }

        return $response;
    }

    /**
     * @param CertificateFallback $fallback
     * @param \WP_Error $response
     * @return boolean
     */
    protected function canTryAnotherEndpoint($fallback, $response)
    {
        $message = strtolower((string) $response->get_error_message());

        if ($fallback->isCertificateError($message)) {
            return true;
        }

        foreach (self::PRE_REQUEST_ERRORS as $needle) {
            if (strpos($message, $needle) !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return ApiEndpoints
     */
    protected function endpoints()
    {
        $endpoints = wp_umbrella_get_service('ApiEndpoints');

        return $endpoints instanceof ApiEndpoints ? $endpoints : new ApiEndpoints();
    }

    /**
     * @param array|\WP_Error $response
     * @param string $rung
     * @return void
     */
    protected function rememberRung($response, $rung)
    {
        self::$lastRung = is_wp_error($response) ? null : $rung;

        if (self::$lastRung === null) {
            return;
        }

        $fallback = wp_umbrella_get_service('CertificateFallback');

        if ($fallback && $fallback->isActive()) {
            $fallback->clear();
        }
    }

    /**
     * @param CertificateFallback $fallback
     * @param array|\WP_Error $response
     * @return boolean
     */
    protected function failedOnCertificate($fallback, $response)
    {
        return is_wp_error($response) && $fallback->isCertificateError($response->get_error_message());
    }
}
