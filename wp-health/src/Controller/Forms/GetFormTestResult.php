<?php
namespace WPUmbrella\Controller\Forms;

use WPUmbrella\Core\Models\AbstractController;
use WPUmbrella\Services\Forms\FormTestTokens;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * What the plugin recorded while the browser submitted a form in test mode.
 */
class GetFormTestResult extends AbstractController
{
    public function executeGet($params)
    {
        $reference = isset($params['reference']) && is_string($params['reference']) ? $params['reference'] : '';

        if (!preg_match(FormTestTokens::REFERENCE_PATTERN, $reference)) {
            return $this->returnResponse([
                'success' => false,
                'code' => 'invalid_reference',
                'message' => 'The reference is not valid',
            ], 400);
        }

        $result = wp_umbrella_get_service('FormTestTokens')->getResult($reference);

        return $this->returnResponse([
            'success' => true,
            'found' => $result !== null,
            'result' => $result,
        ]);
    }
}
