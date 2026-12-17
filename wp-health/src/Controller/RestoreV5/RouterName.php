<?php
namespace WPUmbrella\Controller\RestoreV5;

use WPUmbrella\Core\Models\AbstractController;
use WPUmbrella\Services\RestoreV5\RootRouter;
use WPUmbrella\Services\RestoreV5\RunnerKeyFile;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Manages the root router on demand: status reads it, ensure puts key.json and the router back in place, rotate
 * renames it, disable removes it and keeps it off, enable lets it back and puts it in place. Every answer carries
 * the router name, null when there is none, and the report of what is on disk.
 */
class RouterName extends AbstractController
{
    const ACTIONS = ['status', 'ensure', 'rotate', 'disable', 'enable'];

    public function executePost($params)
    {
        $action = isset($params['action']) ? $params['action'] : 'ensure';

        if (!is_string($action) || !in_array($action, self::ACTIONS, true)) {
            return $this->returnResponse([
                'ok' => false,
                'code' => 'INVALID_ACTION',
            ], 400);
        }

        if ($action !== 'status' && is_multisite() && !is_main_site()) {
            return $this->returnResponse([
                'ok' => false,
                'code' => 'NETWORK_SUBSITE',
            ], 400);
        }

        $router = wp_umbrella_get_service('RootRouter');

        if ($action === 'status') {
            return $this->answer($action, $router, $router->current());
        }

        $keyed = wp_umbrella_get_service('RunnerKeyFile')->syncFromOptions();

        switch ($action) {
            case 'rotate':
                $allowed = $keyed && RunnerKeyFile::enabled() && !$router::disabled();
                $name = $allowed ? $router->rotate() : $router->sync($keyed);
                break;
            case 'disable':
                $router->setDisabled(true);
                $name = $router->sync($keyed);
                break;
            case 'enable':
                $router->setDisabled(false);
                $name = $router->sync($keyed);
                break;
            default:
                $name = $router->sync($keyed);
        }

        return $this->answer($action, $router, $name);
    }

    /**
     * @param string $action
     * @param RootRouter $router
     * @param string|null $name
     */
    protected function answer($action, $router, $name)
    {
        return $this->returnResponse([
            'ok' => true,
            'done' => true,
            'data' => [
                'action' => $action,
                'router' => $name,
                'report' => $router->report(),
            ],
        ]);
    }
}
