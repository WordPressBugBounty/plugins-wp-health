<?php
namespace WPUmbrella\Services\Manage;

use Automatic_Upgrader_Skin;
use Exception;
use Theme_Upgrader;
use WP_Error;
use WP_Ajax_Upgrader_Skin;
use WPUmbrella\Services\Plugin\UpdateLock;
use WPUmbrella\Services\Provider\Compatibility\PremiumUpdateDetector;

class Theme
{
    const NAME_SERVICE = 'ManageTheme';

    public function getVersionFromThemeFile($theme)
    {
        try {
            $themeRoot = get_theme_root($theme);
            if (!file_exists($themeRoot)) {
                return false;
            }

            $filePath = $themeRoot . DIRECTORY_SEPARATOR . $theme . DIRECTORY_SEPARATOR . 'style.css';

            // WP_Upgrader's safe-update renames the theme directory mid-upgrade,
            // leaving PHP's realpath/stat cache pointing at the pre-upgrade inode.
            clearstatcache(true, $filePath);
            clearstatcache(true, dirname($filePath));

            if (!file_exists($filePath)) {
                return false;
            }

            $content = file_get_contents($filePath);
            if (!$content) {
                return false;
            }

            // Look for version in standard plugin header format
            if (preg_match('/Version:\s*(.+)$/mi', $content, $matches)) {
                return trim($matches[1]);
            }

            return false;
        } catch (\Exception $e) {
            return false;
        }
    }

    public function themeDirectoryExist($theme)
    {
        if (!$theme) {
            return [
                'success' => false,
                'code' => 'missing_parameters',
            ];
        }

        $themeDir = get_theme_root($theme) . DIRECTORY_SEPARATOR . $theme;

        if (!file_exists($themeDir) || !is_dir($themeDir)) {
            return [
                'success' => false,
                'code' => 'theme_directory_not_exist',
            ];
        }

        // Check if directory is not empty
        $files = scandir($themeDir);
        if (count($files) <= 3) { // More than . and .. / Maybe .DS_Store or only 1 file is not enough
            return [
                'success' => false,
                'code' => 'theme_directory_empty',
            ];
        }

        return [
            'success' => true,
        ];
    }

    public function generateSafeUpdateBackupTheme($theme)
    {
        // As a precaution, we advise you to move the theme in all cases, as themes are sometimes deleted.
        $result = wp_umbrella_get_service('UpgraderTempBackup')->moveToTempBackupDir([
            'slug' => $theme,
            'src' => get_theme_root($theme),
            'dir' => 'themes',
            'main_file' => 'style.css',
        ]);

        wp_umbrella_debug_log("Theme '{$theme}' temp backup result: " . ($result['success'] ? 'success' : ($result['code'] ?? 'failed')));

        return $result;
    }

    public function getError($error_object)
    {
        if (!is_wp_error($error_object)) {
            return $error_object != '' ? $error_object : '';
        } else {
            $errors = [];
            if (!empty($error_object->error_data)) {
                foreach ($error_object->error_data as $error_key => $error_string) {
                    $errors[] = str_replace('_', ' ', ucfirst($error_key)) . ': ' . $error_string;
                }
            } elseif (!empty($error_object->errors)) {
                foreach ($error_object->errors as $error_key => $err) {
                    $errors[] = 'Error: ' . str_replace('_', ' ', strtolower($error_key));
                }
            }

            return implode('<br />', $errors);
        }
    }

