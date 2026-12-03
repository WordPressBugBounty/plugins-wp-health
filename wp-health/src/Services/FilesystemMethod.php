<?php
namespace WPUmbrella\Services;

class FilesystemMethod
{
    const DIRECT_OPTION = 'wp_umbrella_filesystem_direct_until';

    const DIRECT_TTL = 3600;

    protected static $registered = false;

    protected static $incomingMethod = null;

    public function preferDirect()
    {
        if (self::$registered) {
            return;
        }

        self::$registered = true;

        add_filter('filesystem_method', [$this, 'filterMethod'], WP_UMBRELLA_MAX_PRIORITY_HOOK, 4);
    }

    public function requestDirect()
    {
        global $wp_filesystem;

        update_site_option(self::DIRECT_OPTION, time() + self::DIRECT_TTL);

        if (is_object($wp_filesystem) && (!isset($wp_filesystem->method) || $wp_filesystem->method !== 'direct')) {
            $wp_filesystem = null;
        }
    }

    public function filterMethod($method, $args = [], $context = '', $allowRelaxedFileOwnership = false)
    {
        self::$incomingMethod = $method;

        if ($method === 'direct' || !$this->directAllowedByConstant()) {
            return $method;
        }

        if (!$this->secuPressForcesFtp() && !$this->directRequested()) {
            return $method;
        }

        return $this->canWriteDirectly($context, $allowRelaxedFileOwnership) ? 'direct' : $method;
    }

    /**
     * @return array{method: string|null, forced_method: string|null, forced_by: string|null, direct_possible: bool, direct_requested: bool}
     */
    public function diagnostic()
    {
        $this->preferDirect();

        if (!function_exists('get_filesystem_method')) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }

        self::$incomingMethod = null;
        $method = get_filesystem_method();
        $forcedMethod = self::$incomingMethod;

        $directPossible = $this->directAllowedByConstant() && $this->canWriteDirectly('', false);

        $forcedBy = null;
        if ($forcedMethod !== null && $forcedMethod !== 'direct' && !defined('FS_METHOD') && $directPossible) {
            $forcedBy = $this->secuPressForcesFtp() ? 'secupress' : 'filter';
        }

        return [
            'method' => is_string($method) ? $method : null,
            'forced_method' => $forcedMethod,
            'forced_by' => $forcedBy,
            'direct_possible' => $directPossible,
            'direct_requested' => $this->directRequested(),
        ];
    }

    protected function directAllowedByConstant()
    {
        return !defined('FS_METHOD') || FS_METHOD === 'direct';
    }

    protected function secuPressForcesFtp()
    {
        return function_exists('secupress_is_submodule_active') && secupress_is_submodule_active('plugins-themes', 'force-ftp');
    }

    protected function directRequested()
    {
        return (int) get_site_option(self::DIRECT_OPTION, 0) > time();
    }

    /**
     * Same test as get_filesystem_method() in wp-admin/includes/file.php.
     */
    protected function canWriteDirectly($context, $allowRelaxedFileOwnership)
    {
        if (!$context) {
            $context = WP_CONTENT_DIR;
        }

        if (defined('WP_LANG_DIR') && WP_LANG_DIR === $context && !is_dir($context)) {
            $context = dirname($context);
        }

        $tempFile = trailingslashit($context) . 'temp-write-test-' . str_replace('.', '-', uniqid('', true));
        $handle = @fopen($tempFile, 'w');

        if (!$handle) {
            return false;
        }

        $wpFileOwner = false;
        $tempFileOwner = false;

        if (function_exists('fileowner')) {
            $wpFileOwner = @fileowner(ABSPATH . 'wp-admin/includes/file.php');
            $tempFileOwner = @fileowner($tempFile);
        }

        fclose($handle);
        @unlink($tempFile);

        if ($wpFileOwner !== false && $wpFileOwner === $tempFileOwner) {
            return true;
        }

        return (bool) $allowRelaxedFileOwnership;
    }
}
