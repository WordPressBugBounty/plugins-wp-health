<?php
namespace WPUmbrella\Services;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Whether the site runs on an address WP Umbrella cannot reach, judged by the
 * host of home_url() only. An administrator can say the site is public anyway.
 */
class LocalSite
{
    const OVERRIDE_OPTION = 'wp_umbrella_local_override';

    protected $localTlds = ['local', 'test', 'localhost', 'invalid', 'example'];

    protected $localRanges = [
        '127.0.0.0/8',
        '10.0.0.0/8',
        '172.16.0.0/12',
        '192.168.0.0/16',
        '169.254.0.0/16',
        '::1/128',
        'fc00::/7',
        'fe80::/10',
    ];

    /**
     * @return string
     */
    public function getHost()
    {
        $host = wp_parse_url(home_url(), PHP_URL_HOST);

        if (!is_string($host)) {
            return '';
        }

        return strtolower(trim($host, '[]'));
    }

    /**
     * @param string $host
     */
    public function isLocalHost($host)
    {
        $host = strtolower(trim((string) $host, '[]'));
        $host = rtrim($host, '.');

        if ($host === '') {
            return false;
        }

        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return $this->isLocalIp($host);
        }

        $labels = explode('.', $host);

        return in_array(end($labels), $this->localTlds, true);
    }

    /**
     * @param string $ip
     */
    public function isLocalIp($ip)
    {
        $packed = @inet_pton($ip);
        if ($packed === false) {
            return false;
        }

        foreach ($this->localRanges as $range) {
            list($subnet, $bits) = explode('/', $range);
            $subnetPacked = @inet_pton($subnet);

            if ($subnetPacked === false || strlen($subnetPacked) !== strlen($packed)) {
                continue;
            }

            if ($this->matchesPrefix($packed, $subnetPacked, (int) $bits)) {
                return true;
            }
        }

        return false;
    }

    protected function matchesPrefix($packed, $subnetPacked, $bits)
    {
        $bytes = intdiv($bits, 8);
        $rest = $bits % 8;

        if (substr($packed, 0, $bytes) !== substr($subnetPacked, 0, $bytes)) {
            return false;
        }

        if ($rest === 0) {
            return true;
        }

        $mask = (0xff << (8 - $rest)) & 0xff;

        return (ord($packed[$bytes]) & $mask) === (ord($subnetPacked[$bytes]) & $mask);
    }

    public function hasOverride()
    {
        return (bool) get_option(self::OVERRIDE_OPTION, false);
    }

    public function setOverride()
    {
        update_option(self::OVERRIDE_OPTION, true, false);
    }

    public function resetOverride()
    {
        delete_option(self::OVERRIDE_OPTION);
    }

    public function isLocal()
    {
        $host = $this->getHost();
        $isLocal = !$this->hasOverride() && $this->isLocalHost($host);

        return (bool) apply_filters('wp_umbrella_is_local_site', $isLocal, $host);
    }

    /**
     * @return array{is_local: bool, override: bool, host: string}
     */
    public function getData()
    {
        return [
            'is_local' => $this->isLocal(),
            'override' => $this->hasOverride(),
            'host' => $this->getHost(),
        ];
    }
}
