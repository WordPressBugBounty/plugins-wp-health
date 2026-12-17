<?php
namespace WPUmbrella\Core;

use WPUmbrella\Helpers\Controller;

abstract class Controllers
{
    public static function getControllers()
    {
        $controllers = [
            '/v1/pair-challenge' => [
                'route' => '/pair-challenge',
                'methods' => [
                    [
                        'method' => 'GET',
                        'class' => \WPUmbrella\Controller\Api\PairChallengeController::class,
                        'options' => [
                            'permission' => Controller::PERMISSION_PUBLIC,
                        ]
                    ],
                ]
            ],
            '/v1/repair' => [
                'route' => '/repair',
                'methods' => [
                    [
                        'method' => 'POST',
                        'class' => \WPUmbrella\Controller\Api\RepairController::class,
                        'options' => [
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                    [
                        'method' => 'GET',
                        'class' => \WPUmbrella\Controller\Api\RepairController::class,
                        'options' => [
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/patchstack/license-activation' => [
                'route' => '/patchstack/license-activation',
                'methods' => [
                    [
                        'method' => 'POST',
                        'class' => \WPUmbrella\Controller\Third\Patchstack\PatchstackLicenseActivation::class,
                        'options' => [
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                    [
                        // Some hosting providers don't like "POST" method
                        'method' => 'GET',
                        'class' => \WPUmbrella\Controller\Third\Patchstack\PatchstackLicenseActivation::class,
                        'options' => [
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ]
                ]
            ],
            '/v1/patchstack/license-deactivation' => [
                'route' => '/patchstack/license-deactivation',
                'methods' => [
                    [
                        'method' => 'POST',
                        'class' => \WPUmbrella\Controller\Third\Patchstack\PatchstackLicenseDeactivation::class,
                        'options' => [
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                    [
                        // Some hosting providers don't like "POST" method
                        'method' => 'GET',
                        'class' => \WPUmbrella\Controller\Third\Patchstack\PatchstackLicenseDeactivation::class,
                        'options' => [
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ]
                ]
            ],
            '/v1/cleanup-safe-update' => [
                'route' => '/cleanup-safe-update',
                'methods' => [
                    [
                        'method' => 'GET',
                        'class' => \WPUmbrella\Controller\CleanupSafeUpdate::class,
                        'options' => [
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/release-update-lock' => [
                'route' => '/release-update-lock',
                'methods' => [
                    [
                        'method' => 'POST',
                        'class' => \WPUmbrella\Controller\ReleaseUpdateLock::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                    [
                        'method' => 'GET',
                        'class' => \WPUmbrella\Controller\ReleaseUpdateLock::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/cleanup-theme-safe-update' => [
                'route' => '/cleanup-theme-safe-update',
                'methods' => [
                    [
                        'method' => 'GET',
                        'class' => \WPUmbrella\Controller\CleanupThemeSafeUpdate::class,
                        'options' => [
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/set-backup-version' => [
                'route' => '/set-backup-version',
                'methods' => [
                    [
                        'method' => 'GET',
                        'class' => \WPUmbrella\Controller\Options\SetBackupVersion::class,
                        'options' => [
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/database-tables' => [
                'route' => '/database-tables',
                'methods' => [
                    [
                        'method' => 'GET',
                        'class' => \WPUmbrella\Controller\BackupV4\DatabaseTables::class,
                        'options' => [
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/prepare-backup-data' => [
                'route' => '/prepare-backup-data',
                'methods' => [
                    [
                        'method' => 'GET',
                        'class' => \WPUmbrella\Controller\BackupV4\PrepareBackupData::class,
                        'options' => [
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/check-backup-capabilities' => [
                'route' => '/check-backup-capabilities',
                'methods' => [
                    [
                        'method' => 'GET',
                        'class' => \WPUmbrella\Controller\BackupV4\CheckBackupCapabilities::class,
                        'options' => [
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/upload-module' => [
                'route' => '/upload-module',
                'methods' => [
                    [
                        'method' => 'POST',
                        'class' => \WPUmbrella\Controller\BackupV4\UploadModuleV5::class,

                        'options' => [
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                            'signature_shadow' => true,
                        ]
                    ],
                ]
            ],
            '/v1/move-backup-module' => [
                'route' => '/move-backup-module',
                'methods' => [
                    [
                        'method' => 'GET',
                        'class' => \WPUmbrella\Controller\BackupV4\MoveBackupModule::class,

                        'options' => [
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                            'signature_shadow' => true,
                        ]
                    ],
                    [
                        // Some hosting providers strip query strings from GET requests
                        'method' => 'POST',
                        'class' => \WPUmbrella\Controller\BackupV4\MoveBackupModule::class,

                        'options' => [
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                            'signature_shadow' => true,
                        ]
                    ],
                ]
            ],
            '/v1/cleanup-module' => [
                'route' => '/cleanup-module',
                'methods' => [
                    [
                        'method' => 'POST',
                        'class' => \WPUmbrella\Controller\BackupV4\CleanupModule::class,

                        'options' => [
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/danger-room' => [
                'route' => '/danger-room',
                'methods' => [
                    [
                        'method' => 'POST',
                        'class' => \WPUmbrella\Controller\DangerRoom::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/database-optimization' => [
                'route' => '/database-optimization',
                'methods' => [
                    [
                        'method' => 'POST',
                        'class' => \WPUmbrella\Controller\DatabaseOptimization::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                    [
                        'method' => 'GET',
                        'class' => \WPUmbrella\Controller\DatabaseOptimization::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/check-method' => [
                'route' => '/check-method',
                'methods' => [
                    [
                        'method' => 'POST',
                        'class' => \WPUmbrella\Controller\CheckMethod::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                    [
                        'method' => 'GET',
                        'class' => \WPUmbrella\Controller\CheckMethod::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/validation-application-token' => [
                'route' => '/validation-application-token',
                'methods' => [
                    [
                        'method' => 'POST',
                        'class' => \WPUmbrella\Controller\Options\ValidateApplicationToken::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                    // Some hosting providers don't like "POST" method
                    [
                        'method' => 'GET',
                        'class' => \WPUmbrella\Controller\Options\ValidateApplicationToken::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/regenerate-secret-token' => [
                'route' => '/regenerate-secret-token',
                'methods' => [
                    [
                        'method' => 'POST',
                        'class' => \WPUmbrella\Controller\Options\RegenerateSecretToken::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_ONLY_API_TOKEN,
                        ]
                    ],
                    // Some hosting providers don't like "POST" method
                    [
                        'method' => 'GET',
                        'class' => \WPUmbrella\Controller\Options\RegenerateSecretToken::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_ONLY_API_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/migrate-api-key' => [
                'route' => '/migrate-api-key',
                'methods' => [
                    [
                        'method' => 'POST',
                        'class' => \WPUmbrella\Controller\Options\MigrateApiKey::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/white-label' => [
                'route' => '/white-label',
                'methods' => [
                    [
                        'method' => 'POST',
                        'class' => \WPUmbrella\Controller\Options\WhiteLabel::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/issues-monitoring' => [
                'route' => '/issues-monitoring',
                'methods' => [
                    [
                        'method' => 'POST',
                        'class' => \WPUmbrella\Controller\Options\IssuesMonitoring::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/activity-log-enabled' => [
                'route' => '/activity-log-enabled',
                'methods' => [
                    [
                        'method' => 'POST',
                        'class' => \WPUmbrella\Controller\Options\ActivityLogEnabled::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/hardening' => [
                'route' => '/hardening',
                'methods' => [
                    [
                        'method' => 'GET',
                        'class' => \WPUmbrella\Controller\Options\Hardening::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                    [
                        'method' => 'POST',
                        'class' => \WPUmbrella\Controller\Options\Hardening::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/hardening/reset-blocks' => [
                'route' => '/hardening/reset-blocks',
                'methods' => [
                    [
                        'method' => 'POST',
                        'class' => \WPUmbrella\Controller\Options\HardeningResetBlocks::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/security/rotate-salts' => [
                'route' => '/security/rotate-salts',
                'methods' => [
                    [
                        'method' => 'POST',
                        'class' => \WPUmbrella\Controller\Security\RotateSalts::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/security/analysis' => [
                'route' => '/security/analysis',
                'methods' => [
                    [
                        'method' => 'POST',
                        'class' => \WPUmbrella\Controller\Security\Analysis::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/security/hidden-admin/clean' => [
                'route' => '/security/hidden-admin/clean',
                'methods' => [
                    [
                        'method' => 'POST',
                        'class' => \WPUmbrella\Controller\Security\CleanHiddenAdmin::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                    [
                        // Thanks some hostings
                        'method' => 'GET',
                        'class' => \WPUmbrella\Controller\Security\CleanHiddenAdmin::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/security/admin-validation' => [
                'route' => '/security/admin-validation',
                'methods' => [
                    [
                        'method' => 'GET',
                        'class' => \WPUmbrella\Controller\Security\AdminValidationList::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/security/admin-validation/approve' => [
                'route' => '/security/admin-validation/approve',
                'methods' => [
                    [
                        'method' => 'POST',
                        'class' => \WPUmbrella\Controller\Security\AdminValidationApprove::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/security/admin-validation/reject' => [
                'route' => '/security/admin-validation/reject',
                'methods' => [
                    [
                        'method' => 'POST',
                        'class' => \WPUmbrella\Controller\Security\AdminValidationReject::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/sitemap-url' => [
                'route' => '/sitemap-url',
                'methods' => [
                    [
                        'method' => 'GET',
                        'class' => \WPUmbrella\Controller\Options\GetSitemapUrl::class,
                        'options' => [
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/recent-posts' => [
                'route' => '/recent-posts',
                'methods' => [
                    [
                        'method' => 'GET',
                        'class' => \WPUmbrella\Controller\Options\GetRecentPosts::class,
                        'options' => [
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/forms' => [
                'route' => '/forms',
                'methods' => [
                    [
                        'method' => 'GET',
                        'class' => \WPUmbrella\Controller\Forms\GetForms::class,
                        'options' => [
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/forms/definitions' => [
                'route' => '/forms/definitions',
                'methods' => [
                    [
                        'method' => 'POST',
                        'class' => \WPUmbrella\Controller\Forms\PostFormDefinitions::class,
                        'options' => [
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/forms/lookup' => [
                'route' => '/forms/lookup',
                'methods' => [
                    [
                        'method' => 'GET',
                        'class' => \WPUmbrella\Controller\Forms\GetFormLookup::class,
                        'options' => [
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/forms/test/prepare' => [
                'route' => '/forms/test/prepare',
                'methods' => [
                    [
                        'method' => 'POST',
                        'class' => \WPUmbrella\Controller\Forms\PrepareFormTest::class,
                        'options' => [
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/forms/test/result' => [
                'route' => '/forms/test/result',
                'methods' => [
                    [
                        'method' => 'GET',
                        'class' => \WPUmbrella\Controller\Forms\GetFormTestResult::class,
                        'options' => [
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/forms/test/submit' => [
                'route' => '/forms/test/submit',
                'methods' => [
                    [
                        'method' => 'POST',
                        'class' => \WPUmbrella\Controller\Forms\SubmitFormTest::class,
                        'options' => [
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/checkout' => [
                'route' => '/checkout',
                'methods' => [
                    [
                        'method' => 'GET',
                        'class' => \WPUmbrella\Controller\Forms\GetCheckout::class,
                        'options' => [
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/mail' => [
                'route' => '/mail',
                'methods' => [
                    [
                        'method' => 'GET',
                        'class' => \WPUmbrella\Controller\Mail\GetMail::class,
                        'options' => [
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/mail/test' => [
                'route' => '/mail/test',
                'methods' => [
                    [
                        'method' => 'POST',
                        'class' => \WPUmbrella\Controller\Mail\SendTestMail::class,
                        'options' => [
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/resolve-urls' => [
                'route' => '/resolve-urls',
                'methods' => [
                    [
                        'method' => 'POST',
                        'class' => \WPUmbrella\Controller\Options\ResolveUrls::class,
                        'options' => [
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/redirects' => [
                'route' => '/redirects',
                'methods' => [
                    [
                        'method' => 'GET',
                        'class' => \WPUmbrella\Controller\Options\GetRedirects::class,
                        'options' => [
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                    [
                        'method' => 'POST',
                        'class' => \WPUmbrella\Controller\Options\GetRedirects::class,
                        'options' => [
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/redirects/sync' => [
                'route' => '/redirects/sync',
                'methods' => [
                    [
                        'method' => 'GET',
                        'class' => \WPUmbrella\Controller\Options\SyncRedirects::class,
                        'options' => [
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                    [
                        'method' => 'POST',
                        'class' => \WPUmbrella\Controller\Options\SyncRedirects::class,
                        'options' => [
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/redirects/clean' => [
                'route' => '/redirects/clean',
                'methods' => [
                    [
                        'method' => 'GET',
                        'class' => \WPUmbrella\Controller\Options\CleanRedirects::class,
                        'options' => [
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                    [
                        'method' => 'POST',
                        'class' => \WPUmbrella\Controller\Options\CleanRedirects::class,
                        'options' => [
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/plugins' => [
                'route' => '/plugins',
                'methods' => [
                    [
                        'method' => 'GET',
                        'class' => \WPUmbrella\Controller\Plugin\Data::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/plugins/single' => [
                'route' => '/plugins/single',
                'methods' => [
                    [
                        'method' => 'GET',
                        'class' => \WPUmbrella\Controller\Plugin\DataSingle::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/network' => [
                'route' => '/network',
                'methods' => [
                    [
                        'method' => 'GET',
                        'class' => \WPUmbrella\Controller\Network\Data::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/update-state' => [
                'route' => '/update-state',
                'methods' => [
                    [
                        'method' => 'GET',
                        'class' => \WPUmbrella\Controller\UpdateState::class,
                        'options' => [
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/delete-update-state' => [
                'route' => '/delete-update-state',
                'methods' => [
                    [
                        'method' => 'GET',
                        'class' => \WPUmbrella\Controller\DeleteUpdateState::class,
                        'options' => [
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/can-update' => [
                'route' => '/can-update',
                'methods' => [
                    [
                        'method' => 'GET',
                        'class' => \WPUmbrella\Controller\CanUpdate::class,
                        'options' => [
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/prepare-update' => [
                'route' => '/prepare-update',
                'methods' => [
                    [
                        'method' => 'POST',
                        'class' => \WPUmbrella\Controller\PrepareUpdate::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                    [
                        'method' => 'GET',
                        'class' => \WPUmbrella\Controller\PrepareUpdate::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/update-plugins' => [
                'route' => '/update-plugins',
                'hook' => 'wp_loaded',
                'priority' => WP_UMBRELLA_MAX_PRIORITY_HOOK,
                'methods' => [
                    [
                        'method' => 'POST',
                        'class' => \WPUmbrella\Controller\Plugin\UpdateMultiple::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/update-plugin' => [
                'route' => '/update-plugin',
                'hook' => 'wp_loaded',
                'priority' => WP_UMBRELLA_MAX_PRIORITY_HOOK,
                'methods' => [
                    [
                        'method' => 'POST',
                        'class' => \WPUmbrella\Controller\Plugin\Update::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/plugin-directory-exist' => [
                'route' => '/plugin-directory-exist',
                'methods' => [
                    [
                        'method' => 'GET',
                        'class' => \WPUmbrella\Controller\Plugin\DirectoryExist::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/theme-directory-exist' => [
                'route' => '/theme-directory-exist',
                'methods' => [
                    [
                        'method' => 'GET',
                        'class' => \WPUmbrella\Controller\Theme\ThemeDirectoryExist::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/restore-from-safe-backup' => [
                'route' => '/restore-from-safe-backup',
                'methods' => [
                    [
                        'method' => 'GET',
                        'class' => \WPUmbrella\Controller\Plugin\MoveOldPlugin::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/restore-theme-from-safe-backup' => [
                'route' => '/restore-theme-from-safe-backup',
                'methods' => [
                    [
                        'method' => 'GET',
                        'class' => \WPUmbrella\Controller\Theme\MoveOldTheme::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/plugin-upgrade-database' => [
                'route' => '/plugin-upgrade-database',
                'hook' => 'wp_loaded',
                'priority' => WP_UMBRELLA_MAX_PRIORITY_HOOK,
                'methods' => [
                    [
                        'method' => 'POST',
                        'class' => \WPUmbrella\Controller\Plugin\PluginUpgradeDatabase::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/delete-plugin' => [
                'route' => '/delete-plugin',
                'methods' => [
                    [
                        // Thanks some hostings
                        'method' => 'GET',
                        'class' => \WPUmbrella\Controller\Plugin\Delete::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                    [
                        'method' => 'DELETE',
                        'class' => \WPUmbrella\Controller\Plugin\Delete::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/install-plugin' => [
                'route' => '/install-plugin',
                'hook' => 'wp_loaded',
                'priority' => WP_UMBRELLA_MAX_PRIORITY_HOOK,
                'methods' => [
                    [
                        'method' => 'POST',
                        'class' => \WPUmbrella\Controller\Plugin\Install::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/activate-plugin' => [
                'route' => '/activate-plugin',
                'hook' => 'wp_loaded',
                'priority' => WP_UMBRELLA_MAX_PRIORITY_HOOK,
                'methods' => [
                    [
                        'method' => 'POST',
                        'class' => \WPUmbrella\Controller\Plugin\Activate::class,
                        'options' => [
                            'prevent_active' => false,
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/deactivate-plugin' => [
                'route' => '/deactivate-plugin',
                'methods' => [
                    [
                        'method' => 'POST',
                        'class' => \WPUmbrella\Controller\Plugin\Deactivate::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/rollback-plugin' => [
                'route' => '/rollback-plugin',
                'methods' => [
                    [
                        'method' => 'POST',
                        'class' => \WPUmbrella\Controller\Plugin\Rollback::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/themes' => [
                'route' => '/themes',
                'methods' => [
                    [
                        'method' => 'GET',
                        'class' => \WPUmbrella\Controller\Theme\Data::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                    [
                        'method' => 'DELETE',
                        'class' => \WPUmbrella\Controller\Theme\Delete::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ]
                ]
            ],
            '/v1/themes/single' => [
                'route' => '/themes/single',
                'methods' => [
                    [
                        'method' => 'GET',
                        'class' => \WPUmbrella\Controller\Theme\DataSingle::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/install-theme' => [
                'route' => '/install-theme',
                'hook' => 'wp_loaded',
                'priority' => WP_UMBRELLA_MAX_PRIORITY_HOOK,
                'methods' => [
                    [
                        'method' => 'POST',
                        'class' => \WPUmbrella\Controller\Theme\Install::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/delete-theme' => [
                'route' => '/delete-theme',
                'methods' => [
                    [
                        // Thanks some hostings
                        'method' => 'GET',
                        'class' => \WPUmbrella\Controller\Theme\Delete::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ]
                ]
            ],
            '/v1/snapshot' => [
                'route' => '/snapshot',
                'methods' => [
                    [
                        'method' => 'GET',
                        'class' => \WPUmbrella\Controller\Snapshot::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/system-report' => [
                'route' => '/system-report',
                'methods' => [
                    [
                        'method' => 'GET',
                        'class' => \WPUmbrella\Controller\SystemReport::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/update-theme' => [
                'route' => '/update-theme',
                'methods' => [
                    [
                        'method' => 'POST',
                        'class' => \WPUmbrella\Controller\Theme\Update::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/informations' => [
                'route' => '/informations',
                'methods' => [
                    [
                        'method' => 'GET',
                        'class' => \WPUmbrella\Controller\UmbrellaInformations::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/scan' => [
                'route' => '/scan',
                'methods' => [
                    [
                        'method' => 'GET',
                        'class' => \WPUmbrella\Controller\Scan::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/directories' => [
                'route' => '/directories',
                'methods' => [
                    [
                        'method' => 'GET',
                        'class' => \WPUmbrella\Controller\Directories::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/tables' => [
                'route' => '/tables',
                'methods' => [
                    [
                        'method' => 'GET',
                        'class' => \WPUmbrella\Controller\Tables::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/wordpress-data' => [
                'route' => '/wordpress-data',
                'methods' => [
                    [
                        'method' => 'GET',
                        'class' => \WPUmbrella\Controller\WordPressInfo::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/wordpress-sizes' => [
                'route' => '/wordpress-sizes',
                'methods' => [
                    [
                        'method' => 'GET',
                        'class' => \WPUmbrella\Controller\WordPressSize::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/users' => [
                'route' => '/users',
                'methods' => [
                    [
                        'method' => 'GET',
                        'class' => \WPUmbrella\Controller\User\Data::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/users/sync' => [
                'route' => '/users/sync',
                'methods' => [
                    [
                        'method' => 'GET',
                        'class' => \WPUmbrella\Controller\User\Sync::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/users/suspend' => [
                'route' => '/users/suspend',
                'methods' => [
                    [
                        'method' => 'POST',
                        'class' => \WPUmbrella\Controller\User\Suspend::class,
                        'options' => [
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/users/create' => [
                'route' => '/users/create',
                'methods' => [
                    [
                        'method' => 'POST',
                        'class' => \WPUmbrella\Controller\User\Create::class,
                        'options' => [
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/users/delete' => [
                'route' => '/users/delete',
                'methods' => [
                    [
                        'method' => 'POST',
                        'class' => \WPUmbrella\Controller\User\Delete::class,
                        'options' => [
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/backups/scan' => [
                'route' => '/backups/scan',
                'methods' => [

                    [
                        'method' => 'GET',
                        'class' => \WPUmbrella\Controller\Backup\Scan::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN
                        ]
                    ],

                ]
            ],

            '/v1/clear-cache' => [
                'route' => '/clear-cache',
                'methods' => [
                    [
                        'method' => 'POST',
                        'class' => \WPUmbrella\Controller\ClearCache::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],

            '/v1/cores' => [
                'route' => '/cores',
                'methods' => [
                    [
                        'method' => 'GET',
                        'class' => \WPUmbrella\Controller\Core\Data::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/update-core' => [
                'route' => '/update-core',
                'methods' => [
                    [
                        'method' => 'POST',
                        'class' => \WPUmbrella\Controller\Core\Update::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/core-upgrade-database' => [
                'route' => '/core-upgrade-database',
                'methods' => [
                    [
                        'method' => 'POST',
                        'class' => \WPUmbrella\Controller\Core\UpgradeDatabase::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/update-translations' => [
                'route' => '/update-translations',
                'methods' => [
                    [
                        'method' => 'POST',
                        'class' => \WPUmbrella\Controller\Translation\Update::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/restores/data' => [
                'route' => '/restores/data',
                'methods' => [
                    [
                        'method' => 'GET',
                        'class' => \WPUmbrella\Controller\Restore\V2\GetData::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN
                        ]
                    ]
                ]
            ],
            '/v1/maintenance' => [
                'route' => '/maintenance',
                'methods' => [
                    [
                        'method' => 'POST',
                        'class' => \WPUmbrella\Controller\MaintenanceMode::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                    [
                        'method' => 'DELETE',
                        'class' => \WPUmbrella\Controller\MaintenanceMode::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ]
                ]
            ],
            '/v1/delete-maintenance' => [
                'route' => '/delete-maintenance',
                'methods' => [
                    [
                        // Thanks some hostings
                        'method' => 'GET',
                        'class' => \WPUmbrella\Controller\MaintenanceMode::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ]
                ]
            ],
            '/v1/options/project' => [
                'route' => '/options/project',
                'methods' => [
                    [
                        'method' => 'PUT',
                        'class' => \WPUmbrella\Controller\Options\OptionProjectId::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ]
                ]
            ],
            '/v1/receive-signing-key' => [
                'route' => '/receive-signing-key',
                'methods' => [
                    [
                        'method' => 'POST',
                        'class' => \WPUmbrella\Controller\Options\ReceiveSigningKey::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                    [
                        'method' => 'GET',
                        'class' => \WPUmbrella\Controller\Options\ReceiveSigningKey::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ]
                ]
            ],
            '/v1/kill-legacy-communication' => [
                'route' => '/kill-legacy-communication',
                'methods' => [
                    [
                        'method' => 'POST',
                        'class' => \WPUmbrella\Controller\Options\KillLegacyCommunication::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SIGNATURE,
                        ]
                    ],
                    [
                        'method' => 'GET',
                        'class' => \WPUmbrella\Controller\Options\KillLegacyCommunication::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SIGNATURE,
                        ]
                    ],
                ]
            ],
            '/v1/self-uninstall' => [
                'route' => '/self-uninstall',
                'methods' => [
                    [
                        'method' => 'POST',
                        'class' => \WPUmbrella\Controller\Options\SelfUninstall::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SIGNATURE,
                        ]
                    ],
                ]
            ],
            '/v1/restore-router' => [
                'route' => '/restore-router',
                'methods' => [
                    [
                        'method' => 'POST',
                        'class' => \WPUmbrella\Controller\RestoreV5\RouterName::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SIGNATURE,
                        ]
                    ],
                ]
            ],
            '/v1/signature-self-test' => [
                'route' => '/signature-self-test',
                'methods' => [
                    [
                        'method' => 'POST',
                        'class' => \WPUmbrella\Controller\Options\SignatureSelfTest::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SIGNATURE,
                        ]
                    ],
                    [
                        'method' => 'GET',
                        'class' => \WPUmbrella\Controller\Options\SignatureSelfTest::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SIGNATURE,
                        ]
                    ],
                ]
            ],
            '/v1/login' => [
                'route' => '/login',
                'methods' => [
                    [
                        'method' => 'POST',
                        'class' => \WPUmbrella\Controller\Login::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ]
                ]
            ],
            '/v1/licenses' => [
                'route' => '/licenses',
                'methods' => [
                    [
                        'method' => 'GET',
                        'class' => \WPUmbrella\Controller\License\GetProPluginLicenses::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
        ];

        if (defined('WP_UMBRELLA_DEBUG') && WP_UMBRELLA_DEBUG) {
            $controllers = array_merge($controllers, self::getDevControllers());
        }

        return $controllers;
    }

    /**
     * @param string|null $action
     * @param string|null $method
     *
     * @return bool
     */
    public static function allowsInactivePlugin($action, $method)
    {
        $controllers = self::getControllers();
        if (!is_string($action) || !isset($controllers[$action]['methods'])) {
            return false;
        }

        foreach ($controllers[$action]['methods'] as $data) {
            if (
                $data['method'] === $method &&
                isset($data['options']['prevent_active']) &&
                $data['options']['prevent_active'] === false
            ) {
                return true;
            }
        }

        return false;
    }

    private static function getDevControllers()
    {
        require_once WP_UMBRELLA_DIR . '/tests/Dev/TestThemeRollback.php';
        require_once WP_UMBRELLA_DIR . '/tests/Dev/TestPluginRollback.php';

        return [
            '/v1/test-theme-rollback' => [
                'route' => '/test-theme-rollback',
                'methods' => [
                    [
                        'method' => 'POST',
                        'class' => \WPUmbrella\Tests\Dev\TestThemeRollback::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
            '/v1/test-plugin-rollback' => [
                'route' => '/test-plugin-rollback',
                'methods' => [
                    [
                        'method' => 'POST',
                        'class' => \WPUmbrella\Tests\Dev\TestPluginRollback::class,
                        'options' => [
                            'prevent_active' => true,
                            'permission' => Controller::PERMISSION_WITH_SECRET_TOKEN,
                        ]
                    ],
                ]
            ],
        ];
    }
}
