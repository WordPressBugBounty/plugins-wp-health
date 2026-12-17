<?php
namespace WPUmbrella\Services\RestoreV5;

if (!defined('ABSPATH')) {
    exit;
}

class RunnerKeyFile
{
    const DIRECTORY = 'wp-umbrella-runner';

    const FILE = 'key.json';

    const ENABLE_FILTER = 'wp_umbrella_enable_router';

    /**
     * Replay window of the runner, UmbrellaRestoreV5NonceStore::WINDOW_SECONDS: a younger nonce must outlive remove().
     */
    const NONCE_WINDOW_SECONDS = 300;

    /**
     * UmbrellaRestoreV5Runtime::NAME_PATTERN.
     */
    const RUNTIME_PATTERN = '/^umb_runtime-[0-9a-f]{32}$/D';

    const HTACCESS = "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n";

    const WEB_CONFIG = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<configuration><system.web><authorization><deny users=\"*\" /></authorization></system.web></configuration>\n";

    /**
     * @param string $pluginDir
     *
     * @return string
     */
    public static function pathFor($pluginDir)
    {
        return dirname($pluginDir) . '/' . self::DIRECTORY . '/' . self::FILE;
    }

    /**
     * The wp_umbrella_enable_router filter, true by default.
     *
     * @return bool
     */
    public static function enabled()
    {
        return (bool) apply_filters(self::ENABLE_FILTER, true);
    }

    /**
     * @return string
     */
    public function path()
    {
        return self::pathFor(WP_PLUGIN_DIR);
    }

    /**
     * @param array $options
     * @param string|null $home
     * @param int|null $now
     *
     * @return bool
     */
    public function sync($options, $home = null, $now = null)
    {
        if (is_multisite() && !is_main_site()) {
            return false;
        }

        if (!self::enabled()) {
            if (is_file($this->path())) {
                $this->remove();
            }

            return false;
        }

        if (empty($options['public_key'])) {
            if (is_file($this->path())) {
                $this->remove();
                $this->revokeRuntimeKeys();
            }

            return false;
        }

        $contentService = new RunnerKeyContent();

        $wanted = $contentService->build(
            $options,
            $home === null ? home_url() : $home,
            $now === null ? time() : $now
        );

        if ($wanted === null) {
            if (is_file($this->path())) {
                $this->remove();
            }

            return false;
        }

        $stored = is_file($this->path()) ? $contentService->decode(@file_get_contents($this->path())) : null;

        if ($stored !== null && $contentService->sameIdentity($stored, $wanted)) {
            return true;
        }

        $json = $contentService->encode($wanted);
        $written = $json !== null && $this->write($json);
        $this->revokeRuntimeKeys();

        return $written;
    }

    /**
     * After a rotation or an unpairing, deletes the runtime copy of the key file (key.json) in every runtime of this
     * site that holds no started run, so that the old key stops answering at the root runner (V-3). A started run
     * (run.runId set) keeps its frozen key until it ends (gel A §11.6). Same lookup as UmbrellaRestoreV5Runtime::
     * discover: the parent of the site root and the site root, the site marker, a real directory owned by this
     * process, never a link.
     *
     * @return void
     */
    public function revokeRuntimeKeys()
    {
        $siteRoot = realpath(ABSPATH);

        if ($siteRoot === false) {
            return;
        }

        $marker = 'site-' . hash('sha256', $siteRoot);

        foreach (array_unique([dirname($siteRoot), $siteRoot]) as $parent) {
            $names = @scandir($parent);

            if ($names === false) {
                continue;
            }

            foreach ($names as $name) {
                $runtime = $parent . '/' . $name;

                if (preg_match(self::RUNTIME_PATTERN, $name) !== 1 || !$this->isOwnedDirectory($runtime)
                    || !is_file($runtime . '/' . $marker) || $this->runStarted($runtime)
                ) {
                    continue;
                }

                @unlink($runtime . '/' . self::FILE);
            }
        }
    }

    /**
     * @param string $runtime
     *
     * @return bool
     */
    protected function runStarted($runtime)
    {
        $state = json_decode((string) @file_get_contents($runtime . '/state.json'), true);

        return isset($state['run']['runId']);
    }

