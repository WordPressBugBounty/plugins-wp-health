<?php
namespace WPUmbrella\Services;

use WPUmbrella\Helpers\DataTemporary;

if (!defined('ABSPATH')) {
    exit;
}

class ConnectionState
{
    const OPTION = 'wp_umbrella_connection_state';

    const NOT_CONNECTED = 'not_connected';

    const CONNECTED = 'connected';

    const UNREACHABLE = 'unreachable';

    const NEEDS_RECONNECT = 'needs_reconnect';

    const CHECKED_KEY = 'wp_umbrella_connection_checked';

    const BACKOFF_OPTION = 'wp_umbrella_refusal_backoff';

    const BACKOFF_BASE_SECONDS = 300;

    const BACKOFF_MAX_SECONDS = 21600;

    protected $refusalCodes = ['invalid_token', 'site_not_found', 'missing_credential'];

    /**
     * @param int $status HTTP status, 0 when no answer came back
     * @param mixed $body decoded body
     */
    public function recordCheck($status, $body)
    {
        DataTemporary::setDataByKey(self::CHECKED_KEY, true);

        if ($status >= 200 && $status < 300 && is_array($body) && isset($body['result'])) {
            $this->clear();
            return;
        }

        if ($this->isRefusal($status, $body)) {
            $this->markNeedsReconnect();
            return;
        }

        $stored = $this->getStored();

        if ($stored['last_check_failed_at'] !== null) {
            return;
        }

        $stored['last_check_failed_at'] = time();
        $this->store($stored);
    }

    /**
     * @param int $status
     * @param mixed $body
     */
    public function isRefusal($status, $body)
    {
        if ((int) $status !== 401 || !is_array($body)) {
            return false;
        }

        if (!array_key_exists('status', $body) || !isset($body['code'])) {
            return false;
        }

        return in_array($body['code'], $this->refusalCodes, true);
    }

    public function markNeedsReconnect()
    {
        $stored = $this->getStored();

        if ($stored['lost_at'] !== null) {
            return;
        }

        $stored['lost_at'] = time();
        $this->store($stored);
    }

    /**
     * After a refusal the API is not called again for 5 minutes, doubling on
     * each refusal up to 6 hours.
     */
    public function armBackoff()
    {
        $backoff = get_option(self::BACKOFF_OPTION, []);
        $failures = is_array($backoff) && isset($backoff['failures']) ? (int) $backoff['failures'] + 1 : 1;
        $delay = min(self::BACKOFF_BASE_SECONDS * (2 ** min($failures - 1, 10)), self::BACKOFF_MAX_SECONDS);

        update_option(self::BACKOFF_OPTION, [
            'failures' => $failures,
            'until' => time() + $delay,
        ], false);
    }

    public function isBackingOff()
    {
        $backoff = get_option(self::BACKOFF_OPTION, []);

        return is_array($backoff) && isset($backoff['until']) && time() < (int) $backoff['until'];
    }

    public function clearBackoff()
    {
        if (get_option(self::BACKOFF_OPTION, null) === null) {
            return;
        }

        delete_option(self::BACKOFF_OPTION);
    }

    public function clear()
    {
        $this->clearBackoff();

        if (get_option(self::OPTION, null) === null) {
            return;
        }

        delete_option(self::OPTION);
    }

    /**
     * @return array{lost_at: int|null, last_check_failed_at: int|null}
     */
    public function getStored()
    {
        $stored = get_option(self::OPTION, []);
        if (!is_array($stored)) {
            $stored = [];
        }

        return [
            'lost_at' => isset($stored['lost_at']) && is_numeric($stored['lost_at']) ? (int) $stored['lost_at'] : null,
            'last_check_failed_at' => isset($stored['last_check_failed_at']) && is_numeric($stored['last_check_failed_at']) ? (int) $stored['last_check_failed_at'] : null,
        ];
    }

    /**
     * @param array $options wp-health option, read with secure => false
     */
    public function isConfigured($options)
    {
        return !empty($options['api_key']) || !empty($options['secret_token']) || !empty($options['public_key']);
    }

    /**
     * @param bool $recheck
     *
     * @return array{state: string, lost_at: int|null, last_check_failed_at: int|null}
     */
    public function getData($recheck = false)
    {
        $options = wp_umbrella_get_options([
            'secure' => false,
        ]);

        if (!$this->isConfigured($options)) {
            return [
                'state' => self::NOT_CONNECTED,
                'lost_at' => null,
                'last_check_failed_at' => null,
            ];
        }

        $stored = $this->getStored();

        if ($recheck && $stored['lost_at'] !== null && DataTemporary::getDataByKey(self::CHECKED_KEY) === null) {
            wp_umbrella_get_service('Owner')->getOwnerImplicitApiKey();
            $stored = $this->getStored();
        }

        $state = self::CONNECTED;
        if ($stored['lost_at'] !== null) {
            $state = self::NEEDS_RECONNECT;
        } elseif ($stored['last_check_failed_at'] !== null) {
            $state = self::UNREACHABLE;
        }

        return [
            'state' => $state,
            'lost_at' => $stored['lost_at'],
            'last_check_failed_at' => $stored['last_check_failed_at'],
        ];
    }

    protected function store($stored)
    {
        update_option(self::OPTION, $stored, false);
    }
}
