<?php
namespace WPUmbrella\Services\Forms;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Submits a Contact Form 7 form from the server, for a form whose fields the
 * browser could not fill. The submission runs in test mode, so nothing is sent
 * to the site owner and no entry stays behind.
 */
class FormTestServerRun
{
    const USER_AGENT = 'WP Umbrella form test';

    const MAX_MESSAGE_LENGTH = 300;

    /**
     * @param \WPCF7_ContactForm $form
     * @param array $plan The result of FormTestFieldPlan::build().
     * @param int|null $pageId
     *
     * @return array The result recorded by the test mode, plus message and invalidFields.
     */
    public function run($form, array $plan, $reference, $inboundAddress, $pageId, FormTestMode $mode)
    {
        $pageId = (int) $pageId;
        $previousPost = $_POST;
        $previousAgent = isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : null;
        $previousUser = function_exists('get_current_user_id') ? get_current_user_id() : 0;

        $_POST = $this->buildPost($form, $plan, $pageId);
        $_SERVER['HTTP_USER_AGENT'] = self::USER_AGENT;
        wp_set_current_user(0);

        $result = [];

        $mode->enter($reference, $inboundAddress);

        try {
            $result = $form->submit();
            $outcome = $mode->finish();
        } finally {
            $mode->leave();
            $_POST = $previousPost;

            if ($previousAgent === null) {
                unset($_SERVER['HTTP_USER_AGENT']);
            } else {
                $_SERVER['HTTP_USER_AGENT'] = $previousAgent;
            }

            wp_set_current_user($previousUser);
        }

        $result = is_array($result) ? $result : [];
        $message = isset($result['message']) && is_scalar($result['message']) ? (string) $result['message'] : '';
        $invalid = isset($result['invalid_fields']) && is_array($result['invalid_fields']) ? $result['invalid_fields'] : [];

        $status = isset($result['status']) && in_array($result['status'], FormTestMode::CF7_STATUSES, true) ? $result['status'] : $outcome['status'];

        return array_merge($outcome, [
            'status' => $status,
            'message' => mb_substr($message, 0, self::MAX_MESSAGE_LENGTH, 'UTF-8'),
            'invalidFields' => array_slice(array_map('strval', array_keys($invalid)), 0, FormTestMode::MAX_REPORTED),
        ]);
    }

    protected function buildPost($form, array $plan, $pageId)
    {
        $post = [];

        foreach ($plan['fields'] as $field) {
            if (array_key_exists('value', $field)) {
                $post[$field['name']] = $field['value'];
            }
        }

        $post = array_merge($post, isset($plan['extraPost']) ? $plan['extraPost'] : []);

        return array_merge($post, [
            '_wpcf7' => (string) $form->id(),
            '_wpcf7_version' => defined('WPCF7_VERSION') ? WPCF7_VERSION : '',
            '_wpcf7_locale' => $form->locale(),
            '_wpcf7_unit_tag' => 'wpcf7-f' . $form->id() . '-p' . $pageId . '-o1',
            '_wpcf7_container_post' => (string) $pageId,
        ]);
    }
}
