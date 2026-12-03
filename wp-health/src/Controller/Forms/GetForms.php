<?php
namespace WPUmbrella\Controller\Forms;

use WPUmbrella\Core\Models\AbstractController;
use WPUmbrella\Services\Forms\Definitions\FormDefinitionValidator;

if (!defined('ABSPATH')) {
    exit;
}

class GetForms extends AbstractController
{
    public function executeGet($params)
    {
        try {
            $inventory = wp_umbrella_get_service('FormsInventory');
            $forms = $inventory->getForms();
            wp_umbrella_get_service('FormMailStats')->prune($forms, $inventory->getInventoried(), $inventory->getKeptCounters());

            return $this->returnResponse([
                'success' => true,
                'forms' => $forms,
                'definitions' => array_merge(
                    wp_umbrella_get_service('FormDefinitionStore')->getStatus(),
                    [
                        'unavailable' => $inventory->getUnavailable(),
                        'inventoried' => $inventory->getInventoried(),
                        'schemas' => FormDefinitionValidator::SCHEMAS,
                    ]
                ),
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
