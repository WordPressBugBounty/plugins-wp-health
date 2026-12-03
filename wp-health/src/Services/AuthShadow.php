<?php
namespace WPUmbrella\Services;

if (!defined('ABSPATH')) {
    exit;
}

class AuthShadow
{
    const NAME_SERVICE = 'AuthShadow';

    const OPTION = 'wp_umbrella_auth_shadow';

    const EVENTS = ['signature', 'fallback_unsigned', 'fallback_invalid'];

    const MAX_ROUTE_LENGTH = 100;

    /**
     * @var bool
     */
    protected static $recorded = false;

    /**
     * @param string $event
     * @param string $route
     */
    public function record($event, $route)
    {
        if (self::$recorded || !in_array($event, self::EVENTS, true)) {
            return;
        }

        if (wp_umbrella_is_signature_only()) {
            return;
        }

        $publicKey = wp_umbrella_get_public_key();
        if (!is_string($publicKey) || $publicKey === '') {
            return;
        }

        self::$recorded = true;

        $stats = $this->getStored();
        $now = time();

        if (!isset($stats['since'])) {
            $stats['since'] = $now;
        }

        $stats[$event] = (isset($stats[$event]) ? (int) $stats[$event] : 0) + 1;

        if ($event !== 'signature') {
            $stats['last_fallback_route'] = substr((string) $route, 0, self::MAX_ROUTE_LENGTH);
            $stats['last_fallback_at'] = $now;
        }

        update_option(self::OPTION, $stats, false);
    }

    /**
     * @return array
     */
    public function getData()
    {
        $data = $this->getStored();
        $data['key_state'] = (string) wp_umbrella_get_key_state();
        $data['verification_disabled_by'] = $this->verificationDisabledBy();

        return $data;
    }

    /**
     * @return string
     */
    protected function verificationDisabledBy()
    {
        if (defined('WP_UMBRELLA_SSL_VERIFY')) {
            return WP_UMBRELLA_SSL_VERIFY ? '' : 'constant';
        }

        return apply_filters('wp_umbrella_ssl_verify', true) ? '' : 'filter';
    }

    /**
     * @return array
     */
    protected function getStored()
    {
        $stats = get_option(self::OPTION, []);

        return is_array($stats) ? $stats : [];
    }
}
