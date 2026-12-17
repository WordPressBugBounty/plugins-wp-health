<?php
namespace WPUmbrella\Controller\Security;

use WPUmbrella\Core\Models\AbstractController;

if (!defined('ABSPATH')) {
    exit;
}

class RotateSalts extends AbstractController
{
    public function executePost($params)
    {
        if (!defined('WP_UMBRELLA_PROCESS_FROM_UMBRELLA')) {
            define('WP_UMBRELLA_PROCESS_FROM_UMBRELLA', true);
        }

        $result = wp_umbrella_get_service('SaltRotation')->rotate();

        if ($result['status'] === 'success') {
            return $this->returnResponse($result, 200);
        }

        return $this->returnResponse($result, $result['code'] === 'write_failed' ? 500 : 409);
    }
}
