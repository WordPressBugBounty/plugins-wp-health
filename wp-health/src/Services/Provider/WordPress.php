<?php
namespace WPUmbrella\Services\Provider;

if (!defined('ABSPATH')) {
    exit;
}

use WPUmbrella\DataTransferObject\WordPressUpdate;
use WPUmbrella\Services\Core\UpdateOffers;

class WordPress
{
    const NAME_SERVICE = 'WordPressProvider';

    public function getMemoryLimitBytes()
    {
        try {
            $value = @ini_get('memory_limit');
            $value = trim($value);
            $last = strtolower($value[strlen($value) - 1]);
            $value = (int) substr($value, 0, -1);
        } catch (\Exception $e) {
            return 256 * 1024 * 1024;
        }

        if (!$value || $value <= 0 || $value === '-1') {
            return 256 * 1024 * 1024;
        }

        if ($last == 'g') {
            $value *= 1024 * 1024 * 1024;
        } elseif ($last == 'm') {
            $value *= 1024 * 1024;
        } elseif ($last == 'k') {
            $value *= 1024;
        }

        return $value;
    }

    /**
     * @return array
     */
    public function getPhpExtensions()
    {
        $modules = [
            'curl' => [
                'function' => 'curl_version',
                'key' => 'curl',
                'is_installed' => true,
            ],
            'dom' => [
                'class' => 'DOMNode',
                'key' => 'dom',
                'is_installed' => true,
            ],
            'exif' => [
                'function' => 'exif_read_data',
                'key' => 'exif',
                'is_installed' => true,
            ],
            'fileinfo' => [
                'function' => 'finfo_file',
                'key' => 'fileinfo',
                'is_installed' => true,
            ],
            'hash' => [
                'function' => 'hash',
                'key' => 'hash',
                'is_installed' => true,
            ],
            'json' => [
                'function' => 'json_last_error',
                'key' => 'json',
                'is_installed' => true,
            ],
            'mbstring' => [
                'function' => 'mb_check_encoding',
                'key' => 'mbstring',
                'is_installed' => true,
            ],
            'mysqli' => [
                'function' => 'mysqli_connect',
                'key' => 'mysqli',
                'is_installed' => true,
            ],
            'libsodium' => [
                'constant' => 'SODIUM_LIBRARY_VERSION',
                'key' => 'libsodium',
                'is_installed' => true,
                'php_bundled_version' => '7.2.0',
            ],
            'openssl' => [
                'function' => 'openssl_encrypt',
                'key' => 'openssl',
                'is_installed' => true,
            ],
            'pcre' => [
                'function' => 'preg_match',
                'key' => 'pcre',
                'is_installed' => true,
            ],
            'imagick' => [
                'extension' => 'imagick',
                'key' => 'imagick',
                'is_installed' => true,
            ],
            'mod_xml' => [
                'extension' => 'libxml',
                'key' => 'mod_xml',
                'is_installed' => true,
            ],
            'zip' => [
                'class' => 'ZipArchive',
                'key' => 'zip',
                'is_installed' => true,
            ],
            'filter' => [
                'function' => 'filter_list',
                'key' => 'filter',
                'is_installed' => true,
            ],
            'gd' => [
                'extension' => 'gd',
                'key' => 'gd',
                'is_installed' => true,
                'fallback_for' => 'imagick',
            ],
            'iconv' => [
                'function' => 'iconv',
                'key' => 'iconv',
                'is_installed' => true,
            ],
            'mcrypt' => [
                'extension' => 'mcrypt',
                'key' => 'mcrypt',
                'is_installed' => true,
                'fallback_for' => 'libsodium',
            ],
            'simplexml' => [
                'extension' => 'simplexml',
                'key' => 'simplexml',
                'is_installed' => true,
                'fallback_for' => 'mod_xml',
            ],
            'xmlreader' => [
                'extension' => 'xmlreader',
                'key' => 'xmlreader',
                'is_installed' => true,
                'fallback_for' => 'mod_xml',
            ],
            'zlib' => [
                'extension' => 'zlib',
                'key' => 'zlib',
                'is_installed' => true,
                'fallback_for' => 'zip',
            ],
        ];

        foreach ($modules as $library => $module) {
            $extension = (isset($module['extension']) ? $module['extension'] : null);
            $function = (isset($module['function']) ? $module['function'] : null);
            $constant = (isset($module['constant']) ? $module['constant'] : null);
            $class_name = (isset($module['class']) ? $module['class'] : null);

            // If this module is a fallback for another function, check if that other function passed.
            if (isset($module['fallback_for'])) {
                continue;
            }

            if (!$this->testPhpExtensionCompatibility($extension, $function, $constant, $class_name) && (!isset($module['php_bundled_version']) || version_compare(PHP_VERSION, $module['php_bundled_version'], '<'))) {
                $modules[$library]['is_installed'] = false;
            }
        }

        return array_values($modules);
    }

