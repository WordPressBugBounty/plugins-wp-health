<?php

use WPUmbrella\Core\Kernel;

function wp_umbrella_init_defined_standalone()
{
    define('WP_UMBRELLA_MAX_PRIORITY_HOOK', 2147483647);
    define('WP_UMBRELLA_NAME', 'WP Umbrella');
    define('WP_UMBRELLA_SLUG', 'wp-health');
    define('WP_UMBRELLA_OPTION_GROUP', 'group-wp-health');
    define('WP_UMBRELLA_VERSION', '3.0.1');
    define('WP_UMBRELLA_GOD_HANDLER_VERSION', '1.0.1');
    define('WP_UMBRELLA_PHP_MIN', '7.4');

    define('WP_UMBRELLA_DIR', __DIR__);
    define('WP_UMBRELLA_DIR_MAIN_FILE', WP_UMBRELLA_DIR . '/wp-health.php');
    define('WP_UMBRELLA_DIR_TEMP_RESTORE', WP_UMBRELLA_DIR . '/temp-restore');
    define('WP_UMBRELLA_LANGUAGES', WP_UMBRELLA_DIR . '/languages/');
    define('WP_UMBRELLA_DIR_DIST', WP_UMBRELLA_DIR . '/dist');
    define('WP_UMBRELLA_SITE_URL', 'https://wp-umbrella.com');

    if (file_exists(ABSPATH . 'wp-umbrella-config.php')) {
        require_once ABSPATH . '/wp-umbrella-config.php';
    } else {
        define('WP_UMBRELLA_NEW_API_URL', 'https://eu1-wp.api.wp-umbrella.com');
        define('WP_UMBRELLA_API_ENDPOINTS_MANAGED', true);
        define('WP_UMBRELLA_APP_URL', 'https://app.wp-umbrella.com');
        define('WP_UMBRELLA_DEBUG', false);
    }

    if (!defined('WP_UMBRELLA_PUBLIC_API_URL')) {
        define('WP_UMBRELLA_PUBLIC_API_URL', 'https://eu1-public.api.wp-umbrella.com');
    }
}

function wp_umbrella_init_defined()
{
    if (defined('WP_UMBRELLA_NAME')) {
        return;
    }

    wp_umbrella_init_defined_standalone();

    define('WP_UMBRELLA_BNAME', plugin_basename(__DIR__ . '/wp-health.php'));

    $dirUrl = plugin_dir_url(__FILE__);

    if (substr_count($dirUrl, 'wp-content/plugins') >= 2) {
        $dirUrl = sprintf('%s/%s', untrailingslashit(site_url()), 'wp-content/plugins/wp-health/');
    }

    $local = ['wp-health.local', 'umbrella.local', 'umbrella-test.local', 'multisite.local', 'wp-umbrella.local', 'localhost'];
    if (isset($_SERVER['HTTP_HOST']) && in_array($_SERVER['HTTP_HOST'], $local, true)) {
        $dirUrl = 'http://' . $_SERVER['HTTP_HOST'] . '/wp-content/plugins/wp-health/'; // Because of symlink
    }

    define('WP_UMBRELLA_DIRURL', $dirUrl);
    define('WP_UMBRELLA_URL_DIST', $dirUrl . 'dist');

    define('WP_UMBRELLA_TEMPLATES', WP_UMBRELLA_DIR . '/templates');
    define('WP_UMBRELLA_TEMPLATES_ADMIN', WP_UMBRELLA_TEMPLATES . '/admin');
    define('WP_UMBRELLA_TEMPLATES_ADMIN_NOTICES', WP_UMBRELLA_TEMPLATES_ADMIN . '/notices');
    define('WP_UMBRELLA_TEMPLATES_ADMIN_PAGES', WP_UMBRELLA_TEMPLATES_ADMIN . '/pages');
    define('WP_UMBRELLA_TEMPLATES_TWO_FACTOR', WP_UMBRELLA_TEMPLATES . '/two-factor');
}

/**
 * Check compatibility this WP Umbrella with WordPress config.
 */