    /**
     * UmbrellaRestoreV5Tree::isOwnedDirectory: a real directory, not a link, owned by the effective uid (without
     * posix, the owner of a file this process creates). Unlike the runner, an unknown uid touches nothing.
     *
     * @param string $path
     *
     * @return bool
     */
    protected function isOwnedDirectory($path)
    {
        clearstatcache(true, $path);
        $stat = @lstat($path);

        if ($stat === false || ($stat['mode'] & 0170000) !== 0040000) {
            return false;
        }

        if (function_exists('posix_geteuid')) {
            return $stat['uid'] === posix_geteuid();
        }

        $probe = @tempnam(sys_get_temp_dir(), 'umb');
        $owner = $probe === false ? false : @fileowner($probe);

        if ($probe !== false) {
            @unlink($probe);
        }

        return $owner !== false && $stat['uid'] === $owner;
    }

    /**
     * @return bool Whether the key file is in place
     */
    public function syncFromOptions()
    {
        return $this->sync(wp_umbrella_get_service('Option')->getOptions(['secure' => false]));
    }

    /**
     * @param string $json
     *
     * @return bool
     */
    public function write($json)
    {
        if (!is_string($json) || $json === '') {
            return false;
        }

        $path = $this->path();
        $directory = dirname($path);

        if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
            return false;
        }

        $this->restrictDirectory($directory);
        $this->protectDirectory($directory);

        $temporary = $directory . '/.key-' . getmypid() . '-' . mt_rand() . '.tmp';

        if (!$this->writeTemporary($temporary, $json)) {
            @unlink($temporary);

            return false;
        }

        @chmod($temporary, 0644);

        if (!$this->replace($temporary, $path)) {
            @unlink($temporary);

            return false;
        }

        return true;
    }

    /**
     * Runs on deactivation, on uninstall and on every sync that drops the key. A nonce inside the replay window is
     * kept, so that a captured call cannot pass again once the same key is written back, and so is a held
     * update.lock.
     *
     * @return void
     */
    public function remove()
    {
        $directory = dirname($this->path());

        $this->deleteIfWritten($this->path(), null);
        $this->deleteIfWritten($directory . '/index.php', '');
        $this->deleteIfWritten($directory . '/.htaccess', self::HTACCESS);
        $this->deleteIfWritten($directory . '/web.config', self::WEB_CONFIG);
        $this->deleteUnlessLocked($directory . '/update.lock');
        $this->deleteIfWritten($directory . '/' . RootRouter::LOCK_FILE, '');

        $nonces = $directory . '/nonces';

        if (is_dir($nonces) && !is_link($nonces)) {
            $before = time() - self::NONCE_WINDOW_SECONDS;

            foreach ((array) glob($nonces . '/nonce-*') as $nonce) {
                $time = @filemtime($nonce);

                if (preg_match('/\/nonce-[0-9a-f]{64}$/D', $nonce) && $time !== false && $time < $before) {
                    $this->deleteIfWritten($nonce, '');
                }
            }

            @rmdir($nonces);
        }

        @rmdir($directory);
    }

    /**
     * @param string $directory
     *
     * @return void
     */
    protected function restrictDirectory($directory)
    {
        @chmod($directory, 0700);
    }

    /**
     * @param string $temporary
     * @param string $json
     *
     * @return bool
     */
    protected function writeTemporary($temporary, $json)
    {
        return @file_put_contents($temporary, $json) === strlen($json);
    }

    /**
     * @param string $temporary
     * @param string $path
     *
     * @return bool
     */
    protected function replace($temporary, $path)
    {
        return @rename($temporary, $path);
    }

    /**
     * @param string $directory
     *
     * @return void
     */
    protected function protectDirectory($directory)
    {
        $files = [
            'index.php' => '',
            '.htaccess' => self::HTACCESS,
            'web.config' => self::WEB_CONFIG,
        ];

        foreach ($files as $name => $contents) {
            if (!file_exists($directory . '/' . $name)) {
                @file_put_contents($directory . '/' . $name, $contents);
            }
        }
    }

    /**
     * Unlinks the empty lock file of the update actions only while holding it, never under a running request.
     *
     * @param string $path
     *
     * @return void
     */
    protected function deleteUnlessLocked($path)
    {
        if (!is_file($path) || @file_get_contents($path) !== '') {
            return;
        }

        $lock = @fopen($path, 'r');

        if ($lock === false) {
            return;
        }

        if (@flock($lock, LOCK_EX | LOCK_NB)) {
            @unlink($path);
            flock($lock, LOCK_UN);
        }

        fclose($lock);
    }

    /**
     * @param string $path
     * @param string|null $contents
     *
     * @return void
     */
    protected function deleteIfWritten($path, $contents)
    {
        if (!is_file($path)) {
            return;
        }

        if ($contents !== null && @file_get_contents($path) !== $contents) {
            return;
        }

        @unlink($path);
    }
}
