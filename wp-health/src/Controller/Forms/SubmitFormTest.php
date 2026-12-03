<?php
namespace WPUmbrella\Controller\Forms;

use WPUmbrella\Core\Models\AbstractController;
use WPUmbrella\Services\Forms\Adapters\ContactForm7;
use WPUmbrella\Services\Forms\FormTestTokens;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Submits a prepared form from the server, when the browser cannot fill it.
 */
class SubmitFormTest extends AbstractController
{
    const REASON_SERVER_RUN_UNSUPPORTED = 'server_run_unsupported';

    public function executePost($params)
    {
        $integration = isset($params['integration']) && is_string($params['integration']) ? $params['integration'] : '';
        $id = isset($params['id']) && is_scalar($params['id']) ? (string) $params['id'] : '';
        $reference = isset($params['reference']) && is_string($params['reference']) ? $params['reference'] : '';
        $pageId = isset($params['pageId']) && is_scalar($params['pageId']) && ctype_digit((string) $params['pageId']) ? (int) $params['pageId'] : 0;

        if ($id === '' || !ctype_digit($id) || (int) $id < 1) {
            return $this->returnResponse([
                'success' => false,
                'code' => 'missing_parameters',
                'message' => 'The id parameter must be a positive integer',
            ], 400);
        }

        if ($integration !== ContactForm7::INTEGRATION && !wp_umbrella_get_service('FormLookup')->isSupported($integration)) {
            return $this->returnResponse([
                'success' => false,
                'code' => 'unknown_integration',
                'message' => 'Unsupported integration',
            ], 400);
        }

        if (!preg_match(FormTestTokens::REFERENCE_PATTERN, $reference)) {
            return $this->invalidReference();
        }

        try {
            if ($integration !== ContactForm7::INTEGRATION) {
                return $this->returnResponse([
                    'success' => true,
                    'status' => 'not_testable',
                    'reason' => PrepareFormTest::REASON_INTEGRATION_UNSUPPORTED,
                ]);
            }

            return $this->run((int) $id, $reference, $pageId);
        } catch (\Exception $e) {
            return $this->returnResponse([
                'success' => false,
                'code' => 'unknown_error',
                'message' => $e->getMessage(),
            ]);
        }
    }

    protected function run($id, $reference, $pageId)
    {
        $form = function_exists('wpcf7_contact_form') ? wpcf7_contact_form($id) : null;

        if (!is_object($form)) {
            return $this->returnResponse([
                'success' => false,
                'code' => 'form_not_found',
                'message' => 'The form does not exist',
            ], 404);
        }

        $tokens = wp_umbrella_get_service('FormTestTokens');
        $prepared = $tokens->findPrepared($reference, ContactForm7::INTEGRATION, $id);
        $inbound = $prepared === null ? 'test+' . $reference . '@invalid.invalid' : $prepared['inbound'];
        $plan = wp_umbrella_get_service('FormTestFieldPlan')->build($form, $inbound, $reference);

        if ($plan['reason'] !== null || !$plan['serverRun']) {
            return $this->returnResponse([
                'success' => true,
                'status' => 'not_testable',
                'reason' => $plan['reason'] !== null ? $plan['reason'] : self::REASON_SERVER_RUN_UNSUPPORTED,
            ]);
        }

        if ($prepared === null || !$tokens->claimServerRun($reference, ContactForm7::INTEGRATION, $id)) {
            return $this->invalidReference();
        }

        $result = wp_umbrella_get_service('FormTestServerRun')->run(
            $form,
            $plan,
            $reference,
            $prepared['inbound'],
            $pageId,
            wp_umbrella_get_service('FormTestMode')
        );

        return $this->returnResponse(array_merge(['success' => true], $result));
    }

    protected function invalidReference()
    {
        return $this->returnResponse([
            'success' => false,
            'code' => 'invalid_reference',
            'message' => 'No prepared test for this reference, or it already ran',
        ], 403);
    }
}
