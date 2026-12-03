<?php
namespace WPUmbrella\Services\Forms;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Which captcha protects the Contact Form 7 forms of the site, and whether its
 * secret is alive. Only Turnstile can be checked, by asking Cloudflare to verify a
 * dummy token: the secret goes to Cloudflare from the site, never to WP Umbrella,
 * and it is not part of the answer. A reCAPTCHA or hCaptcha secret cannot be told
 * from a bad answer, so it stays "unknown".
 */
class FormTestCaptchaCheck
{
    const TURNSTILE_VERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    public function check()
    {
        if (class_exists('WPCF7_Turnstile')) {
            $turnstile = \WPCF7_Turnstile::get_instance();

            if ($turnstile->is_active()) {
                return ['provider' => 'turnstile', 'secret' => $this->checkTurnstileSecret($turnstile)];
            }
        }

        if (class_exists('WPCF7_RECAPTCHA') && \WPCF7_RECAPTCHA::get_instance()->is_active()) {
            return ['provider' => 'recaptcha', 'secret' => 'unknown'];
        }

        if ($this->isHCaptchaActive()) {
            return ['provider' => 'hcaptcha', 'secret' => 'unknown'];
        }

        return ['provider' => null, 'secret' => 'unknown'];
    }

    protected function checkTurnstileSecret($turnstile)
    {
        $response = wp_remote_post(self::TURNSTILE_VERIFY_URL, [
            'timeout' => 5,
            'body' => [
                'secret' => $turnstile->get_secret($turnstile->get_sitekey()),
                'response' => 'XXXX.DUMMY.TOKEN.XXXX',
            ],
        ]);

        if (is_wp_error($response) || (int) wp_remote_retrieve_response_code($response) >= 500) {
            return 'unknown';
        }

        $body = json_decode((string) wp_remote_retrieve_body($response), true);
        $codes = is_array($body) && isset($body['error-codes']) && is_array($body['error-codes']) ? $body['error-codes'] : null;

        if ($codes === null) {
            return 'unknown';
        }

        return in_array('invalid-input-secret', $codes, true) ? 'invalid' : 'valid';
    }

    protected function isHCaptchaActive()
    {
        if (!defined('HCAPTCHA_VERSION')) {
            return false;
        }

        $settings = get_option('hcaptcha_settings', []);

        return is_array($settings) && !empty($settings['contact_form_7_status']);
    }
}
