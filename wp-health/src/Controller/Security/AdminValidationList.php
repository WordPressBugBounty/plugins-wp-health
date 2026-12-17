<?php
namespace WPUmbrella\Controller\Security;

use WPUmbrella\Core\Models\AbstractController;

if (!defined('ABSPATH')) {
    exit;
}

class AdminValidationList extends AbstractController
{
    public function executeGet($params)
    {
        $validation = wp_umbrella_get_service('AdminValidation');

        return $this->returnResponse([
            'enabled' => $validation->isEnabled(),
            'pending' => $validation->getPendingUsers(),
        ]);
    }
}