function wp_umbrella_is_compatible()
{
    // Check php version.
    if (version_compare(PHP_VERSION, WP_UMBRELLA_PHP_MIN) < 0) {
        add_action('admin_notices', 'wp_umbrella_php_min_compatibility');

        return false;
    }

    return true;
}

/**
 * Admin notices if wp_umbrella not compatible.
 */
function wp_umbrella_php_min_compatibility()
{
    if (!file_exists(WP_UMBRELLA_TEMPLATES_ADMIN_NOTICES . '/php-min.php')) {
        return;
    }

    include_once WP_UMBRELLA_TEMPLATES_ADMIN_NOTICES . '/php-min.php';
}

/**
 * Get a service.
 *
 * @param string $service
 *
 * @return object
 */
function wp_umbrella_get_service($service)
{
    return Kernel::getContainer()->get($service);
}

/**
 * Get all options.
 *
 * @return array
 */
function wp_umbrella_get_options($options = ['secure' => true])
{
    $secure = $options['secure'] ?? true;
    return wp_umbrella_get_service('Option')->getOptions([
        'secure' => $secure,
    ]);
}

/**
 * Get option.
 *
 * @param string $key
 *
 * @return any
 */
function wp_umbrella_get_option($key, $secure = true)
{
    return wp_umbrella_get_service('Option')->getOption($key, $secure);
}

/**
 * @return bool
 */
function wp_umbrella_allowed()
{
    return wp_umbrella_get_option('allowed');
}

/**
 * @return bool
 */
function wp_umbrella_current_user_can_manage_settings()
{
    return wp_umbrella_get_service('WhiteLabel')->currentUserCanManageSettings();
}

/**
 * Get API KEY.
 *
 * @return string | false
 */
function wp_umbrella_get_api_key()
{
    return wp_umbrella_get_option('api_key', false);
}

function wp_umbrella_get_project_id()
{
    return wp_umbrella_get_option('project_id');
}

function wp_umbrella_get_secret_token()
{
    return wp_umbrella_get_option('secret_token', false);
}

function wp_umbrella_get_request_token()
{
    return wp_umbrella_get_option('request_token', false);
}

function wp_umbrella_get_public_key()
{
    return wp_umbrella_get_option('public_key', false);
}

function wp_umbrella_get_key_id()
{
    return wp_umbrella_get_option('key_id', false);
}

function wp_umbrella_get_key_state()
{
    return wp_umbrella_get_option('key_state', false);
}

function wp_umbrella_is_signature_only()
{
    if (wp_umbrella_get_key_state() !== 'new') {
        return false;
    }

    $publicKey = wp_umbrella_get_public_key();

    return is_string($publicKey) && $publicKey !== '';
}

function wp_umbrella_set_key_state($state)
{
    $option = wp_umbrella_get_service('Option');
    $options = $option->getOptions(['secure' => false]);
    $options['key_state'] = $state;
    $option->setOptions($options);
}

function wp_umbrella_get_outbound_bearer()
{
    $requestToken = wp_umbrella_get_request_token();
    if ($requestToken) {
        return $requestToken;
    }
    return wp_umbrella_get_api_key();
}

function wp_umbrella_clear_request_token()
{
    $option = wp_umbrella_get_service('Option');
    $options = $option->getOptions(['secure' => false]);
    $options['request_token'] = '';
    $option->setOptions($options);
}

/**
 * @param array $fields
 * @return string
 */
function wp_umbrella_sign_admin_request(array $fields)
{
    $fields = array_map('strval', $fields);
    ksort($fields);

    return hash_hmac('sha256', wp_json_encode($fields), wp_salt('nonce'));
}

/**
 * @param array $fields
 * @param mixed $signature
 * @param mixed $timestamp
 * @return boolean
 */
function wp_umbrella_verify_admin_request(array $fields, $signature, $timestamp)
{
    if (!is_string($signature) || $signature === '') {
        return false;
    }

    if (!ctype_digit((string) $timestamp)) {
        return false;
    }

    if (abs(time() - (int) $timestamp) > 300) {
        return false;
    }

    return hash_equals(wp_umbrella_sign_admin_request($fields), $signature);
}

