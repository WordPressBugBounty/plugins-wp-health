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

    protected $refusalCodes = ['invalid_token', 'site_not_found'];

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

    public function clear()
    {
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