    public function update($theme, $options = [])
    {
        $maintenanceMode = wp_umbrella_get_service('MaintenanceMode');
        $stateManager = wp_umbrella_get_service('UpdateStateManager');
        $trace = wp_umbrella_get_service('RequestTrace');
        $requireBackup = isset($options['require_backup']) ? (bool) $options['require_backup'] : true;
        $lockToken = null;

        try {
            $trace->addTrace('theme_update_started', ['theme' => $theme]);
            wp_umbrella_debug_log("Theme update started for '{$theme}'");

            // Lock per-theme to prevent concurrent update attempts on the same theme
            $lockKey = 'wp_umbrella_update_lock_' . $theme;
            if (get_transient($lockKey)) {
                wp_umbrella_debug_log("Theme update lock active for '{$theme}', returning update_in_progress");
                $trace->addTrace('update_in_progress_lock');
                return [
                    'status' => 'in_progress',
                    'code' => 'update_in_progress',
                    'message' => sprintf('An update is already in progress for theme %s', $theme),
                    'data' => ''
                ];
            }
            set_transient($lockKey, true, 300); // 5 minutes TTL

            if (isset($options['lock_token']) && is_string($options['lock_token']) && $options['lock_token'] !== '') {
                $lock = wp_umbrella_get_service('UpdateLock');
                $lockSlug = $lock->themeSlug($theme);
                $acquired = $lock->acquire($lockSlug, $options['lock_token'], UpdateLock::PHASE_UPDATING);
                if ($acquired !== UpdateLock::ACQUIRED) {
                    delete_transient($lockKey);
                    wp_umbrella_debug_log("Theme update lock active for '{$theme}', returning " . $lock->refusalCode($acquired));
                    $trace->addTrace('update_lock_held');
                    return [
                        'status' => 'in_progress',
                        'code' => $lock->refusalCode($acquired),
                        'message' => sprintf('An update is already in progress for theme %s', $theme),
                        'holder' => $lock->holderFingerprint($lockSlug),
                        'data' => ''
                    ];
                }
                $lockToken = $options['lock_token'];
                $lock->finishOnShutdown($lockSlug, $lockToken);
            }

            include_once ABSPATH . 'wp-admin/includes/plugin-install.php';
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
            require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
            require_once ABSPATH . 'wp-admin/includes/file.php';

            // Store old version for verification
            $oldVersion = $this->getVersionFromThemeFile($theme);
            wp_umbrella_debug_log("Theme '{$theme}' current version: " . ($oldVersion ?: 'unknown'));

            // bulk_upgrade silently no-ops when the theme is missing from the
            // update_themes transient (premium updaters don't inject it in every
            // request context). Verify before any destructive step.
            $updateInfo = $this->getThemeUpdateInfo($theme);
            $trace->addTrace('update_available_check', $updateInfo);

            if (!$updateInfo['available'] && function_exists('wp_update_themes')) {
                wp_update_themes();
                $trace->addTrace('update_themes_refreshed');
                $updateInfo = $this->getThemeUpdateInfo($theme);
                $trace->addTrace('update_available_recheck', $updateInfo);
            }

            // Updaters that only hook admin_init (Enfold) are invisible here:
            // fall back to what the signed admin loopback saw.
            if (!$updateInfo['available']) {
                $seeded = (new PremiumUpdateDetector())->seedAdminThemeUpdate($theme, $oldVersion);
                if ($seeded !== null) {
                    $trace->addTrace('admin_update_seeded', ['new_version' => $seeded['new_version']]);
                    $updateInfo = $this->getThemeUpdateInfo($theme);
                }
            }

            if (!$updateInfo['available']) {
                wp_umbrella_debug_log("Theme '{$theme}' has no update available in update_themes transient, aborting");
                $trace->addTrace('update_available_check_failed', ['code' => 'no_update_available']);
                delete_transient($lockKey);
                $this->finishUpdateLock($theme, $lockToken, !$requireBackup);

                return [
                    'status' => 'error',
                    'code' => 'no_update_available',
                    'message' => sprintf('No update is visible for theme %s in this request context. Premium themes may require their vendor updater to expose the update.', $theme),
                    'data' => ''
                ];
            }

            // Enable smart maintenance mode before backup (blocks visitors, allows WP Umbrella requests)
            wp_umbrella_debug_log("Theme '{$theme}' enabling maintenance mode");
            $maintenanceMode->toggleMaintenanceMode(true);
            $trace->addTrace('maintenance_mode_enabled');

            // Skip backup if already done by /prepare-update endpoint (separate HTTP request)
            $backupDone = isset($options['backup_done']) && $options['backup_done'];

            if ($backupDone && !wp_umbrella_get_service('UpgraderTempBackup')->hasTempBackup(['slug' => $theme, 'dir' => 'themes'])) {
                $trace->addTrace('temp_backup_prepared_missing');
                $backupDone = false;
            }

            if ($backupDone) {
                wp_umbrella_debug_log("Theme '{$theme}' backup already done by /prepare-update");
                $trace->addTrace('temp_backup_prepared');
            } else {
                wp_umbrella_debug_log("Theme '{$theme}' creating temp backup");
                $backupResult = $this->generateSafeUpdateBackupTheme($theme);

                if ($requireBackup && !$backupResult['success']) {
                    wp_umbrella_debug_log("Theme '{$theme}' backup failed: " . ($backupResult['code'] ?? 'unknown'));
                    $trace->addTrace('backup_failed', ['code' => $backupResult['code'] ?? 'unknown']);
                    delete_transient($lockKey);
                    $this->finishUpdateLock($theme, $lockToken, false);
                    $maintenanceMode->toggleMaintenanceMode(false);

                    return [
                        'status' => 'error',
                        'code' => 'temp_backup_required_failed',
                        'message' => sprintf('Temporary backup failed for theme %s: %s. Update aborted to ensure rollback safety.', $theme, $backupResult['code'] ?? 'unknown'),
                        'data' => ''
                    ];
                }
            }

            // Mark update as started
            $stateManager->setState($theme, $stateManager::STATUS_UPDATING, [
                'old_version' => $oldVersion,
            ], 'theme');
            $trace->addTrace('state_set_updating', ['old_version' => $oldVersion]);

            // Hook into WP core's install_package result to detect rollback scheduling
            $this->registerWpCoreRollbackDetection($theme, $stateManager);

            $themeSlug = $theme;
            $themeRoot = get_theme_root($theme);

            @ob_start();

            $skin = new WP_Ajax_Upgrader_Skin();
            $upgrader = new Theme_Upgrader($skin);

            wp_umbrella_debug_log("Theme '{$theme}' running bulk_upgrade...");
            $trace->addTrace('bulk_upgrade_call');
            $upgradeContext = wp_umbrella_get_service('UpgradeContext');
            $upgradeContext->begin();

            try {
                $response = $upgrader->bulk_upgrade([$theme]);
            } finally {
                $upgradeContext->end();
            }
            $trace->addTrace('bulk_upgrade_returned', ['empty' => empty($response)]);

            @flush();
            @ob_clean();
            @ob_end_clean();

            $result = $this->processUpgradeResult($theme, $response, $skin, $oldVersion);
            $trace->addTrace('upgrade_result', ['status' => $result['status'], 'code' => $result['code'] ?? 'unknown']);

            if ($result['status'] === 'error') {
                wp_umbrella_debug_log("Theme '{$theme}' update failed: " . ($result['code'] ?? 'unknown') . ' - ' . ($result['message'] ?? ''));
                $trace->addTrace('state_set_failed', ['error_code' => $result['code'] ?? 'unknown']);

                $stateManager->updateStatus($theme, $stateManager::STATUS_FAILED, [
                    'error_code' => $result['code'] ?? 'unknown',
                ], 'theme');

                if ($requireBackup) {
                    $originalErrorCode = $result['code'] ?? 'unknown';
                    if (!empty($result['skip_rollback'])) {
                        $trace->addTrace('rollback_skipped', ['reason' => 'integrity_passed_version_unchanged', 'code' => $originalErrorCode]);
                        wp_umbrella_debug_log("Theme '{$theme}' update failed but integrity passed, skipping rollback (code: {$originalErrorCode})");
                    } else {
                        $trace->addTrace('rollback_started', ['reason' => $originalErrorCode]);
                        $rollback = $this->performThemeRollback($theme, 'update failed with code: ' . $originalErrorCode);
                        $trace->addTrace('rollback_done', [
                            'status' => $rollback['status'],
                            'original_error_code' => $originalErrorCode,
                        ]);
                        $result['original_error_code'] = $originalErrorCode;
                        $result['code'] = $rollback['status'];
                        $result['rollback_performed'] = $rollback['status'] === 'rollback_performed';
                        $result['rollback_reason'] = $rollback['reason'];
                        $result['restored_version'] = $oldVersion;
                    }
                } else {
                    // Quick update — no auto-rollback
                    wp_umbrella_debug_log("Theme '{$theme}' quick update failed, skipping rollback");
                }
            } else if ($requireBackup) {
                // Safe update — verify integrity (directory + style.css)
                $trace->addTrace('integrity_check_started');
                $rollback = $this->rollbackIfCorrupted($theme);

                if ($rollback['status'] !== 'not_needed') {
                    wp_umbrella_debug_log("Theme '{$theme}' update succeeded but integrity check failed");
                    $trace->addTrace('integrity_check_failed', ['rollback_status' => $rollback['status']]);

                    $stateManager->updateStatus($theme, $stateManager::STATUS_FAILED, [
                        'error_code' => 'integrity_check_failed',
                    ], 'theme');

                    $result = [
                        'status' => 'error',
                        'code' => $rollback['status'],
                        'message' => 'Theme update succeeded but integrity check failed',
                        'rollback_performed' => $rollback['status'] === 'rollback_performed',
                        'rollback_reason' => $rollback['reason'],
                        'restored_version' => $oldVersion,
                        'data' => ''
                    ];
                } else {
                    wp_umbrella_debug_log("Theme '{$theme}' successfully updated");
                    $newVersion = $this->getVersionFromThemeFile($theme);
                    $trace->addTrace('state_set_completed', ['new_version' => $newVersion]);
                    $stateManager->updateStatus($theme, $stateManager::STATUS_COMPLETED, [
                        'new_version' => $newVersion,
                    ], 'theme');
                }
            } else {
                wp_umbrella_debug_log("Theme '{$theme}' successfully updated");
                $newVersion = $this->getVersionFromThemeFile($theme);
                $trace->addTrace('state_set_completed', ['new_version' => $newVersion]);
                $stateManager->updateStatus($theme, $stateManager::STATUS_COMPLETED, [
                    'new_version' => $newVersion,
                ], 'theme');
            }

            // Cleanup lock and maintenance mode in all cases (success or error)
            delete_transient($lockKey);
            $this->finishUpdateLock($theme, $lockToken, $result['status'] === 'error' && !$requireBackup);
            $maintenanceMode->toggleMaintenanceMode(false);
            $trace->addTrace('maintenance_mode_disabled');

            return $result;
        } catch (\Throwable $e) {
            $trace->addTrace('exception', ['message' => $e->getMessage()]);
            wp_umbrella_debug_log("Theme '{$theme}' update exception: " . $e->getMessage());

            // Check if the update actually succeeded despite the exception
            $currentVersion = $this->getVersionFromThemeFile($theme);
            $versionActuallyChanged = isset($oldVersion) && !empty($currentVersion) && $currentVersion !== $oldVersion;

            if ($versionActuallyChanged) {
                $trace->addTrace('exception_but_version_changed', ['from' => $oldVersion, 'to' => $currentVersion]);
                wp_umbrella_debug_log("Theme '{$theme}' exception but version changed ({$oldVersion} → {$currentVersion}), treating as success");

                $stateManager->updateStatus($theme, $stateManager::STATUS_COMPLETED, [
                    'new_version' => $currentVersion,
                    'exception' => $e->getMessage(),
                ], 'theme');

                delete_transient($lockKey);
                $this->finishUpdateLock($theme, $lockToken, false);
                $maintenanceMode->toggleMaintenanceMode(false);

                return [
                    'status' => 'success',
                    'code' => 'success',
                    'message' => sprintf('The %s theme successfully updated', $theme),
                    'data' => true,
                ];
            }

            if ($requireBackup) {
                $trace->addTrace('rollback_started', ['reason' => 'exception']);
                $rollback = $this->performThemeRollback($theme, 'exception: ' . $e->getMessage());
                $trace->addTrace('rollback_done', [
                    'status' => $rollback['status'],
                    'original_error_code' => 'exception',
                ]);
            } else {
                $rollback = ['status' => 'not_needed', 'reason' => null];
                wp_umbrella_debug_log("Theme '{$theme}' quick update exception, skipping rollback");
            }

            delete_transient($lockKey);
            $this->finishUpdateLock($theme, $lockToken, !$requireBackup);

            $stateManager->updateStatus($theme, $stateManager::STATUS_FAILED, [
                'error_code' => 'exception',
                'error_message' => $e->getMessage(),
                'rollback_status' => $rollback['status'],
            ], 'theme');

            $maintenanceMode->toggleMaintenanceMode(false);

            return [
                'status' => 'error',
                'code' => $rollback['status'] !== 'not_needed' ? $rollback['status'] : 'unknown_error',
                'message' => $e->getMessage(),
                'rollback_performed' => $rollback['status'] === 'rollback_performed',
                'rollback_reason' => $rollback['reason'],
                'restored_version' => isset($oldVersion) ? $oldVersion : null,
                'data' => ''
            ];
        }
    }

