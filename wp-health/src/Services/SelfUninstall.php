<?php
namespace WPUmbrella\Services;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Removes the plugin from the site it runs on, once its project was deleted
 * from WP Umbrella. The removal runs at the very end of the request, after the
 * answer is sent: the plugin deletes the files it is made of.
 */
class SelfUninstall
{
    const NAME_SERVICE = 'SelfUninstall';

    const OK = 'ok';

    protected $scheduled = false;

    /**
     * @param mixed $projectId the project the caller means to remove
     *
     * @return array{code: string, status: int}
     */
    public function check($projectId)
    {
        if (apply_filters('wp_umbrella_allow_remote_uninstall', true) !== true) {
            return ['code' => 'remote_uninstall_disabled', 'status' => 403];
        }

        $storedProjectId = (string) wp_umbrella_get_option('project_id', false);
        if (!is_scalar($projectId) || (string) $projectId === '' || $storedProjectId === '' || (string) $projectId !== $storedProjectId) {
            return ['code' => 'project_mismatch', 'status' => 409];
        }

        if (is_multisite()) {
            return ['code' => 'multisite_not_supported', 'status' => 409];
        }

        $this->loadAdminIncludes();

        if (!$this->canDeleteFiles()) {
            return ['code' => 'filesystem_not_writable', 'status' => 409];
        }

        return ['code' => self::OK, 'status' => 202];
    }

    public function schedule()
    {
        if ($this->scheduled) {
            return;
        }

        $this->scheduled = true;
        ignore_user_abort(true);
        add_action('shutdown', [$this, 'run'], PHP_INT_MAX);
    }

    public function run()
    {
        ignore_user_abort(true);

        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        } elseif (function_exists('litespeed_finish_request')) {
            litespeed_finish_request();
        }

        try {
            $this->loadAdminIncludes();

            if (!$this->canDeleteFiles()) {
                error_log('WP Umbrella self-uninstall: plugin files cannot be deleted, the plugin is left in place.');
                return;
            }

            $plugin = WP_UMBRELLA_BNAME;

            if (is_plugin_active($plugin)) {
                deactivate_plugins($plugin);
            }

            $result = delete_plugins([$plugin]);

            if ($result !== true) {
                error_log(sprintf(
                    'WP Umbrella self-uninstall: the plugin could not be deleted (%s).',
                    is_wp_error($result) ? $result->get_error_code() : 'no_filesystem'
                ));
            }
        } catch (\Throwable $e) {
            error_log('WP Umbrella self-uninstall: ' . $e->getMessage());
        }
    }

    /**
     * delete_plugins() asks WordPress for a filesystem with no context, which
     * resolves to the content directory, then removes files under the plugins
     * directory: both must be writable without credentials.
     */
    protected function canDeleteFiles()
    {
        $filesystemMethod = wp_umbrella_get_service('FilesystemMethod');
        $filesystemMethod->preferDirect();
        $filesystemMethod->requestDirect();

        return get_filesystem_method() === 'direct' && get_filesystem_method([], WP_PLUGIN_DIR) === 'direct';
    }

    protected function loadAdminIncludes()
    {
        include_once ABSPATH . 'wp-admin/includes/plugin.php';
        include_once ABSPATH . 'wp-admin/includes/file.php';
    }
}
