<?php
namespace WPUmbrella\Controller\User;

use WPUmbrella\Core\Models\AbstractController;

if (!defined('ABSPATH')) {
    exit;
}

class Delete extends AbstractController
{
    public function executePost($params)
    {
        $userId = isset($params['user_id']) ? (int) $params['user_id'] : 0;
        $reassignTo = isset($params['reassign_to']) ? (int) $params['reassign_to'] : 0;

        if (!$userId || !$reassignTo) {
            return $this->returnResponse(['code' => 'missing_parameters', 'message' => 'No user_id or reassign_to'], 400);
        }

        $manageUser = \wp_umbrella_get_service('ManageUser');

        try {
            $data = $manageUser->delete($userId, $reassignTo);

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
