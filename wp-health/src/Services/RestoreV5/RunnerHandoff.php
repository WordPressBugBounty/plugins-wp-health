<?php
namespace WPUmbrella\Services\RestoreV5;

class RunnerHandoff
{
    const DEPOSIT_ACTION = 'restore.deposit';

    const GATEWAY_FILE = 'umbrella-gateway.php';

    const ENTRY_CLASS = 'UmbrellaRestoreV5Entry';

    const MAX_BODY_BYTES = 65537;

    /**
     * @return string
     */
    public function gatewayPath()
    {
        $directory = defined('WP_UMBRELLA_DIR') ? WP_UMBRELLA_DIR : rtrim(WP_PLUGIN_DIR, '/\\') . '/wp-health';

        return rtrim($directory, '/\\') . '/' . self::GATEWAY_FILE;
    }

    /**
     * @param array $headers lowercase names
     *
     * @return bool
     */
    public function isDeposit(array $headers)
    {
        return isset($headers['x-action']) && $headers['x-action'] === self::DEPOSIT_ACTION;
    }

    /**
     * @return array
     */
    public function requestFromGlobals()
    {
        $uri = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '/';
        $path = parse_url($uri, PHP_URL_PATH);

        return [
            'method' => isset($_SERVER['REQUEST_METHOD']) ? strtoupper((string) $_SERVER['REQUEST_METHOD']) : 'GET',
            'path' => is_string($path) && $path !== '' ? $path : '/',
            'query' => isset($_SERVER['QUERY_STRING']) ? (string) $_SERVER['QUERY_STRING'] : '',
            'headers' => $this->headers(),
            'body' => $this->rawBody(),
        ];
    }

    /**
     * @return array lowercase names
     */
    public function headers()
    {
        $headers = [];

        foreach ($_SERVER as $name => $value) {
            if (strpos($name, 'HTTP_') === 0) {
                $headers[strtolower(str_replace('_', '-', substr($name, 5)))] = (string) $value;
            } elseif ($name === 'CONTENT_TYPE' || $name === 'CONTENT_LENGTH') {
                $headers[strtolower(str_replace('_', '-', $name))] = (string) $value;
            }
        }

        return $headers;
    }

    /**
     * @param array $request
     *
     * @return array status, headers, body
     */
    public function handle(array $request)
    {
        $gateway = $this->gatewayPath();

        if (!is_file($gateway)) {
            return [
                'status' => 200,
                'headers' => ['Content-Type' => 'application/json'],
                'body' => '{"ok":false,"code":"DEPOSIT_FAILED"}',
            ];
        }

        if (!defined('WP_SANDBOX_SCRAPING')) {
            define('WP_SANDBOX_SCRAPING', true);
        }

        $level = ob_get_level();
        $finished = false;

        register_shutdown_function(function () use ($level, &$finished) {
            if ($finished) {
                return;
            }

            while (ob_get_level() > $level) {
                ob_end_clean();
            }

            $error = error_get_last();

            if ($error !== null && ($error['type'] & (E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR)) !== 0) {
                error_log('WP Umbrella restore runner stopped: ' . $error['message']);
            }

            if (!headers_sent()) {
                $protocol = isset($_SERVER['SERVER_PROTOCOL']) ? (string) $_SERVER['SERVER_PROTOCOL'] : '';

                if (preg_match('#^HTTP/[0-9.]+$#D', $protocol) !== 1) {
                    $protocol = 'HTTP/1.1';
                }

                header($protocol . ' 403 Forbidden', true, 403);
            }
        });

        $reporting = error_reporting(0);

        ob_start(function () {
            return '';
        });

        try {
            if (!defined('UMBRELLA_RESTORE_V5_EMBEDDED')) {
                define('UMBRELLA_RESTORE_V5_EMBEDDED', true);
            }

            require_once $gateway;

            $entry = self::ENTRY_CLASS;
            $response = $entry::handle($request, $gateway, rtrim(ABSPATH, '/\\'));
        } catch (\Throwable $e) {
            return $this->refusal();
        } finally {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }

            error_reporting($reporting);
            $finished = true;
        }

        if (!is_array($response) || !isset($response['status'], $response['headers'], $response['body'])
            || !is_int($response['status']) || !is_array($response['headers']) || !is_string($response['body'])) {
            return $this->refusal();
        }

        return $response;
    }

    /**
     * @param array $response
     *
     * @return void
     */
    public function emit(array $response)
    {
        http_response_code($response['status']);

        foreach ($response['headers'] as $name => $value) {
            header($name . ': ' . $value, true);
        }

        echo $response['body'];
    }

    /**
     * @return array
     */
    public function refusal()
    {
        return ['status' => 403, 'headers' => [], 'body' => ''];
    }

    /**
     * @return string
     */
    protected function rawBody()
    {
        $body = file_get_contents('php://input', false, null, 0, self::MAX_BODY_BYTES);

        return is_string($body) ? $body : '';
    }
}
