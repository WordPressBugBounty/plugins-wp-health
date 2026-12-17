<?php
namespace WPUmbrella\Actions;

use WPUmbrella\Actions\ActivityLog\Framework\SchemaInstaller as ActivityLogSchemaInstaller;
use WPUmbrella\Core\Hooks\ExecuteHooks;

class Migration implements ExecuteHooks
{
    const PAIRING_RETRY_LOCK_OPTION = 'wp_umbrella_pairing_retry_lock';

    const PAIRING_RETRY_LOCK_TTL = 900;

    const PAIRING_RETRY_LOCK_MAX_TTL = 21600;

    const PAIRING_FAILURES_OPTION = 'wp_umbrella_pairing_failures';

    const RESTORE_FILES_STATE_OPTION = 'wp_umbrella_restore_files_state';

    public function hooks()
    {
        add_action('admin_init', [$this, 'upgrader']);
        add_action('admin_init', [$this, 'ensurePaired']);
        add_action('update_option_home', [$this, 'syncRestoreFiles']);
    }

    /**
     * Writes or removes key.json and the root router from the options. Runs on a plugin update, and on the first
     * admin page after the home URL or the router filter changed, whatever changed them; never on every admin page.
     */
    public function syncRestoreFiles()
    {
        try {
            $keyed = wp_umbrella_get_service('RunnerKeyFile')->syncFromOptions();
            wp_umbrella_get_service('RootRouter')->sync($keyed);
            update_option(self::RESTORE_FILES_STATE_OPTION, $this->restoreFilesState(), true);
        } catch (\Throwable $e) {
        }
    }

    /**
     * @return string
     */
    protected function restoreFilesState()
    {
        return home_url() . '|' . (\WPUmbrella\Services\RestoreV5\RunnerKeyFile::enabled() ? '1' : '0');
    }

    /**
     * @return bool
     */
    protected function restoreFilesStateChanged()
    {
        try {
            return get_option(self::RESTORE_FILES_STATE_OPTION) !== $this->restoreFilesState();
        } catch (\Throwable $e) {
            return false;
        }
    }

    public function ensurePaired()
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        $pairingService = wp_umbrella_get_service('PairingService');

        if (!$pairingService->shouldStartPairing()) {
            return;
        }

        if (get_transient(self::PAIRING_RETRY_LOCK_OPTION)) {
            return;
        }

        $failures = (int) get_option(self::PAIRING_FAILURES_OPTION, 0);
        $lockTtl = min(self::PAIRING_RETRY_LOCK_TTL * (2 ** min($failures, 10)), self::PAIRING_RETRY_LOCK_MAX_TTL);
        set_transient(self::PAIRING_RETRY_LOCK_OPTION, 1, $lockTtl);

        if ($pairingService->runPairing()) {
            delete_option(self::PAIRING_FAILURES_OPTION);
            return;
        }

