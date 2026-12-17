<?php
namespace WPUmbrella\Controller\Security;

use WPUmbrella\Core\Models\AbstractController;

if (!defined('ABSPATH')) {
    exit;
}

abstract class AbstractAdminValidationDecision extends AbstractController
{
    const ERROR_STATUSES = [
        'missing_parameters' => 400,
        'user_not_found' => 404,
        'not_pending' => 409,
        'feature_disabled' => 409,
    ];

    /**
     * @param \WPUmbrella\Services\Security\AdminValidation $validation
     * @param int $userId
     *
     * @return array
     */
    abstract protected function decide($validation, $userId);

    public function executePost($params)
    {
        $userId = isset($params['user_id']) ? (int) $params['user_id'] : 0;

        $result = $userId > 0
            ? $this->decide(wp_umbrella_get_service('AdminValidation'), $userId)
            : ['status' => 'error', 'code' => 'missing_parameters'];

        return $this->returnResponse($result, $this->httpStatus($result));
    }

    /**
     * @param array $result
     *
     * @return int
     */
    protected function httpStatus($result)
    {
        if (isset($result['status']) && $result['status'] === 'success') {
            return 200;
        }

        $statuses = self::ERROR_STATUSES;

        return isset($result['code'], $statuses[$result['code']])
            ? $statuses[$result['code']]
            : 500;
    }
}