    protected function testPhpExtensionCompatibility($extension = null, $function = null, $constant = null, $class = null)
    {
        // If no extension or function is passed, claim to fail testing, as we have nothing to test against.
        if (!$extension && !$function && !$constant && !$class) {
            return false;
        }

        if ($extension && !extension_loaded($extension)) {
            return false;
        }
        if ($function && !function_exists($function)) {
            return false;
        }
        if ($constant && !defined($constant)) {
            return false;
        }
        if ($class && !class_exists($class)) {
            return false;
        }

        return true;
    }

    /**
     * @return array
     */
    public function getPhpVersion()
    {
        if (!function_exists('wp_check_php_version')) {
            include_once ABSPATH . '/wp-admin/includes/misc.php';
        }

        $response = $this->checkPhpVersionBypassingHostMirror();

        if (!is_array($response)) {
            return [
                'current_version' => PHP_VERSION,
                'recommended_version' => '7.2.0',
                'is_secure' => '7.2.0',
                'is_supported' => '7.2.0',
            ];
        }

        return [
            'current_version' => PHP_VERSION,
            'recommended_version' => $response['recommended_version'],
            'is_secure' => $response['is_secure'],
            'is_supported' => $response['is_supported'],
        ];
    }

    /**
     * SiteGround mirrors the wordpress.org APIs through a pre_http_request hook and can serve a stale
     * serve-happy response, which freezes is_supported/recommended_version on an outdated value. When that
     * hook is present, bypass it and clear the cached check so wp_check_php_version() hits wordpress.org
     * directly, then restore the hook to keep the host optimisation intact for the rest of the request.
     *
     * @return mixed
     */
    protected function checkPhpVersionBypassingHostMirror()
    {
        $priority = has_filter('pre_http_request', 'siteground_enable_wpupdates_api');

        if ($priority === false) {
            return wp_check_php_version();
        }

        remove_filter('pre_http_request', 'siteground_enable_wpupdates_api', $priority);
        delete_site_transient('php_check_' . md5(PHP_VERSION));

        $response = wp_check_php_version();

        add_filter('pre_http_request', 'siteground_enable_wpupdates_api', $priority, 3);

        return $response;
    }

    public function isUpToDate()
    {
        wp_version_check();

        $coreUpdate = false;

        $fromApi = get_site_option('_site_transient_update_core');
        if (isset($fromApi->updates) && is_array($fromApi->updates)) {
            $coreUpdate = $fromApi->updates;
        }

        $isUpToDate = $coreUpdate && (!isset($coreUpdate[0]->response) || 'latest' == $coreUpdate[0]->response);
        $latest = $coreUpdate && isset($coreUpdate[0]) ? $coreUpdate[0] : null;
        $wp_version = $this->getWordPressVersion();

        if (!$isUpToDate) {
            $isUpToDate = is_object($latest) && $latest->current == $wp_version;
        }

        if (!$isUpToDate) {
            require_once ABSPATH . 'wp-admin/includes/update.php';
            $findCoreUpdate = find_core_update($wp_version, get_locale());
            $isUpToDate = is_object($findCoreUpdate) && $findCoreUpdate->current == $wp_version;
        }

        if (!$isUpToDate) {
            $cores = wp_umbrella_get_service('CoreProvider')->getCoreVersions();
            if (!empty($cores) && isset($cores[0])) {
                $core = $cores[0];
                if (!empty($core)) {
                    $isUpToDate = $core->version === $wp_version;
                }

                if (!$isUpToDate) {
                    $latest = $core;
                }
            }
        }

        return [
            'is_up_to_date' => $isUpToDate,
            'latest' => $latest
        ];
    }

