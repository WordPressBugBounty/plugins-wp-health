<?php
namespace WPUmbrella\Services\Security;

use WPUmbrella\Services\TwoFactor\EncryptionKeyStore;

if (!defined('ABSPATH')) {
    exit;
}

class SaltRotation
{
    const KEYS = [
        'AUTH_KEY',
        'SECURE_AUTH_KEY',
        'LOGGED_IN_KEY',
        'NONCE_KEY',
        'AUTH_SALT',
        'SECURE_AUTH_SALT',
        'LOGGED_IN_SALT',
        'NONCE_SALT',
    ];

    /**
     * @return array{status: string, code: string}
     */
    public function rotate()
    {
        if (is_multisite() && !is_main_site()) {
            return $this->error('not_main_site');
        }

        if ($this->usesLegacyTokenHash()) {
            return $this->error('legacy_token_hash');
        }

        $path = $this->getWpConfigPath();
        if ($path === null) {
            return $this->error('wp_config_not_found');
        }

        if (!is_writable($path) || !is_writable(dirname($path))) {
            return $this->error('wp_config_not_writable');
        }

        $original = @file_get_contents($path);
        if (!is_string($original)) {
            return $this->error('wp_config_not_found');
        }

        $values = [];
        foreach (self::KEYS as $key) {
            $values[$key] = wp_generate_password(64, true, true);
        }

        $content = $this->replaceSalts($original, $values);
        if ($content === null) {
            return $this->error('salts_not_in_wp_config');
        }

        $content = $this->pinTwoFactorKey($content);

        if (!$this->write($path, $original, $content, $values)) {
            return $this->error('write_failed');
        }

        return ['status' => 'success', 'code' => 'rotated'];
    }

    /**
     * Mirrors wp-load.php.
     *
     * @return string|null
     */
    public function getWpConfigPath()
    {
        $abspath = rtrim(ABSPATH, '/\\');

        if (file_exists($abspath . '/wp-config.php')) {
            return $abspath . '/wp-config.php';
        }

        $parent = dirname($abspath);
        if (@file_exists($parent . '/wp-config.php') && !@file_exists($parent . '/wp-settings.php')) {
            return $parent . '/wp-config.php';
        }

        return null;
    }

    /**
     * Returns null unless each key is defined exactly once with a literal string.
     *
     * @param string $content
     * @param array<string, string> $values
     * @return string|null
     */
    public function replaceSalts($content, $values)
    {
        foreach ($values as $key => $value) {
            $pattern = $this->getDefinePattern($key);

            if (preg_match_all($pattern, $content) !== 1) {
                return null;
            }

            $literal = "'" . addcslashes($value, "\\'") . "'";
            $content = preg_replace_callback($pattern, function ($matches) use ($literal) {
                return $matches[1] . $literal . $matches[4];
            }, $content);

            if (!is_string($content)) {
                return null;
            }
        }

        return $content;
    }

    /**
     * @param string $key
     * @return string
     */
    /**
     * The 2FA encryption key is derived from the salts unless
     * WP_UMBRELLA_2FA_KEY is defined: the current key is written next to the
     * salts so stored secrets stay readable.
     *
     * @param string $content
     *
     * @return string
     */
    public function pinTwoFactorKey($content)
    {
        $key = $this->getTwoFactorKey();
        if ($key === null) {
            return $content;
        }

        if (preg_match($this->getDefinePattern(self::KEYS[0]), $content, $matches, PREG_OFFSET_CAPTURE) !== 1) {
            return $content;
        }

        $offset = $matches[0][1];
        $lineStart = strrpos(substr($content, 0, $offset), "\n");
        $lineStart = $lineStart === false ? 0 : $lineStart + 1;

        $line = "define('" . EncryptionKeyStore::CONSTANT_KEY . "', '" . base64_encode($key) . "');\n";

        return substr($content, 0, $lineStart) . $line . substr($content, $lineStart);
    }

    /**
     * @return string|null
     */
    protected function getTwoFactorKey()
    {
        if (defined(EncryptionKeyStore::CONSTANT_KEY)) {
            return null;
        }

        $key = wp_umbrella_get_service('EncryptionKeyStore')->getKey();

        return is_string($key) && $key !== '' ? $key : null;
    }

    /**
     * A secret token stored with the legacy hash depends on the salts.
     *
     * @return bool
     */
    protected function usesLegacyTokenHash()
    {
        return !wp_umbrella_is_new_hash();
    }

    protected function getDefinePattern($key)
    {
        return '/(?<![\w$>:])((?i:define)\s*\(\s*([\'"])' . preg_quote($key, '/') . '\2\s*,\s*)'
            . '(\'(?:[^\'\\\\]|\\\\.)*\'|"(?:[^"\\\\]|\\\\.)*")'
            . '(\s*\))/s';
    }

    /**
     * @param string $path
     * @param string $original
     * @param string $content
     * @param array<string, string> $values
     * @return bool
     */
    protected function write($path, $original, $content, $values)
    {
        $temp = dirname($path) . '/.wp-config-' . uniqid('', true) . '.tmp';

        if (@file_put_contents($temp, $content, LOCK_EX) !== strlen($content)) {
            @unlink($temp);
            return false;
        }

        $perms = @fileperms($path);
        if ($perms !== false) {
            @chmod($temp, $perms & 0777);
        }

        if (!@rename($temp, $path)) {
            @unlink($temp);
            return false;
        }

        $this->invalidateOpcache($path);

        if ($this->isWritten($path, $content, $values)) {
            return true;
        }

        @file_put_contents($path, $original, LOCK_EX);
        $this->invalidateOpcache($path);

        return false;
    }

    /**
     * @param string $path
     * @param string $content
     * @param array<string, string> $values
     * @return bool
     */
    protected function isWritten($path, $content, $values)
    {
        clearstatcache(true, $path);
        $written = @file_get_contents($path);

        if (!is_string($written) || $written !== $content) {
            return false;
        }

        if (strpos(ltrim($written, "\xEF\xBB\xBF \t\r\n"), '<?php') !== 0) {
            return false;
        }

        foreach ($values as $value) {
            if (strpos($written, "'" . addcslashes($value, "\\'") . "'") === false) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param string $path
     */
    protected function invalidateOpcache($path)
    {
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($path, true);
        }
    }

    /**
     * @param string $code
     * @return array{status: string, code: string}
     */
    protected function error($code)
    {
        return ['status' => 'error', 'code' => $code];
    }
}