/**
 * @param string $kind
 * @param string $timestamp
 * @return string Empty when no token could be issued
 */
function wp_umbrella_issue_loopback_token($kind, $timestamp)
{
    try {
        return (string) wp_umbrella_get_service('LoopbackToken')->issue($kind, $timestamp);
    } catch (\Throwable $e) {
        return '';
    }
}

/**
 * @return array
 */
function wp_umbrella_snapshot_request_body()
{
    $timestamp = (string) time();

    $body = [
        'action' => 'wp_umbrella_snapshot_data',
        'nonce' => wp_create_nonce('wp_umbrella_snapshot_data'),
        'timestamp' => $timestamp,
        'signature' => wp_umbrella_sign_admin_request([
            'action' => 'wp_umbrella_snapshot_data',
            'timestamp' => $timestamp,
        ]),
    ];

    $token = wp_umbrella_issue_loopback_token(\WPUmbrella\Services\Loopback\SignedLoopback::SNAPSHOT, $timestamp);
    if ($token !== '') {
        $body[\WPUmbrella\Services\Loopback\SignedLoopback::TOKEN_FIELD] = $token;
    }

    return $body;
}

/**
 * Some hosts reject a POST to /wp-admin/ without a Referer or a user agent starting with "WordPress/".
 *
 * @return array
 */
function wp_umbrella_snapshot_request_args()
{
    return [
        'timeout' => 30,
        'blocking' => false,
        'sslverify' => apply_filters('https_local_ssl_verify', false),
        'user-agent' => wp_umbrella_worker_user_agent(),
        'headers' => [
            'Referer' => admin_url(),
        ],
        'body' => wp_umbrella_snapshot_request_body(),
    ];
}

/**
 * @return string
 */
function wp_umbrella_worker_user_agent()
{
    return 'WordPress/' . get_bloginfo('version') . '; ' . home_url('/') . '; WPUmbrella';
}

function wp_umbrella_request_token_from_response($response)
{
    if (!is_array($response) || !isset($response['request_token'])) {
        return null;
    }
    if (!is_string($response['request_token']) || empty($response['request_token'])) {
        return null;
    }
    return $response['request_token'];
}

function wp_umbrella_signing_key_from_response($response)
{
    if (!is_array($response)) {
        return null;
    }

    if (!isset($response['signing_public_key']) || !isset($response['key_id'])) {
        return null;
    }

    $publicKey = $response['signing_public_key'];
    $keyId = $response['key_id'];

    if (!is_string($publicKey) || $publicKey === '') {
        return null;
    }

    if (!is_string($keyId) || $keyId === '') {
        return null;
    }

    return [
        'public_key' => $publicKey,
        'key_id' => $keyId,
    ];
}

/**
 * Why the site must not call the API right now, or null when it can.
 *
 * @return \WP_Error|null
 */
function wp_umbrella_outbound_blocked()
{
    $connectionState = wp_umbrella_get_service('ConnectionState');

    if (!wp_umbrella_get_outbound_bearer()) {
        $connectionState->markNeedsReconnect();
        return new \WP_Error('wp_umbrella_missing_credential', 'This site holds no credential for the API.');
    }

    if ($connectionState->isBackingOff()) {
        return new \WP_Error('wp_umbrella_refused', 'The API refused this site, waiting before trying again.');
    }

    return null;
}

function wp_umbrella_handle_outbound_response($response)
{
    if (is_wp_error($response)) {
        return $response;
    }

    $code = (int) wp_remote_retrieve_response_code($response);
    if ($code >= 200 && $code < 300) {
        wp_umbrella_get_service('ConnectionState')->clearBackoff();
        return $response;
    }

    if ($code !== 401) {
        return $response;
    }

    $endpoint = \WPUmbrella\Actions\Tls\ApiCertificateRetry::lastEndpoint();
    if ($endpoint !== null && $endpoint !== (new \WPUmbrella\Services\Api\ApiEndpoints())->defaultBase(\WPUmbrella\Services\Api\ApiEndpoints::CHANNEL_API)) {
        return $response;
    }

    $body = json_decode(wp_remote_retrieve_body($response), true);
    if (!is_array($body) || !isset($body['code'])) {
        return $response;
    }

    $connectionState = wp_umbrella_get_service('ConnectionState');
    if ($connectionState->isRefusal($code, $body)) {
        $connectionState->markNeedsReconnect();
        $connectionState->armBackoff();
    }

    if ($body['code'] !== 'invalid_token') {
        return $response;
    }

    if (!wp_umbrella_get_request_token()) {
        return $response;
    }

    // Without an api_key the site cannot pair again: dropping the token would
    // leave it with nothing. It is kept until someone reconnects the site.
    if (!wp_umbrella_get_api_key()) {
        return $response;
    }

    wp_umbrella_clear_request_token();

    return $response;
}

