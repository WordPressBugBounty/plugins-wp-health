<?php
namespace WPUmbrella\Services\Api;

if (!defined('ABSPATH')) {
    exit;
}

class ApiEndpoints
{
    const OPTION_KEY = 'wp_umbrella_api_endpoints';

    const CHANNEL_API = 'api';

    const CHANNEL_PUBLIC_API = 'public_api';

    const REFRESH_PATH = '/v1/plugin/endpoints';

    const REFRESH_TIMEOUT_SECONDS = 10;

    const MAX_ENDPOINTS = 3;

    const MAX_NEXT_ENDPOINTS = 2;

    const MAX_URL_LENGTH = 255;

    const SINGLE_ENDPOINT_ARG = 'wp_umbrella_single_endpoint';

    const DOWN_SECONDS = 600;

    const ALLOWED_HOSTS = [
        'api-umb1.wp-umbrella.com',
        'public-api.wp-umbrella.com',
    ];

    const ALLOWED_HOST_SUFFIX = '.api.wp-umbrella.com';

    const BUILT_IN_FALLBACKS = [
        self::CHANNEL_API => ['https://api-umb1.wp-umbrella.com'],
        self::CHANNEL_PUBLIC_API => ['https://public-api.wp-umbrella.com'],
    ];

    /**
     * @return boolean
     */
    public function isManaged()
    {
        return defined('WP_UMBRELLA_API_ENDPOINTS_MANAGED') && WP_UMBRELLA_API_ENDPOINTS_MANAGED === true;
    }

    /**
     * @return string[]
     */
    public function channels()
    {
        return [self::CHANNEL_API, self::CHANNEL_PUBLIC_API];
    }

    /**
     * @param string $channel
     * @return string|null
     */
    public function defaultBase($channel)
    {
        if ($channel === self::CHANNEL_API && defined('WP_UMBRELLA_NEW_API_URL')) {
            return rtrim((string) WP_UMBRELLA_NEW_API_URL, '/');
        }

        if ($channel === self::CHANNEL_PUBLIC_API && defined('WP_UMBRELLA_PUBLIC_API_URL')) {
            return rtrim((string) WP_UMBRELLA_PUBLIC_API_URL, '/');
        }

        return null;
    }

    /**
     * @param string $channel
     * @return string[]
     */
    public function candidates($channel)
    {
        $default = $this->defaultBase($channel);

        if ($default === null) {
            return [];
        }

        if (!$this->isManaged()) {
            return [$default];
        }

        $fallbacks = isset(self::BUILT_IN_FALLBACKS[$channel]) ? self::BUILT_IN_FALLBACKS[$channel] : [];

        $stored = array_values(array_diff($this->storedList($channel), [$default]));
        $stored = array_slice($stored, 0, self::MAX_ENDPOINTS - 1);
        $stored[] = $default;

        foreach ($fallbacks as $fallback) {
            if (!in_array($fallback, $stored, true)) {
                $stored[] = $fallback;
            }
        }

        return $stored;
    }

    /**
     * @param string $channel
     * @return string[]
     */
    public function next($channel)
    {
        if (!$this->isManaged()) {
            return [];
        }

        $state = $this->getState();
        $next = isset($state['next'][$channel]) && is_array($state['next'][$channel]) ? $state['next'][$channel] : [];

        $next = array_values(array_diff($this->normalizeList($next, self::MAX_NEXT_ENDPOINTS), $this->candidates($channel)));

        return array_slice($next, 0, self::MAX_NEXT_ENDPOINTS);
    }

    /**
     * Finds the channel of a URL aimed at one of our APIs.
     *
     * @param string $url
     * @return array|null ['channel' => string, 'base' => string, 'path' => string, 'is_default' => bool]
     */
    public function match($url)
    {
        $url = (string) $url;
        $best = null;

        foreach ($this->channels() as $channel) {
            $default = $this->defaultBase($channel);
            $bases = array_merge($this->candidates($channel), $this->next($channel));

            foreach ($bases as $base) {
                if ($url !== $base && strpos($url, $base . '/') !== 0 && strpos($url, $base . '?') !== 0) {
                    continue;
                }

                if ($best !== null && strlen($best['base']) >= strlen($base)) {
                    continue;
                }

                $best = [
                    'channel' => $channel,
                    'base' => $base,
                    'path' => (string) substr($url, strlen($base)),
                    'is_default' => $base === $default,
                ];
            }
        }

        return $best;
    }

