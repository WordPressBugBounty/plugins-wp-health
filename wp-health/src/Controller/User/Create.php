<?php
namespace WPUmbrella\Controller\User;

use WPUmbrella\Core\Models\AbstractController;

if (!defined('ABSPATH')) {
    exit;
}

class Create extends AbstractController
{
    public function executePost($params)
    {
        $userLogin = isset($params['user_login']) ? (string) $params['user_login'] : '';
        $userEmail = isset($params['user_email']) ? (string) $params['user_email'] : '';
        $role = isset($params['role']) ? (string) $params['role'] : '';
        $firstName = isset($params['first_name']) ? sanitize_text_field((string) $params['first_name']) : '';
        $lastName = isset($params['last_name']) ? sanitize_text_field((string) $params['last_name']) : '';

        if (!defined('WP_UMBRELLA_PROCESS_FROM_UMBRELLA')) {
            define('WP_UMBRELLA_PROCESS_FROM_UMBRELLA', true);
        }

        $manageUser = \wp_umbrella_get_service('ManageUser');

        try {
            $data = $manageUser->create($userLogin, $userEmail, $role, $firstName, $lastName);

            if ($data['status'] === 'error') {
                return $this->returnResponse($data, 403);
            }

            return $this->returnResponse($data);
        } catch (\Exception $e) {
            return $this->returnResponse([
                'code' => 'unknown_error',
                'message' => $e->getMessage(),
            ], 500);
        }
    }
}