    public function getConstants()
    {
        return [
            'defined_wp_debug' => defined('WP_DEBUG') ? WP_DEBUG : false,
            'defined_wp_debug_log' => defined('WP_DEBUG_LOG') ? WP_DEBUG_LOG : false,
            'defined_wp_debug_display' => defined('WP_DEBUG_DISPLAY') ? WP_DEBUG_DISPLAY : false,
        ];
    }

    /**
     * Read as text rather than included: an include goes through OPcache,
     * which can serve the previous version.php for a while after a core update.
     */
    public function getWordPressVersion()
    {
        $contents = $this->readVersionFile();

        if ($contents !== null && preg_match('/\$wp_version\s*=\s*[\'"]([^\'"]+)[\'"]/', $contents, $match)) {
            return $match[1];
        }

        global $wp_version;

        return $wp_version;
    }

    /**
     * The database version the files on disk expect, read the same way as
     * getWordPressVersion(). Null when the file cannot be read.
     *
     * @return int|null
     */
    public function getDatabaseVersionOnDisk()
    {
        $contents = $this->readVersionFile();

        if ($contents !== null && preg_match('/\$wp_db_version\s*=\s*(\d+)/', $contents, $match)) {
            return (int) $match[1];
        }

        return null;
    }

    /**
     * @return string|null
     */
    protected function readVersionFile()
    {
        $contents = @file_get_contents(ABSPATH . WPINC . '/version.php');

        return is_string($contents) ? $contents : null;
    }

    public function get()
    {
        // Necessary for call rest_url(); with universal request
        wp_umbrella_get_service('WordPressContext')->requireWpRewrite();
        $restUrl = rest_url();

        $data = [];
        $data['hosting'] = wp_umbrella_get_service('HostResolver')->getCurrentHost();
        $data['is_indexable'] = $this->isIndexable();
        $data['curl_is_defined'] = function_exists('curl_init');
        $data['zip_is_defined'] = class_exists('ZipArchive');
        $data['php_version'] = $this->getPhpVersion();
        $data['defined_data'] = $this->getConstants();
        $data['wordpress_up_to_date'] = $this->isUpToDate();
        // $data['php_extensions'] = $this->getPhpExtensions();
        $data['is_ssl'] = wp_is_using_https();
        if (!$data['is_ssl'] && function_exists('is_ssl')) {
            $data['is_ssl'] = is_ssl();
        }

        $data['is_multisite'] = is_multisite();
        $data['urls'] = [
            'base_url' => site_url(),
            'rest_url' => $restUrl,
            'backdoor_url' => plugins_url(),
            'admin_url' => get_admin_url(),
            'wp_umbrella_url' => WP_UMBRELLA_DIRURL
        ];
        $data['base_directory'] = wp_umbrella_get_service('BackupFinderConfiguration')->getDefaultSource();
        $data['wp_content_directory'] = WP_CONTENT_DIR;
        $data['wp_plugin_directory'] = WP_PLUGIN_DIR;

        $data['wordpress_version'] = $this->getWordPressVersion();
        $data['hardening'] = wp_umbrella_get_service('HardeningSettings')->getStates();
        $data['web_server'] = wp_umbrella_get_service('WebServer')->getType();
        $data['php_issues_monitoring_enabled'] = (bool) get_option('wp_health_allow_tracking');

        // $data['disk_free_space'] = null;
        // try {
        //     if (function_exists('disk_free_space')) {
        //         $data['disk_free_space'] = @disk_free_space(ABSPATH);
        //     }
        // } catch (\Exception $e) {
        //     // No black magic
        // }

        try {
            $data['memory_limit'] = @ini_get('memory_limit');
        } catch (\Exception $e) {
            $data['memory_limit'] = null;
        }

        $update = new WordPressUpdate();
        $update->is_up_to_date = $data['wordpress_up_to_date']['is_up_to_date'];
        $update->wordpress_version = $data['wordpress_version'];
        $update->hosting = $data['hosting'];
        $update->is_ssl = $data['is_ssl'];
        $update->is_multisite = $data['is_multisite'];
        $update->memory_limit = $data['memory_limit'];
        $update->urls = $data['urls'];
        $update->php_version = $data['php_version'];
        $update->is_indexable = $data['is_indexable'];
        $update->curl_is_defined = $data['curl_is_defined'];
        $update->zip_is_defined = $data['zip_is_defined'];
        $update->defined_data = $data['defined_data'];
        $update->hardening = $data['hardening'];
        $update->web_server = $data['web_server'];
        $update->php_issues_monitoring_enabled = $data['php_issues_monitoring_enabled'];
        $update->base_directory = $data['base_directory'];
        $update->wp_content_directory = $data['wp_content_directory'];
        $update->wp_plugin_directory = $data['wp_plugin_directory'];
        $update->latest = $this->hydrateLatestCore($data['wordpress_up_to_date']['latest']);
        $update->available_versions = $this->getAvailableCoreVersions();
        $update->core_updates_managed_by = $this->getCoreUpdatesManagedBy();
        $update->patchstack_connected = $this->isPatchstackConnected();

        return $update;
    }

