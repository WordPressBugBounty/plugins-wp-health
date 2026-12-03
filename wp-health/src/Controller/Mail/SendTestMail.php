<?php
namespace WPUmbrella\Controller\Mail;

use WPUmbrella\Core\Models\AbstractController;

if (!defined('ABSPATH')) {
    exit;
}

class SendTestMail extends AbstractController
{
    protected $lastError = null;

    public function executePost($params)
    {
        $to = isset($params['to']) && is_string($params['to']) ? sanitize_email($params['to']) : '';
        $reference = isset($params['reference']) && is_scalar($params['reference']) ? preg_replace('/[^A-Za-z0-9_-]/', '', (string) $params['reference']) : '';

        if (!is_email($to)) {
            return $this->returnResponse([
                'success' => false,
                'code' => 'invalid_recipient',
            ]);
        }

        add_action('wp_mail_failed', [$this, 'captureError']);

        $sent = wp_mail(
            $to,
            trim('WP Umbrella email test ' . $reference),
            "This email was sent by WP Umbrella to check that this site can send emails.\n\nSite: " . home_url() . ($reference !== '' ? "\nReference: " . $reference : '')
        );

        remove_action('wp_mail_failed', [$this, 'captureError']);

        return $this->returnResponse([
            'success' => (bool) $sent,
            'error' => $sent ? null : wp_umbrella_get_service('MailErrorFormatter')->format($this->lastError),
            'gateway' => wp_umbrella_get_service('MailGateway')->detect(),
        ]);
    }

    public function captureError($error)
    {
        if (is_wp_error($error)) {
            $this->lastError = $error->get_error_message();
        }
    }
}
