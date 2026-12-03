<?php
namespace WPUmbrella\Controller\Forms;

use WPUmbrella\Core\Models\AbstractController;

if (!defined('ABSPATH')) {
    exit;
}

class GetCheckout extends AbstractController
{
    public function executeGet($params)
    {
        try {
            return $this->returnResponse([
                'success' => true,
                'checkout' => wp_umbrella_get_service('CheckoutHealth')->get(),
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