    /**
     * @param string $theme
     * @param string|null $lockToken
     * @param bool $release
     */
    protected function finishUpdateLock($theme, $lockToken, $release)
    {
        if ($lockToken === null) {
            return;
        }

        $lock = wp_umbrella_get_service('UpdateLock');
        $lockSlug = $lock->themeSlug($theme);

        if ($release) {
            $lock->release($lockSlug, $lockToken);
            return;
        }

        $lock->markPhase($lockSlug, $lockToken, UpdateLock::PHASE_UPDATED);
    }

    /**
     * Read the update entry for a theme from the update_themes transient.
     *
     * @param string $theme Theme slug (stylesheet)
     * @return array ['available' => bool, 'new_version' => string|null, 'has_package' => bool]
     */
    protected function getThemeUpdateInfo($theme)
    {
        $transient = get_site_transient('update_themes');
        $update = isset($transient->response[$theme]) ? (array) $transient->response[$theme] : null;

        return [
            'available' => $update !== null,
            'new_version' => isset($update['new_version']) ? $update['new_version'] : null,
            'has_package' => !empty($update['package']),
        ];
    }

    /**
     * Register hooks to detect WP core's own rollback mechanism for themes.
     */
    protected function registerWpCoreRollbackDetection($theme, $stateManager)
    {
        add_filter('upgrader_install_package_result', function ($result, $hookExtra) use ($theme, $stateManager) {
            if (!is_wp_error($result)) {
                return $result;
            }

            if (empty($hookExtra['temp_backup'])) {
                return $result;
            }

            $backupSlug = isset($hookExtra['temp_backup']['slug']) ? $hookExtra['temp_backup']['slug'] : null;
            if ($backupSlug !== $theme) {
                return $result;
            }

            wp_umbrella_debug_log("Theme: WP core rollback scheduled for '{$theme}'");
            $stateManager->updateStatus($theme, $stateManager::STATUS_WP_CORE_ROLLBACK_SCHEDULED, [], 'theme');

            add_action('shutdown', function () use ($theme, $stateManager) {
                $themeDir = get_theme_root($theme) . DIRECTORY_SEPARATOR . $theme;
                $wpCoreBackupDir = WP_CONTENT_DIR . '/upgrade-temp-backup/themes/' . $theme;

                if (is_dir($themeDir) && !is_dir($wpCoreBackupDir)) {
                    wp_umbrella_debug_log("Theme: WP core rollback succeeded for '{$theme}'");
                    $stateManager->updateStatus($theme, $stateManager::STATUS_WP_CORE_ROLLBACK_DONE, [], 'theme');
                } else {
                    wp_umbrella_debug_log("Theme: WP core rollback failed for '{$theme}'");
                    $stateManager->updateStatus($theme, $stateManager::STATUS_WP_CORE_ROLLBACK_FAILED, [], 'theme');
                }
            }, 50);

            return $result;
        }, 999, 2);
    }

