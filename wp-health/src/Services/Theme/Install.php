<?php
namespace WPUmbrella\Services\Theme;

if (!defined('ABSPATH')) {
    exit;
}

use Exception;
use Theme_Upgrader;
use WP_Ajax_Upgrader_Skin;
use WP_Theme;

class Install
{
    const NAME_SERVICE = 'ThemeInstall';

    /**
     * Install a theme from a package URL. With $overwrite, a theme already
     * installed in the same directory is replaced, which updates it.
     */
    public function install($urlToInstall, $overwrite = true): array
    {
        $clearDestination = function ($options) use ($overwrite) {
            $options['clear_destination'] = $overwrite;
            return $options;
        };

        try {
            require_once ABSPATH . 'wp-admin/includes/theme.php';
            require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
            require_once ABSPATH . 'wp-admin/includes/file.php';

            $skin = new WP_Ajax_Upgrader_Skin();
            $upgrader = new Theme_Upgrader($skin);

            add_filter('upgrader_package_options', $clearDestination);

            $upgradeContext = wp_umbrella_get_service('UpgradeContext');
            $upgradeContext->begin();

            try {
                $result = $upgrader->install($urlToInstall);
            } finally {
                $upgradeContext->end();
                remove_filter('upgrader_package_options', $clearDestination);
            }

            if (is_wp_error($result)) {
                return [
                    'status' => 'error',
                    'code' => 'install_fail',
                    'message' => $result->get_error_message(),
                    'data' => [
                        'uri' => $urlToInstall,
                        'error_code' => $result->get_error_code(),
                    ]
                ];
            }

            if ($result !== true) {
                $skinErrors = $skin->get_errors();

                return [
                    'status' => 'error',
                    'code' => 'install_fail_may_not_exist',
                    'message' => $skinErrors->get_error_message(),
                    'data' => [
                        'uri' => $urlToInstall
                    ]
                ];
            }

            // Theme_Upgrader::theme_info() reads the directory WP just extracted.
            $theme = $upgrader->theme_info();

            if (!($theme instanceof WP_Theme) || !$theme->exists()) {
                return [
                    'status' => 'error',
                    'code' => 'install_fail_unknown_theme',
                    'message' => 'Install reported success but the theme could not be resolved',
                    'data' => [
                        'uri' => $urlToInstall
                    ]
                ];
            }

            delete_site_transient('update_themes');

            // A child theme uploaded without its parent lands on disk but WordPress cannot use it.
            $themeErrors = $theme->errors();
            if (is_wp_error($themeErrors)) {
                return [
                    'status' => 'error',
                    'code' => 'install_theme_broken',
                    'message' => $themeErrors->get_error_message(),
                    'data' => [
                        'uri' => $urlToInstall,
                        'stylesheet' => $theme->get_stylesheet(),
                        'template' => $theme->get_template(),
                        'error_code' => $themeErrors->get_error_code(),
                    ]
                ];
            }

            return [
                'status' => 'success',
                'code' => 'success',
                'data' => [
                    'stylesheet' => $theme->get_stylesheet(),
                    'template' => $theme->get_template(),
                    'theme_data' => [
                        'Name' => $theme->get('Name'),
                        'Version' => $theme->get('Version'),
                        'Author' => $theme->get('Author'),
                        'ThemeURI' => $theme->get('ThemeURI'),
                    ],
                    'is_active' => get_stylesheet() === $theme->get_stylesheet(),
                ]
            ];
        } catch (Exception $e) {
            return [
                'status' => 'error',
                'code' => 'install_fail',
                'message' => $e->getMessage(),
                'data' => [
                    'uri' => $urlToInstall
                ]
            ];
        }
    }
}
