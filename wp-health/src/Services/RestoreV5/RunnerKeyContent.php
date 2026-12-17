<?php
namespace WPUmbrella\Services\RestoreV5;

if (!defined('ABSPATH')) {
    exit;
}

class RunnerKeyContent
{
    const VERSION = 1;

    const MEMBERS = ['version', 'projectId', 'home', 'keyId', 'publicKey', 'updatedAt'];

    /**
     * @param array $options
     * @param string $home
     * @param int $now
     *
     * @return array|null
     */
    public function build($options, $home, $now)
    {
        $projectId = isset($options['project_id']) ? (int) $options['project_id'] : 0;
        $keyId = isset($options['key_id']) ? $options['key_id'] : '';
        $publicKey = $this->normalizePublicKey(isset($options['public_key']) ? $options['public_key'] : '');

        if ($projectId <= 0 || $publicKey === null) {
            return null;
        }

        if (!is_string($keyId) || preg_match('/^[0-9a-f]{16}$/D', $keyId) !== 1) {
            return null;
        }

        if (!$this->isAbsoluteHome($home)) {
            return null;
        }

        return [
            'version' => self::VERSION,
            'projectId' => $projectId,
            'home' => $home,
            'keyId' => $keyId,
            'publicKey' => $publicKey,
            'updatedAt' => (int) $now,
        ];
    }

    /**
     * @param array $content
     *
     * @return string|null
     */
    public function encode($content)
    {
        $json = json_encode($content, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return is_string($json) ? $json : null;
    }

    /**
     * @param string $json
     *
     * @return array|null
     */
    public function decode($json)
    {
        $content = json_decode((string) $json, true);

        if (!is_array($content) || array_keys($content) !== self::MEMBERS) {
            return null;
        }

        if ($content['version'] !== self::VERSION || !is_int($content['projectId']) || !is_int($content['updatedAt'])) {
            return null;
        }

        if (!is_string($content['home']) || !is_string($content['keyId']) || !is_string($content['publicKey'])) {
            return null;
        }

        return $content;
    }

    /**
     * @param array $stored
     * @param array $wanted
     *
     * @return bool
     */
    public function sameIdentity($stored, $wanted)
    {
        foreach (['projectId', 'home', 'keyId', 'publicKey'] as $member) {
            if ($stored[$member] !== $wanted[$member]) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param mixed $home
     *
     * @return bool
     */
    protected function isAbsoluteHome($home)
    {
        $pattern = '#^https?://([^\x00-\x20\x7f/\\\\?\#@:\[\]%]+|\[[0-9a-f:.]+\])'
            . '(?::([0-9]{1,5}))?(/[^\x00-\x20\x7f]*)?$#Diu';

        if (!is_string($home) || preg_match($pattern, $home, $matches) !== 1) {
            return false;
        }

        if (isset($matches[2]) && $matches[2] !== '' && ((int) $matches[2] < 1 || (int) $matches[2] > 65535)) {
            return false;
        }

        if (parse_url($home, PHP_URL_HOST) !== $matches[1]) {
            return false;
        }

        $host = strtolower($matches[1]);
        $runnerHost = $this->runnerHost($host);

        return $runnerHost !== null && $runnerHost === $this->whatwgHost($host);
    }

    /**
     * The host the runner derives from home: lower case, then idn_to_ascii (UTS46, flags 0) when it is not ASCII.
     *
     * @param string $host
     *
     * @return string|null
     */
    protected function runnerHost($host)
    {
        if (preg_match('/[^\x00-\x7f]/', $host) !== 1) {
            return $host;
        }

        $ascii = function_exists('idn_to_ascii') ? idn_to_ascii($host, 0, INTL_IDNA_VARIANT_UTS46) : false;

        return is_string($ascii) && $ascii !== '' ? $ascii : null;
    }

    /**
     * The host the worker reads with new URL(home).host, or null when the WHATWG parser rejects it.
     *
     * @param string $host
     *
     * @return string|null
     */
    protected function whatwgHost($host)
    {
        if ($host[0] === '[') {
            return $this->whatwgIpv6(substr($host, 1, -1));
        }

        $ascii = $host;

        if (preg_match('/[^\x00-\x7f]|(?:^|\.)xn--/', $host) === 1) {
            if (!function_exists('idn_to_ascii')) {
                return null;
            }

            $flags = IDNA_NONTRANSITIONAL_TO_ASCII | IDNA_CHECK_BIDI | IDNA_CHECK_CONTEXTJ;
            $ascii = idn_to_ascii($host, $flags, INTL_IDNA_VARIANT_UTS46);
        }

        if (!is_string($ascii) || preg_match('/^[^\x00-\x20\x7f-\xff#%\/:<>?@\[\\\\\]^|]+$/D', $ascii) !== 1) {
            return null;
        }

        $labels = explode('.', $ascii);

        if (count($labels) > 1 && end($labels) === '') {
            array_pop($labels);
        }

        if (preg_match('/^(?:[0-9]+|0x[0-9a-f]*)$/D', end($labels)) !== 1) {
            return $ascii;
        }

        $octet = '(?:25[0-5]|2[0-4][0-9]|1[0-9]{2}|[1-9]?[0-9])';

        return preg_match('/^' . $octet . '(?:\.' . $octet . '){3}$/D', $ascii) === 1 ? $ascii : null;
    }

    /**
     * new URL serializes an IPv6 host in lower case, without leading zeros, the first longest zero run as "::".
     *
     * @param string $address
     *
     * @return string|null
     */
    protected function whatwgIpv6($address)
    {
        if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) === false) {
            return null;
        }

        $pieces = array_values(unpack('n8', inet_pton($address)));
        $start = -1;
        $length = 1;

        for ($i = 0; $i < 8; $i++) {
            $run = 0;

            while ($i + $run < 8 && $pieces[$i + $run] === 0) {
                $run++;
            }

            if ($run > $length) {
                $start = $i;
                $length = $run;
            }
        }

        $hex = array_map('dechex', $pieces);

        if ($start < 0) {
            return '[' . implode(':', $hex) . ']';
        }

        $head = implode(':', array_slice($hex, 0, $start));
        $tail = implode(':', array_slice($hex, $start + $length));

        return '[' . $head . '::' . $tail . ']';
    }

    /**
     * @param mixed $publicKey
     *
     * @return string|null
     */
    protected function normalizePublicKey($publicKey)
    {
        if (!is_string($publicKey) || $publicKey === '') {
            return null;
        }

        if (preg_match('/^[0-9a-fA-F]{64}$/D', $publicKey) === 1) {
            return base64_encode(hex2bin($publicKey));
        }

        $raw = base64_decode($publicKey, true);

        if ($raw === false || strlen($raw) !== 32) {
            return null;
        }

        return base64_encode($raw);
    }
}