    private function processUpgradeResult($theme, $response, $skin, $oldVersion)
    {
        $trace = wp_umbrella_get_service('RequestTrace');

        // Check for skin result errors (like Plugin update does)
        if (is_wp_error($skin->result)) {
            $errorCode = $skin->result->get_error_code();
            wp_umbrella_debug_log("Theme '{$theme}' skin result error: {$errorCode} - " . $skin->result->get_error_message());
            $trace->addTrace('theme_skin_result_error', ['error_code' => $errorCode]);

            if (in_array($errorCode, ['remove_old_failed', 'mkdir_failed_ziparchive', 'copy_failed_ziparchive'], true)) {
                return [
                    'status' => 'error',
                    'code' => 'remove_old_failed_or_mkdir_failed_ziparchive_error',
                    'message' => $skin->get_error_messages(),
                    'data' => ''
                ];
            }

            return [
                'status' => 'error',
                'code' => 'theme_upgrader_skin_result_error',
                'message' => $skin->result->get_error_message(),
                'data' => ''
            ];
        }

        // Check for skin errors
        if (is_wp_error($skin->get_errors()) && $skin->get_errors()->get_error_code()) {
            $errorCode = $skin->get_errors()->get_error_code();
            wp_umbrella_debug_log("Theme '{$theme}' skin error: {$errorCode} - " . $skin->get_error_messages());
            $trace->addTrace('theme_skin_error', ['error_code' => $errorCode]);

            if (in_array($errorCode, ['remove_old_failed', 'mkdir_failed_ziparchive', 'copy_failed_ziparchive'], true)) {
                return [
                    'status' => 'error',
                    'code' => 'remove_old_failed_or_mkdir_failed_ziparchive_error',
                    'message' => $skin->get_error_messages(),
                    'data' => ''
                ];
            }

            return [
                'status' => 'error',
                'code' => 'theme_upgrader_skin_error',
                'message' => $skin->get_error_messages(),
                'data' => ''
            ];
        }

        // Check for filesystem errors
        if (false === $response) {
            global $wp_filesystem;

            $message = '';
            if ($wp_filesystem instanceof \WP_Filesystem_Base && is_wp_error($wp_filesystem->errors) && $wp_filesystem->errors->get_error_code()) {
                $message = esc_html($wp_filesystem->errors->get_error_message());
            }

            wp_umbrella_debug_log("Theme '{$theme}' filesystem error: " . ($message ?: 'unable to connect'));
            $trace->addTrace('theme_filesystem_error', ['message' => $message ?: 'unable to connect']);
            return [
                'status' => 'error',
                'code' => 'unable_connect_filesystem',
                'message' => $message,
                'data' => ''
            ];
        }

        if (empty($response)) {
            wp_umbrella_debug_log("Theme '{$theme}' upgrade returned empty response");
            $trace->addTrace('theme_bulk_upgrade_empty_response');
            return [
                'status' => 'error',
                'code' => 'unknown_error',
                'message' => 'Upgrade failed.',
                'data' => ''
            ];
        }

        foreach ($response as $theme_tmp => $theme_info) {
            if (is_wp_error($theme_info) || empty($theme_info)) {
                wp_umbrella_debug_log("Theme '{$theme}' upgrader error: " . wp_json_encode($this->getError($theme_info)));
                $trace->addTrace('theme_bulk_upgrade_error', [
                    'theme' => $theme,
                    'error' => $this->getError($theme_info),
                ]);
                return [
                    'status' => 'error',
                    'code' => 'theme_upgrader_error',
                    'message' => $this->getError($theme_info),
                    'data' => ''
                ];
            }
        }

        $trace->addTrace('theme_bulk_upgrade_success', ['theme' => $theme]);

        // Verify theme integrity after update
        $trace->addTrace('theme_integrity_check_started');
        $integrityCheck = $this->themeDirectoryExist($theme);
        if (!$integrityCheck['success']) {
            wp_umbrella_debug_log("Theme '{$theme}' integrity check failed: " . ($integrityCheck['code'] ?? 'unknown'));
            $trace->addTrace('theme_integrity_check_failed', ['code' => $integrityCheck['code'] ?? 'unknown']);
            return [
                'status' => 'error',
                'code' => 'theme_integrity_check_failed',
                'message' => 'Theme update reported success but theme directory is invalid: ' . ($integrityCheck['code'] ?? 'unknown'),
                'data' => ''
            ];
        }
        $trace->addTrace('theme_integrity_check_passed');

        // Verify version actually changed
        $trace->addTrace('theme_version_check_started', ['old_version' => $oldVersion]);
        $newVersion = $this->getVersionFromThemeFile($theme);
        $trace->addTrace('theme_version_check_done', [
            'old_version' => $oldVersion,
            'new_version' => $newVersion,
            'changed' => $oldVersion !== $newVersion,
        ]);

        if ($oldVersion !== false && $newVersion !== false && $oldVersion === $newVersion) {
            wp_umbrella_debug_log("Theme '{$theme}' version unchanged after update: {$oldVersion}");
            $trace->addTrace('theme_version_unchanged_detected', [
                'old_version' => $oldVersion,
                'new_version' => $newVersion,
            ]);

            // Refresh WP transient to check if an update is genuinely pending
            delete_site_transient('update_themes');
            wp_update_themes();
            $transient = get_site_transient('update_themes');

            $transientEntry = null;
            if (is_object($transient) && isset($transient->response) && is_array($transient->response) && isset($transient->response[$theme])) {
                $transientEntry = $transient->response[$theme];
            }

            $transientNewVersion = null;
            if (is_array($transientEntry) && isset($transientEntry['new_version'])) {
                $transientNewVersion = $transientEntry['new_version'];
            } elseif (is_object($transientEntry) && isset($transientEntry->new_version)) {
                $transientNewVersion = $transientEntry->new_version;
            }

            if (empty($transientNewVersion) || !version_compare($transientNewVersion, $oldVersion, '>')) {
                $trace->addTrace('theme_already_at_target', ['version' => $oldVersion]);
                return [
                    'status' => 'success',
                    'code' => 'already_at_target',
                    'message' => sprintf('The %s theme is already at the target version (%s)', $theme, $oldVersion),
                    'old_version' => $oldVersion,
                    'new_version' => $newVersion,
                    'data' => true,
                ];
            }

            $trace->addTrace('theme_version_unchanged_genuine_failure', [
                'old_version' => $oldVersion,
                'transient_new_version' => $transientNewVersion,
            ]);
            return [
                'status' => 'error',
                'code' => 'theme_version_unchanged',
                'message' => sprintf('Theme update reported success but version unchanged (%s)', $oldVersion),
                'old_version' => $oldVersion,
                'new_version' => $newVersion,
                'skip_rollback' => true,
                'data' => ''
            ];
        }

        $trace->addTrace('theme_version_changed', ['from' => $oldVersion, 'to' => $newVersion]);
        wp_umbrella_debug_log("Theme '{$theme}' successfully updated from " . ($oldVersion ?: 'unknown') . ' to ' . ($newVersion ?: 'unknown'));
        return [
            'status' => 'success',
            'code' => 'success',
            'message' => sprintf('The %s theme successfully updated', $theme),
            'old_version' => $oldVersion,
            'new_version' => $newVersion,
            'data' => true
        ];
    }

