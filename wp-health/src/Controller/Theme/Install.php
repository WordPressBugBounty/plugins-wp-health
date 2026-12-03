<?php
namespace WPUmbrella\Controller\Theme;

use Exception;
use WPUmbrella\Core\Models\AbstractController;

if (!defined('ABSPATH')) {
    exit;
}

class Install extends AbstractController
{
    public function executePost($params)
    {
        $themeUri = isset($params['theme_uri']) && is_string($params['theme_uri']) ? $params['theme_uri'] : null;

        if (!$themeUri) {
            return $this->returnResponse(['code' => 'missing_parameters', 'message' => 'No theme'], 400);
        }

        define('WP_UMBRELLA_PROCESS_FROM_UMBRELLA', true);

        try {
            $data = wp_umbrella_get_service('ThemeInstall')->install($themeUri);

            if ($data['status'] === 'error') {
                return $this->returnResponse($data, 403);
            }

            return $this->returnResponse($data);
        } catch (Exception $e) {
            return $this->returnResponse([
                'code' => 'unknown_error',
                'message' => $e->getMessage()
            ]);
        }
    }
}