function wp_umbrella_generate_random_string($length = 64)
{
    $randomCharacters = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';

    $maxIndex = strlen($randomCharacters) - 1;
    $randomString = '';

    try {
        for ($i = 0; $i < $length; $i++) {
            $randomString .= $randomCharacters[random_int(0, $maxIndex)];
        }
    } catch (\Exception $e) {
        return wp_generate_password($length, false);
    }

    return $randomString;
}

/**
 * maybe_unserialize() without object instantiation.
 *
 * @param mixed $value
 * @return mixed
 */
function wp_umbrella_safe_unserialize($value)
{
    if (!is_string($value) || !is_serialized($value)) {
        return $value;
    }

    return @unserialize(trim($value), ['allowed_classes' => false]);
}

/**
 * Whether outbound requests must validate the TLS certificate.
 *
 * Define WP_UMBRELLA_SSL_VERIFY, or hook wp_umbrella_ssl_verify, to force it.
 *
 * @return boolean
 */
function wp_umbrella_should_verify_ssl()
{
    if (defined('WP_UMBRELLA_SSL_VERIFY')) {
        return (bool) WP_UMBRELLA_SSL_VERIFY;
    }

    return (bool) apply_filters('wp_umbrella_ssl_verify', true);
}

/**
 * Whether the WP Umbrella API is reached with a validated TLS certificate.
 *
 * @return boolean
 */
function wp_umbrella_is_api_channel_verified()
{
    if (is_array(get_option(\WPUmbrella\Services\Tls\CertificateFallback::OPTION_KEY))) {
        return false;
    }

    return wp_umbrella_should_verify_ssl();
}

/**
 * Log a debug message when WP_UMBRELLA_DEBUG is enabled.
 *
 * @param string $message
 */
function wp_umbrella_debug_log($message)
{
    if (defined('WP_UMBRELLA_DEBUG') && WP_UMBRELLA_DEBUG) {
        error_log('[WP Umbrella] ' . $message);
    }
}

function wp_umbrella_is_new_hash()
{
    return get_option('_wp_umbrella_is_new_hash', false);
}

function wp_umbrella_init_new_hash()
{
    return update_option('_wp_umbrella_is_new_hash', true, false);
}

function wp_umbrella_rollback_new_hash()
{
    return update_option('_wp_umbrella_is_new_hash', false, false);
}

/**
 * From SecuPress
 */
function wp_umbrella_remove_file($file)
{
    if (is_link($file)) {
        return @unlink($file);
    }
    // Try to delete.
    if (file_exists($file) && !@unlink($file)) {
        try {
            // Or try to empty it. A host that refuses the unlink often refuses
            // the write too, and fopen then hands back false.
            $handler = @fopen($file, 'w');
            if (!is_resource($handler)) {
                // Or try to rename it.
                return @rename($file, $file . '.old');
            }

            $responsefWrite = @fwrite($handler, '<?php // File removed by WP Umbrella');
            @fclose($handler);
            if (!$responsefWrite) {
                // Or try to rename it.
                return @rename($file, $file . '.old');
            }
        } catch (\Throwable $e) {
        }
    }
    return true;
}

function wp_umbrella_discard_file($path)
{
    if (is_link($path)) {
        @unlink($path);
        return;
    }

    $handle = @fopen($path, 'r+');
    if ($handle !== false) {
        @ftruncate($handle, 0);
        @fclose($handle);
    }

    @unlink($path);
}
