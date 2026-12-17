<?php
namespace WPUmbrella\Actions\RestoreV5;

use WPUmbrella\Core\Hooks\DeactivationHook;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The key file and the root router follow the plugin: removed at deactivation, written again
 * at activation by Admin\Option::activate through Option::setOptions. A network subsite leaves
 * them in place.
 */
class RunnerKeyLifecycle implements DeactivationHook
{
    public function deactivate()
    {
        if (is_multisite() && !is_main_site()) {
            return;
        }

        try {
            wp_umbrella_get_service('RunnerKeyFile')->remove();
            wp_umbrella_get_service('RootRouter')->remove();
        } catch (\Throwable $e) {
        }
    }
}
