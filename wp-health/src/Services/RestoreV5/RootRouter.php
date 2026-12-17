<?php
namespace WPUmbrella\Services\RestoreV5;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Keeps one copy of umbrella-router.php at the site root under wp-umbrella-router-<32 hex>.php while the key file
 * exists and the router is turned on for the site (off by default, turned on by support through the restore-router
 * route). The copy is the packaged file byte for byte, written to a temporary file then renamed.
 */
class RootRouter
{
    const PREFIX = 'wp-umbrella-router-';

    const PATTERN = '/^wp-umbrella-router-[0-9a-f]{32}\.php$/D';

    const TEMPORARY_PATTERN = '/^\.wp-umbrella-router-[0-9a-f]{16}\.tmp$/D';

    const TEMPLATE = 'umbrella-router.php';

    const LOCK_FILE = 'router.lock';

    const ENABLED_OPTION = 'wp_umbrella_restore_router_enabled';

    /**
     * @var string
     */
    protected $rootDir;

    /**
     * @var string
     */
    protected $template;

    /**
     * @var string
     */
    protected $lockPath;

    /**
     * @param string|null $rootDir
     * @param string|null $template
     * @param string|null $lockPath
     */
    public function __construct($rootDir = null, $template = null, $lockPath = null)
    {
        $this->rootDir = rtrim($rootDir === null ? ABSPATH : $rootDir, '/\\');
        $this->template = $template === null ? WP_UMBRELLA_DIR . '/' . self::TEMPLATE : $template;
        $this->lockPath = $lockPath === null
            ? dirname(RunnerKeyFile::pathFor(WP_PLUGIN_DIR)) . '/' . self::LOCK_FILE
            : $lockPath;
    }

    /**
     * @param bool $keyed Whether the key file was written or kept
     *
     * @return string|null The router name, null when there is none
     */
    public function sync($keyed)
    {
        if (is_multisite() && !is_main_site()) {
            return null;
        }

        if (!$keyed || !RunnerKeyFile::enabled() || self::disabled()) {
            $this->remove();

            return null;
        }

        return $this->ensure();
    }

    /**
     * Off until support turns it on for this site; key.json and the gateway stay either way.
     *
     * @return bool
     */
    public static function disabled()
    {
        return !get_option(self::ENABLED_OPTION, false);
    }

    /**
     * @param bool $disabled
     *
     * @return void
     */
    public function setDisabled($disabled)
    {
        if ($disabled) {
            delete_option(self::ENABLED_OPTION);

            return;
        }

        update_option(self::ENABLED_OPTION, 1, false);
    }

    /**
     * Renames the current router to a new random name under router.lock, or installs one when there is none.
     *
     * @return string|null The new name, null when the router could not be renamed or installed
     */
    public function rotate()
    {
        $lock = is_link($this->lockPath) ? false : @fopen($this->lockPath, 'c');

        if ($lock === false) {
            return null;
        }

        @chmod($this->lockPath, 0600);

        if (!flock($lock, LOCK_EX)) {
            fclose($lock);

            return null;
        }

        try {
            $names = $this->installedNames();

            if ($names === []) {
                return $this->ensureLocked();
            }

            foreach (array_slice($names, 1) as $duplicate) {
                @unlink($this->rootDir . '/' . $duplicate);
            }

            $source = $this->rootDir . '/' . $names[0];
            $name = self::PREFIX . bin2hex(random_bytes(16)) . '.php';
            $target = $this->rootDir . '/' . $name;

            clearstatcache();

            if (is_link($source) || !is_file($source) || file_exists($target) || !@rename($source, $target)) {
                return null;
            }

            return $name;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /**
     * Keeps the first router by name, removes the others, and copies the template again when the kept one differs.
     * Holds router.lock, the lock router.rotate takes, for the whole check.
     *
     * @return string|null
     */
    public function ensure()
    {
        if (!is_file($this->template) || is_link($this->template)) {
            return null;
        }

        $lock = is_link($this->lockPath) ? false : @fopen($this->lockPath, 'c');

        if ($lock === false) {
            return null;
        }

        @chmod($this->lockPath, 0600);

        if (!flock($lock, LOCK_EX)) {
            fclose($lock);

            return null;
        }

        try {
            return $this->ensureLocked();
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /**
     * @return string|null
     */
    protected function ensureLocked()
    {
        $names = $this->installedNames();
        $name = array_shift($names);

        foreach ($names as $duplicate) {
            @unlink($this->rootDir . '/' . $duplicate);
        }

        if ($name !== null) {
            $path = $this->rootDir . '/' . $name;

            if (!is_link($path) && is_file($path) && $this->sameFile($path)) {
                return $name;
            }

            @unlink($path);
        }

        return $this->install($name === null ? self::PREFIX . bin2hex(random_bytes(16)) . '.php' : $name);
    }

    /**
     * What is on disk, without writing anything.
     *
     * @return array|null Null on a network subsite, which never holds the router
     */
    public function report()
    {
        if (is_multisite() && !is_main_site()) {
            return null;
        }

        $names = $this->installedNames();
        $name = $names === [] ? null : $names[0];
        $path = $name === null ? null : $this->rootDir . '/' . $name;

        return [
            'enabled' => RunnerKeyFile::enabled(),
            'disabled_by_support' => self::disabled(),
            'key_file' => is_file(RunnerKeyFile::pathFor(WP_PLUGIN_DIR)),
            'name' => $name,
            'path' => $path,
            'url' => $name === null ? null : site_url('/' . $name),
            'copies' => count($names),
            'matches_package' => $path === null ? null : (!is_link($path) && $this->sameFile($path)),
            'root_writable' => is_writable($this->rootDir),
        ];
    }

    /**
     * @return string|null
     */
    public function current()
    {
        $names = $this->installedNames();

        return $names === [] ? null : $names[0];
    }

    /**
     * @return string[] Sorted names of the files that match the router pattern exactly
     */
    public function installedNames()
    {
        $names = [];

        foreach ($this->entries() as $entry) {
            if (preg_match(self::PATTERN, $entry) === 1) {
                $names[] = $entry;
            }
        }

        sort($names);

        return $names;
    }

    /**
     * @return void
     */
    public function remove()
    {
        foreach ($this->entries() as $entry) {
            $path = $this->rootDir . '/' . $entry;

            if ((preg_match(self::PATTERN, $entry) === 1 || preg_match(self::TEMPORARY_PATTERN, $entry) === 1)
                && (is_link($path) || is_file($path))
            ) {
                @unlink($path);
            }
        }
    }

    /**
     * @param string $name
     *
     * @return string|null
     */
    protected function install($name)
    {
        $temporary = $this->rootDir . '/.' . self::PREFIX . bin2hex(random_bytes(8)) . '.tmp';

        if (!@copy($this->template, $temporary) || !$this->sameFile($temporary)) {
            @unlink($temporary);

            return null;
        }

        @chmod($temporary, 0644);

        if (!@rename($temporary, $this->rootDir . '/' . $name)) {
            @unlink($temporary);

            return null;
        }

        return $name;
    }

    /**
     * @param string $path
     *
     * @return bool
     */
    protected function sameFile($path)
    {
        $expected = @hash_file('sha256', $this->template);
        $actual = @hash_file('sha256', $path);

        return is_string($expected) && is_string($actual) && hash_equals($expected, $actual);
    }

    /**
     * @return string[]
     */
    protected function entries()
    {
        $entries = @scandir($this->rootDir);

        return is_array($entries) ? $entries : [];
    }
}
