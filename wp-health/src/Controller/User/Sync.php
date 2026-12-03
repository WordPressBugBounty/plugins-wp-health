<?php
namespace WPUmbrella\Controller\User;

use WPUmbrella\Core\Models\AbstractController;

if (!defined('ABSPATH')) {
    exit;
}

class Sync extends AbstractController
{
    const DEFAULT_NUMBER = 200;

    const MAX_NUMBER = 500;

    public function executeGet($params)
    {
        try {
            $offset = isset($params['offset']) ? max(0, (int) $params['offset']) : 0;
            $number = isset($params['number']) ? (int) $params['number'] : self::DEFAULT_NUMBER;
            if ($number <= 0) {
                $number = self::DEFAULT_NUMBER;
            }
            $number = min($number, self::MAX_NUMBER);
            $role = isset($params['role']) && is_string($params['role']) && $params['role'] !== '' ? $params['role'] : null;

            $data = wp_umbrella_get_service('UsersSyncProvider')->getPage($offset, $number, $role);

            return $this->returnResponse($data);
        } catch (\Exception $e) {
            return $this->returnResponse([
                'code' => 'unknown_error',
                'message' => $e->getMessage(),
            ], 500);
        }
    }
}
