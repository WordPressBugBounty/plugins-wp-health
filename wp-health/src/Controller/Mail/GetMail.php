<?php
namespace WPUmbrella\Controller\Mail;

use WPUmbrella\Core\Models\AbstractController;

if (!defined('ABSPATH')) {
    exit;
}

class GetMail extends AbstractController
{
    public function executeGet($params)
    {
        try {
            return $this->returnResponse([
                'success' => true,
                'gateway' => wp_umbrella_get_service('MailGateway')->detect(),
                'health' => wp_umbrella_get_service('MailHealth')->get(),
                'forms' => (object) wp_umbrella_get_service('FormMailStats')->all(),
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