    /**
     * Check theme integrity and rollback from temp backup if corrupted.
     *
     * @param string $theme Theme slug
     * @return array ['status' => 'not_needed'|'rollback_performed'|'rollback_failed', 'reason' => string|null]
     */
    protected function rollbackIfCorrupted($theme)
    {
        $themeDir = get_theme_root($theme) . DIRECTORY_SEPARATOR . $theme;

        // Directory missing entirely
        if (!file_exists($themeDir) || !is_dir($themeDir)) {
            return $this->performThemeRollback($theme, 'directory missing');
        }

        // style.css missing — required for every WordPress theme
        if (!file_exists($themeDir . DIRECTORY_SEPARATOR . 'style.css')) {
            return $this->performThemeRollback($theme, 'style.css missing');
        }

        return ['status' => 'not_needed', 'reason' => null];
    }

    protected function performThemeRollback($theme, $reason)
    {
        try {
            wp_umbrella_debug_log("rollbackIfCorrupted: theme '{$theme}' {$reason}. Attempting rollback.");
            $rollbackResult = wp_umbrella_get_service('UpgraderTempBackup')->rollbackBackupDir([
                'dir' => 'themes',
                'slug' => $theme,
            ]);
            $success = isset($rollbackResult['success']) && $rollbackResult['success'];
            wp_umbrella_debug_log('rollbackIfCorrupted: rollback ' . ($success ? 'succeeded' : 'failed') . " for theme '{$theme}'");
            return [
                'status' => $success ? 'rollback_performed' : 'rollback_failed',
                'reason' => $reason,
            ];
        } catch (\Throwable $e) {
            wp_umbrella_debug_log("rollbackIfCorrupted: exception during rollback for theme '{$theme}': " . $e->getMessage());
            return [
                'status' => 'rollback_failed',
                'reason' => $reason,
            ];
        }
    }

    public function activate($theme)
    {
        if (!wp_get_theme($theme)->exists()) {
            return [
                'status' => 'error',
                'code' => 'theme_not_installed',
                'message' => 'Theme is not installed.',
                'data' => []
            ];
        }

        $result = switch_theme($theme);

        return [
            'status' => 'success',
            'data' => $result
        ];
    }

    public function delete($theme)
    {
        $path = wp_normalize_path((string) $theme);
        if (validate_file($path) !== 0 || array_intersect(explode('/', $path), ['', '.', '..']) || !wp_get_theme($theme)->exists()) {
            return [
                'status' => 'error',
                'code' => 'theme_not_installed',
                'message' => 'Theme is not installed.',
                'data' => []
            ];
        }

        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/theme.php';

        try {
            \delete_theme($theme);

            return [
                'status' => 'success',
                'code' => 'success',
                'message' => sprintf('The %s theme successfully deleted', $theme),
                'data' => []
            ];
        } catch (\Exception $e) {
            return [
                'status' => 'error',
                'code' => 'unknown_error',
            ];
        }
    }
}