        update_option(self::PAIRING_FAILURES_OPTION, $failures + 1, false);
    }

    protected function updateMuPlugin()
    {
        if (!is_writable(dirname(WPMU_PLUGIN_DIR))) {
            return false;
        }

        if (!file_exists(WPMU_PLUGIN_DIR)) {
            wp_mkdir_p(WPMU_PLUGIN_DIR);
        }

        try {
            if (!@copy(
                WP_UMBRELLA_DIR . '/src/Core/MuPlugins/InitUmbrella.php',
                WPMU_PLUGIN_DIR . '/InitUmbrella.php'
            )) {
                return false;
            }
        } catch (\Exception $e) {
            return false;
        }

        return true;
    }

    protected function refreshMuPlugin()
    {
        try {
            $installed = WPMU_PLUGIN_DIR . '/InitUmbrella.php';
            $packaged = WP_UMBRELLA_DIR . '/src/Core/MuPlugins/InitUmbrella.php';

            if (!is_file($installed) || !is_file($packaged)) {
                return;
            }

            if (hash_file('sha256', $installed) !== hash_file('sha256', $packaged)) {
                $this->updateMuPlugin();
            }
        } catch (\Throwable $e) {
        }
    }

    public function upgrader()
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        $currentVersion = get_option('wphealth_version');
        $updated = version_compare($currentVersion, WP_UMBRELLA_VERSION, '<');

        if ($updated || $this->restoreFilesStateChanged()) {
            $this->syncRestoreFiles();
        }

        if ($updated) {
            $this->refreshMuPlugin();
            update_option('wphealth_version', WP_UMBRELLA_VERSION, false);
        }

        // Migrate project with secret token
        if ($currentVersion && version_compare($currentVersion, '2.7.0', '<')) {
            $apiKey = wp_umbrella_get_api_key();

            $secretToken = wp_umbrella_generate_random_string(128);
            $options = wp_umbrella_get_service('Option')->getOptions([
                'secure' => false
            ]);

            $previousSecretToken = isset($options['secret_token']) ? $options['secret_token'] : '';

            $options['secret_token'] = $secretToken;

            wp_umbrella_get_service('Option')->setOptions($options);

            $responseValidateSecret = wp_umbrella_get_service('Projects')->validateSecretToken([
                'base_url' => site_url(),
                'rest_url' => rest_url(),
                'secret_token' => $secretToken
            ], $apiKey);

            if (!is_array($responseValidateSecret) || !isset($responseValidateSecret['success'])) {
                $options['secret_token'] = $previousSecretToken;
                wp_umbrella_get_service('Option')->setOptions($options);
                return;
            }

            if (!$responseValidateSecret['success']) {
                return;
            }

            $options = wp_umbrella_get_service('Option')->getOptions([
                'secure' => false
            ]);

            $options['secret_token'] = $secretToken;

            wp_umbrella_get_service('Option')->setOptions($options);
        }

        // Migrate project with hash tokens
        if ($currentVersion && version_compare($currentVersion, '2.11.0', '<')) {
            $secretToken = wp_umbrella_get_secret_token();

            $options = wp_umbrella_get_service('Option')->getOptions([
                'secure' => false
            ]);

            $options['secret_token'] = wp_umbrella_get_service('WordPressContext')->getHash($options['secret_token']);

            wp_umbrella_get_service('Option')->setOptions($options);
        }

        if ($currentVersion && version_compare($currentVersion, '2.15.4', '<')) {
            add_rewrite_endpoint('umbrella-backup', EP_ROOT);
            add_rewrite_endpoint('umbrella-restore', EP_ROOT);

            flush_rewrite_rules();
        }

        if ($currentVersion && version_compare($currentVersion, '2.21.0', '<')) {
            $this->updateMuPlugin();
        }

        if ($currentVersion && version_compare($currentVersion, '2.22.0', '<')) {
            wp_clear_scheduled_hook('wp_umbrella_task_backup_run_queue');
            wp_clear_scheduled_hook('wp_umbrella_clean_table_run_queue');
            wp_clear_scheduled_hook('wp_umbrella_error_check_run_queue');
            wp_clear_scheduled_hook('wp_umbrella_snapshot_data_run_queue');

            global $wpdb;

            // Delete custom tables
            $wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}umbrella_log");
            $wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}umbrella_task");
            $wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}umbrella_backup");
            $wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}umbrella_task_backup");
        }

        if ($currentVersion && version_compare($currentVersion, '2.22.1', '<')) {
            \WPUmbrella\Services\BrokenLinkChecker\RedirectTableManager::createTable();

            global $wpdb;
            $wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}umbrella_collected_links");
            delete_option('wp_umbrella_broken_link_checker_enabled');
            delete_option('wp_umbrella_blc_scan_interval');
        }

        if ($currentVersion && version_compare($currentVersion, '2.23.0', '<')) {
            // Activity Log: create the local buffer table for sites already
            // running an older version. Fresh installs get the table on
            // activation via the schema installer hook, this branch covers
            // the upgrade path only.
            ActivityLogSchemaInstaller::install();
        }
    }
}