    /**
     * @param mixed $url
     * @return string|null
     */
    public function normalizeBase($url)
    {
        if (!is_string($url) || $url === '' || strlen($url) > self::MAX_URL_LENGTH) {
            return null;
        }

        $parts = parse_url(trim($url));

        if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])) {
            return null;
        }

        if (strtolower($parts['scheme']) !== 'https') {
            return null;
        }

        if (isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
            return null;
        }

        if (isset($parts['port']) && (int) $parts['port'] !== 443) {
            return null;
        }

        if (isset($parts['path']) && $parts['path'] !== '' && $parts['path'] !== '/') {
            return null;
        }

        $host = strtolower($parts['host']);

        if (!$this->isAllowedHost($host)) {
            return null;
        }

        return 'https://' . $host;
    }

    /**
     * @param string $host
     * @return boolean
     */
    public function isAllowedHost($host)
    {
        if (in_array($host, self::ALLOWED_HOSTS, true)) {
            return true;
        }

        $suffixLength = strlen(self::ALLOWED_HOST_SUFFIX);

        if (strlen($host) <= $suffixLength || substr($host, -$suffixLength) !== self::ALLOWED_HOST_SUFFIX) {
            return false;
        }

        $label = substr($host, 0, -$suffixLength);

        return (bool) preg_match('/^[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?(\.[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?)*$/', $label);
    }

    /**
     * @param mixed $payload
     * @return boolean
     */
    public function store($payload)
    {
        if (!is_array($payload)) {
            return false;
        }

        $next = isset($payload['next']) && is_array($payload['next']) ? $payload['next'] : [];

        $state = [
            'next' => [],
            'fetched_at' => gmdate('c'),
        ];

        foreach ($this->channels() as $channel) {
            $state[$channel] = $this->normalizeList(isset($payload[$channel]) ? $payload[$channel] : [], self::MAX_ENDPOINTS);
            $state['next'][$channel] = $this->normalizeList(isset($next[$channel]) ? $next[$channel] : [], self::MAX_NEXT_ENDPOINTS);
        }

        update_option(self::OPTION_KEY, $state, true);

        return true;
    }

    /**
     * @return boolean
     */
    public function refresh()
    {
        if (!$this->isManaged() || !wp_umbrella_should_verify_ssl()) {
            return false;
        }

        $default = $this->defaultBase(self::CHANNEL_API);

        if ($default === null) {
            return false;
        }

        $bases = array_merge([$default], array_values(array_diff($this->candidates(self::CHANNEL_API), [$default])));

        foreach ($bases as $base) {
            $response = wp_remote_get($base . self::REFRESH_PATH, [
                'timeout' => self::REFRESH_TIMEOUT_SECONDS,
                'sslverify' => true,
                self::SINGLE_ENDPOINT_ARG => true,
            ]);

            if (is_wp_error($response) || (int) wp_remote_retrieve_response_code($response) !== 200) {
                continue;
            }

            $payload = json_decode((string) wp_remote_retrieve_body($response), true);

            if (is_array($payload) && $this->store($payload)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param string[] $bases
     * @return string[]
     */
    public function preferReachable($bases)
    {
        $reachable = [];
        $down = [];

        foreach ($bases as $base) {
            if ($this->isDown($base)) {
                $down[] = $base;
            } else {
                $reachable[] = $base;
            }
        }

        return array_merge($reachable, $down);
    }

    /**
     * @param string $base
     * @return void
     */
    public function markDown($base)
    {
        set_transient($this->downKey($base), time(), self::DOWN_SECONDS);
    }

    /**
     * @param string $base
     * @return void
     */
    public function markUp($base)
    {
        if ($this->isDown($base)) {
            delete_transient($this->downKey($base));
        }
    }

    /**
     * @param string $base
     * @return boolean
     */
    public function isDown($base)
    {
        return get_transient($this->downKey($base)) !== false;
    }

    /**
     * @param string $base
     * @return string
     */
    protected function downKey($base)
    {
        return 'wp_umbrella_api_down_' . md5($base);
    }

    /**
     * @return array|null
     */
    public function getState()
    {
        $state = get_option(self::OPTION_KEY);

        return is_array($state) ? $state : null;
    }

    /**
     * @param string $channel
     * @return string[]
     */
    protected function storedList($channel)
    {
        $state = $this->getState();

        if ($state === null || !isset($state[$channel]) || !is_array($state[$channel])) {
            return [];
        }

        return $this->normalizeList($state[$channel], self::MAX_ENDPOINTS);
    }

    /**
     * @param mixed $list
     * @param integer $max
     * @return string[]
     */
    protected function normalizeList($list, $max)
    {
        if (!is_array($list)) {
            return [];
        }

        $normalized = [];

        foreach ($list as $url) {
            $base = $this->normalizeBase($url);

            if ($base !== null && !in_array($base, $normalized, true)) {
                $normalized[] = $base;
            }

            if (count($normalized) >= $max) {
                break;
            }
        }

        return $normalized;
    }
}
