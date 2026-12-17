<?php
namespace WPUmbrella\Controller\Forms;

use WPUmbrella\Core\Models\AbstractController;
use WPUmbrella\Services\Forms\Definitions\FormDefinitionValidator;

if (!defined('ABSPATH')) {
    exit;
}

class GetForms extends AbstractController
{
    const LOCK = 'wp_umbrella_forms_inventory_lock';

    const LOCK_TTL = 300;

    const CODE_RUNNING = 'forms_inventory_running';

    /**
     * One inventory at a time per site: a call made while another runs answers
     * at once, without forms, and the server keeps what it already has.
     */
    public function executeGet($params)
    {
        $lock = wp_umbrella_get_service('TransientLock');

        if (!$lock->acquire(self::LOCK, self::LOCK_TTL)) {
            return $this->returnResponse([
                'success' => false,
                'code' => self::CODE_RUNNING,
            ]);
        }

        try {
            return $this->listForms();
        } finally {
            $lock->release(self::LOCK);
        }
    }

    protected function listForms()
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
