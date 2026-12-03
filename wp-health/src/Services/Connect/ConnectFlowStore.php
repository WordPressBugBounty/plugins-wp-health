<?php
namespace WPUmbrella\Services\Connect;

use WPUmbrella\Services\TwoFactor\SecretStore;

if (!defined('ABSPATH')) {
    exit;
}

class ConnectFlowStore
{
    const OPTION_PREFIX = 'wp_umbrella_connect_flow_';

    const TTL = 600;

    const PURGE_BATCH = 50;

    /**
     * @var SecretStore
     */
    protected $secretStore;

    public function __construct(?SecretStore $secretStore = null)
    {
        $this->secretStore = $secretStore !== null ? $secretStore : new SecretStore();
    }

    /**
     * @param string|null $httpAuthUser
     * @param string|null $httpAuthPassword
     *
     * @return array{state: string, code_challenge: string}|null
     */
    public function create($httpAuthUser, $httpAuthPassword)
    {
        $protectedPassword = $this->protectPassword($httpAuthPassword);

        if ($protectedPassword === null && is_string($httpAuthPassword) && $httpAuthPassword !== '') {
            return null;
        }

        $this->purgeExpired();

        $state = $this->base64Url(random_bytes(32));
        $verifier = $this->base64Url(random_bytes(48));

        $this->save([
            'state_hash' => $this->hash($state),
            'verifier' => $verifier,
            'user_id' => get_current_user_id(),
            'blog_id' => get_current_blog_id(),
            'site_url' => site_url(),
            'created_at' => time(),
            'http_auth_user' => $httpAuthUser,
            'http_auth_password' => $protectedPassword,
        ]);

        return [
            'state' => $state,
            'code_challenge' => $this->codeChallenge($verifier),
        ];
    }

    /**
     * @return array|null
     */
    public function read()
    {
        $flow = get_option($this->key(), null);

        if (!is_array($flow)) {
            return null;
        }

        if (!isset($flow['user_id'], $flow['blog_id'], $flow['created_at'], $flow['verifier'])) {
            return null;
        }

        if ((int) $flow['user_id'] !== get_current_user_id() || (int) $flow['blog_id'] !== get_current_blog_id()) {
            return null;
        }

        if ((int) $flow['created_at'] + self::TTL < time()) {
            $this->clear();

            return null;
        }

        return $flow;
    }

    /**
     * @param string $state
     *
     * @return bool
     */
    public function burnState($state)
    {
        $flow = $this->read();

        if ($flow === null || !is_string($state) || $state === '') {
            return false;
        }

        if (!isset($flow['state_hash']) || !is_string($flow['state_hash'])) {
            return false;
        }

        if (!hash_equals($flow['state_hash'], $this->hash($state))) {
            return false;
        }

        unset($flow['state_hash']);
        $this->save($flow);

        return true;
    }

    /**
     * @param string $code
     *
     * @return bool
     */
    public function attachCode($code)
    {
        $flow = $this->read();

        if ($flow === null || isset($flow['state_hash']) || isset($flow['code'])) {
            return false;
        }

        $flow['code'] = $code;
        $this->save($flow);

        return true;
    }

    /**
     * @return array|null
     */
    public function takeCode()
    {
        $flow = $this->read();

        if ($flow === null || isset($flow['state_hash']) || !isset($flow['code']) || !is_string($flow['code'])) {
            return null;
        }

        if (!delete_option($this->key())) {
            return null;
        }

        return $flow;
    }

    /**
     * @param array $flow
     *
     * @return string|null
     */
    public function revealPassword($flow)
    {
        if (!isset($flow['http_auth_password']) || !is_string($flow['http_auth_password']) || $flow['http_auth_password'] === '') {
            return null;
        }

        return $this->secretStore->reveal((int) $flow['user_id'], $flow['http_auth_password']);
    }

    /**
     * @return bool
     */
    public function exists()
    {
        return get_option($this->key(), null) !== null;
    }

    public function clear()
    {
        delete_option($this->key());
    }

    /**
     * @param string $verifier
     *
     * @return string
     */
    public function codeChallenge($verifier)
    {
        return $this->base64Url(hash('sha256', $verifier, true));
    }

    protected function purgeExpired()
    {
        global $wpdb;

        $names = $wpdb->get_col($wpdb->prepare(
            "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s ORDER BY option_id ASC LIMIT %d",
            $wpdb->esc_like(self::OPTION_PREFIX) . '%',
            self::PURGE_BATCH
        ));

        foreach ((array) $names as $name) {
            $flow = get_option($name, null);

            if (!is_array($flow) || !isset($flow['created_at']) || (int) $flow['created_at'] + self::TTL < time()) {
                delete_option($name);
            }
        }
    }

    protected function save($flow)
    {
        update_option($this->key(), $flow, false);
    }

    /**
     * @param string|null $password
     *
     * @return string|null
     */
    protected function protectPassword($password)
    {
        if (!is_string($password) || $password === '') {
            return null;
        }

        return $this->secretStore->protect(get_current_user_id(), $password);
    }

    protected function key()
    {
        return self::OPTION_PREFIX . get_current_user_id() . '_' . get_current_blog_id();
    }

    protected function hash($value)
    {
        return hash('sha256', $value);
    }

    protected function base64Url($bytes)
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
