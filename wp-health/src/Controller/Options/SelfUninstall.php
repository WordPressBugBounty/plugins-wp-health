<?php
namespace WPUmbrella\Controller\Options;

use WPUmbrella\Core\Models\AbstractController;
use WPUmbrella\Services\SelfUninstall as SelfUninstallService;

if (!defined('ABSPATH')) {
    exit;
}

class SelfUninstall extends AbstractController
{
    public function executePost($params)
    {
        $service = wp_umbrella_get_service('SelfUninstall');
        $check = $service->check(isset($params['project_id']) ? $params['project_id'] : null);

        if ($check['code'] !== SelfUninstallService::OK) {
            return $this->returnResponse(['code' => $check['code']], $check['status']);
        }

        $service->schedule();

        return $this->returnResponse(['code' => 'uninstall_scheduled'], 202);
    }
}
