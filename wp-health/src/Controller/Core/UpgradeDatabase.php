<?php
namespace WPUmbrella\Controller\Core;

use WPUmbrella\Core\Models\AbstractController;

if (!defined('ABSPATH')) {
    exit;
}

class UpgradeDatabase extends AbstractController
{
    public function executePost($params)
    {
        if (!defined('WP_UMBRELLA_PROCESS_FROM_UMBRELLA')) {
            define('WP_UMBRELLA_PROCESS_FROM_UMBRELLA', true);
        }

        try {
            $data = wp_umbrella_get_service('CoreDatabaseUpgrade')->upgrade();
        } catch (\Throwable $e) {
            return $this->returnResponse([
                'status' => 'error',
                'code' => 'unknown_error',
                'message' => $e->getMessage(),
            ]);
        }

        return $this->returnResponse($data);
    }
}
