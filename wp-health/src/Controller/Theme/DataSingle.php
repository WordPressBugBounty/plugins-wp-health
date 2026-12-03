<?php
namespace WPUmbrella\Controller\Theme;

use WPUmbrella\Core\Models\AbstractController;

if (!defined('ABSPATH')) {
    exit;
}

class DataSingle extends AbstractController
{
    const NONCE_ACTION = 'wp_umbrella_theme_data_single_admin_request';

    public static function getThemeDataByAjaxRouting()
    {
        $timestamp = isset($_POST['timestamp']) ? $_POST['timestamp'] : '';
        $signature = isset($_POST['signature']) ? $_POST['signature'] : '';
        $requested = isset($_POST['theme']) ? (string) wp_unslash($_POST['theme']) : '';

        $signed = wp_umbrella_verify_admin_request([
            'action' => self::NONCE_ACTION,
            'theme' => $requested,
            'timestamp' => (string) $timestamp,
        ], $signature, $timestamp);

        if (!$signed) {
            wp_send_json_error(
                [
                    'code' => 'invalid_params',
                    'message' => __('Required parameters are missing', 'wp-health'),
                ]
            );
        }

        wp_umbrella_get_service('RequestSettings')->setupAdminConstants();
        wp_umbrella_get_service('RequestSettings')->setupAdminUser();

        $nonce = isset($_POST['nonce']) ? $_POST['nonce'] : '';
        if (!$nonce || !wp_verify_nonce($nonce, self::NONCE_ACTION)) {
            wp_send_json_error(
                [
                    'code' => 'nonce_failed',
                    'message' => __('Admin request nonce check failed', 'wp-health'),
                ]
            );
        }

        wp_umbrella_get_service('RequestSettings')->preventWPEngine();

        if (empty($requested)) {
            wp_send_json_error(
                [
                    'code' => 'invalid_params',
                    'message' => __('Required parameters are missing', 'wp-health'),
                ]
            );
        }

        $theme = wp_umbrella_get_service('ThemesProvider')->getTheme($requested);

        wp_send_json($theme);
    }

    protected function sendAdminRequest($theme)
    {
        $nonce = wp_create_nonce(self::NONCE_ACTION);

        $timestamp = (string) time();
        $signature = wp_umbrella_sign_admin_request([
            'action' => self::NONCE_ACTION,
            'theme' => $theme,
            'timestamp' => $timestamp,
        ]);

        $args = [
            'timeout' => 45,
            'cookies' => [],
            'sslverify' => apply_filters('https_local_ssl_verify', false),
            'body' => [
                'action' => self::NONCE_ACTION,
                'nonce' => $nonce,
                'theme' => $theme,
                'timestamp' => $timestamp,
                'signature' => $signature,
            ],
        ];

        if (!empty($_COOKIE)) {
            foreach ($_COOKIE as $name => $value) {
                $args['cookies'][] = new \WP_Http_Cookie(compact('name', 'value'));
            }
        }

        $response = wp_remote_post(admin_url('admin-ajax.php'), $args);

        if (!is_wp_error($response) && wp_remote_retrieve_response_code($response) === 200) {
            try {
                $body = wp_remote_retrieve_body($response);
                return json_decode($body, true);
            } catch (\Exception $e) {
                return false;
            }
        }

        return false;
    }

    public function executeGet($params)
    {
        try {
            $theme = isset($params['theme']) ? $params['theme'] : null;

            if (!$theme) {
                return $this->returnResponse(['code' => 'missing_parameters', 'message' => 'No theme'], 400);
            }

            $response = $this->sendAdminRequest($theme);

            return $this->returnResponse([
                'success' => true,
                'data' => $response
            ]);
        } catch (\Exception $e) {
            return $this->returnResponse([
                'success' => false,
                'code' => 'unknown_error',
                'messsage' => $e->getMessage()
            ]);
        }
    }
}
