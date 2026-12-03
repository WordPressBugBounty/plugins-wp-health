<?php
namespace WPUmbrella\Controller\Forms;

use WPUmbrella\Core\Models\AbstractController;
use WPUmbrella\Services\Forms\FormsInventory;

if (!defined('ABSPATH')) {
    exit;
}

class GetFormLookup extends AbstractController
{
    public function executeGet($params)
    {
        $integration = isset($params['integration']) && is_string($params['integration']) ? $params['integration'] : '';
        $id = isset($params['id']) && is_scalar($params['id']) ? (string) $params['id'] : '';
        $lookup = wp_umbrella_get_service('FormLookup');

        $isKey = preg_match(FormsInventory::ELEMENTOR_KEY_PATTERN, $id) === 1;

        if ($id === '' || (!$isKey && (!ctype_digit($id) || (int) $id < 1))) {
            return $this->returnResponse([
                'success' => false,
                'code' => 'missing_parameters',
                'message' => 'The id parameter must be a positive integer or a post_id:element_id key',
            ], 400);
        }

        if (!$lookup->isSupported($integration)) {
            return $this->returnResponse([
                'success' => false,
                'code' => 'unknown_integration',
                'message' => 'Unsupported integration',
            ], 400);
        }

        try {
            $result = $lookup->find($integration, $isKey ? $id : (int) $id);

            return $this->returnResponse([
                'success' => true,
                'formExists' => $result['formExists'],
                'pages' => $result['pages'],
            ]);
        } catch (\Exception $e) {
            return $this->returnResponse([
                'success' => false,
                'code' => 'unknown_error',
                'message' => $e->getMessage(),
            ]);
        }
    }
}