    /**
     * Whether the Patchstack plugin can still use its API key, with the same
     * test as its own settings page. The key is lost when the Patchstack API
     * refuses it (the options are wiped) and when the salts change (the
     * encrypted secret no longer decrypts), while the plugin stays active, so
     * the plugin list alone cannot tell a disconnected firewall.
     *
     * @return bool|null null when the Patchstack plugin is not loaded
     */
    protected function isPatchstackConnected()
    {
        if (!class_exists('Patchstack') || !method_exists('Patchstack', 'get_instance')) {
            return null;
        }

        try {
            $patchstack = \Patchstack::get_instance();
            if (!isset($patchstack->api) || !method_exists($patchstack->api, 'get_secret_key')) {
                return null;
            }

            return get_option('patchstack_clientid', '') != '' && !empty($patchstack->api->get_secret_key());
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * @return array
     */
    protected function getAvailableCoreVersions()
    {
        try {
            $versions = [];

            foreach ((new UpdateOffers())->available() as $version => $offer) {
                $versions[] = [
                    'version' => (string) $version,
                    'php_version' => isset($offer->php_version) ? $offer->php_version : '',
                    'mysql_version' => isset($offer->mysql_version) ? $offer->mysql_version : '',
                ];
            }

            usort($versions, function ($a, $b) {
                return version_compare($a['version'], $b['version']);
            });

            return $versions;
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * @return array|null
     */
    protected function getCoreUpdatesManagedBy()
    {
        try {
            return wp_umbrella_get_service('CoreHostManagedUpdates')->detect();
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * @param mixed $latest
     * @return array|false
     */
    protected function hydrateLatestCore($latest)
    {
        if (!$latest || !\is_object($latest)) {
            return false;
        }

        try {
            return [
                'download' => \property_exists($latest, 'download') ? $latest->download : '',
                'locale' => \property_exists($latest, 'locale') ? $latest->locale : '',
                'full' => \property_exists($latest, 'packages') ? $latest->packages->full : '',
                'no_content' => \property_exists($latest, 'packages') ? $latest->packages->no_content : '',
                'new_bundled' => \property_exists($latest, 'new_bundled') ? $latest->new_bundled : '',
                'partial' => \property_exists($latest, 'packages') ? $latest->packages->partial : '',
                'rollback' => \property_exists($latest, 'packages') ? $latest->packages->rollback : '',
                'current' => \property_exists($latest, 'current') ? $latest->current : '',
                'version' => \property_exists($latest, 'version') ? $latest->version : '',
                'php_version' => \property_exists($latest, 'php_version') ? $latest->php_version : '',
                'mysql_version' => \property_exists($latest, 'mysql_version') ? $latest->mysql_version : '',
                'partial_version' => \property_exists($latest, 'partial_version') ? $latest->partial_version : '',
            ];
        } catch (\Exception $e) {
            return [
                'download' => '',
                'locale' => '',
                'full' => '',
                'no_content' => '',
                'new_bundled' => '',
                'partial' => '',
                'rollback' => '',
                'current' => '',
                'version' => '',
                'php_version' => '',
                'mysql_version' => '',
                'new_bundled' => '',
                'partial_version' => '',
            ];
        }
    }

    /**
     * WordPress is indexable by robot (eg. Google) ?
     *
     * @return array
     */
    public function isIndexable()
    {
        if (1 === (int) get_option('blog_public')) {
            return true;
        }

        return false;
    }

    public function getStateWordPress()
    {
        return [
            'wordpress_version' => $this->getWordPressVersion(),
            'php_version' => PHP_VERSION
        ];
    }
}
