<?php
namespace WPUmbrella\Controller\Forms;

use WPUmbrella\Core\Models\AbstractController;
use WPUmbrella\Services\Forms\Adapters\ContactForm7;
use WPUmbrella\Services\Forms\FormTestTokens;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Plans a form journey test: what to type in each field, who else listens to the
 * submission, the captcha, and a single-use token that puts the next submission
 * of the form in test mode.
 *
 * With `mode: "generic"`, any form whose definition carries a `testMode`: the
 * form key is the one the definitions resolve a submission to, and the browser
 * reads the fields and the captcha from the page.
 */
class PrepareFormTest extends AbstractController
{
    const REASON_INTEGRATION_UNSUPPORTED = 'integration_unsupported';

    const MODE_GENERIC = 'generic';

    /** The domain of the inbound addresses; WP_UMBRELLA_FORM_TEST_INBOUND_DOMAIN replaces it. */
    const INBOUND_DOMAIN = 'mailcheck.wp-umbrella.com';

    const DOMAIN_PATTERN = '/^[a-z0-9](?:[a-z0-9-]{0,62}\.)+[a-z]{2,63}$/D';

    public function executePost($params)
    {
        $integration = isset($params['integration']) && is_string($params['integration']) ? $params['integration'] : '';
        $id = isset($params['id']) && is_scalar($params['id']) ? (string) $params['id'] : '';
        $reference = isset($params['reference']) && is_string($params['reference']) ? $params['reference'] : '';
        $inbound = isset($params['inboundAddress']) && is_string($params['inboundAddress']) ? $params['inboundAddress'] : '';

        if (isset($params['mode'])) {
            if ($params['mode'] !== self::MODE_GENERIC) {
                return $this->returnResponse([
                    'success' => false,
                    'code' => 'invalid_mode',
                    'message' => 'The mode parameter must be "generic" when given',
                ], 400);
            }

            return $this->prepareGenericRequest($integration, $id, $reference, $inbound);
        }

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

        if (!$this->isValidReference($reference, $inbound)) {
            return $this->invalidReference();
        }

        try {
            if ($integration !== ContactForm7::INTEGRATION) {
                return $this->prepareUnsupported($integration, (int) $id);
            }

            return $this->prepareContactForm7((int) $id, $reference, $inbound);
        } catch (\Exception $e) {
            return $this->returnResponse([
                'success' => false,
                'code' => 'unknown_error',
                'message' => $e->getMessage(),
            ]);
        }
    }

    protected function prepareGenericRequest($integration, $key, $reference, $inbound)
    {
        if (!preg_match(FormTestTokens::FORM_KEY_PATTERN, $key)) {
            return $this->returnResponse([
                'success' => false,
                'code' => 'missing_parameters',
                'message' => 'The id parameter must be a form key',
            ], 400);
        }

        if (!$this->isValidReference($reference, $inbound)) {
            return $this->invalidReference();
        }

        try {
            return $this->prepareGeneric($integration, $key, $reference, $inbound);
        } catch (\Exception $e) {
            return $this->returnResponse([
                'success' => false,
                'code' => 'unknown_error',
                'message' => $e->getMessage(),
            ]);
        }
    }

    /**
     * The definition the gate resolves the submissions of the integration with:
     * the first accepted one of an active plugin.
     */
    protected function prepareGeneric($integration, $key, $reference, $inbound)
    {
        $store = wp_umbrella_get_service('FormDefinitionStore');
        $definition = null;

        foreach ($store->getDefinitions() as $candidate) {
            if ($candidate['integration'] === $integration && $store->isActive($candidate)) {
                $definition = $candidate;
                break;
            }
        }

        if ($definition === null) {
            if (wp_umbrella_get_service('FormLookup')->isSupported($integration)) {
                return $this->formNotFound();
            }

            return $this->returnResponse([
                'success' => false,
                'code' => 'unknown_integration',
                'message' => 'Unsupported integration',
            ], 400);
        }

        $inventory = isset($definition['inventory']) && is_array($definition['inventory']) ? $definition['inventory'] : null;
        $inventories = wp_umbrella_get_service('FormsInventory');

        if ($inventory !== null && !$this->formExists($inventories, $inventory, $key)) {
            return $this->formNotFound();
        }

        $testMode = isset($definition['testMode']) && is_array($definition['testMode']) ? $definition['testMode'] : null;
        $token = $testMode === null ? null : wp_umbrella_get_service('FormTestTokens')->mint($integration, $key, $reference, $inbound, null, FormTestTokens::MODE_GENERIC);

        return $this->returnResponse([
            'success' => true,
            'mode' => self::MODE_GENERIC,
            'testable' => $testMode !== null,
            'reason' => $testMode === null ? self::REASON_INTEGRATION_UNSUPPORTED : null,
            'reasonDetail' => $testMode === null ? $integration : null,
            'formId' => $key,
            'reference' => $reference,
            'inboundAddress' => $inbound,
            'integrations' => $testMode === null ? [] : $this->findGenericIntegrations($definition, $testMode),
            'mail' => ['expectedEmails' => $testMode === null || $inventory === null ? null : $inventories->countNotifications($inventory, $key)],
            'token' => $token === null ? null : $token['token'],
            'tokenExpiresAt' => $token === null ? null : gmdate('c', $token['expiresAt']),
        ]);
    }

    protected function formExists($inventories, array $inventory, $key)
    {
        $formId = $inventories->toFormId($key);

        if ($formId === null || (string) $formId !== $key || ($inventory['source'] === 'postType' && !is_int($formId))) {
            return false;
        }

        return $inventories->findForm($inventory, $formId) !== null;
    }

    /**
     * The plugins owning callbacks on the hooks a submission of the form runs,
     * other than the form plugin itself.
     *
     * @return string[]
     */
    protected function findGenericIntegrations(array $definition, array $testMode)
    {
        $submission = isset($definition['submission']) && is_array($definition['submission']) ? $definition['submission'] : [];
        $hooks = [];

        foreach (isset($submission['mailHooks']) && is_array($submission['mailHooks']) ? $submission['mailHooks'] : [] as $mailHook) {
            if (is_string($mailHook)) {
                $hooks[] = $mailHook;
            } elseif (is_array($mailHook) && isset($mailHook['hook']) && is_string($mailHook['hook'])) {
                $hooks[] = $mailHook['hook'];
            }
        }

        foreach ([isset($submission['asyncActions']) ? $submission['asyncActions'] : [], isset($testMode['integrationHooks']) ? $testMode['integrationHooks'] : []] as $list) {
            foreach (is_array($list) ? $list : [] as $hook) {
                if (is_string($hook)) {
                    $hooks[] = $hook;
                }
            }
        }

        $targets = [];

        foreach (isset($definition['targets']) && is_array($definition['targets']) ? $definition['targets'] : [] as $target) {
            if (isset($target['plugin']) && is_string($target['plugin'])) {
                $targets[] = explode('/', $target['plugin'])[0];
            }

            if (isset($target['theme']) && is_string($target['theme'])) {
                $targets[] = 'theme:' . $target['theme'];
            }
        }

        return wp_umbrella_get_service('FormTestIntegrations')->getOwnersOn($hooks, $targets);
    }

    protected function isValidReference($reference, $inbound)
    {
        if (!is_string($reference) || !is_string($inbound) || !preg_match(FormTestTokens::REFERENCE_PATTERN, $reference)) {
            return false;
        }

        $domain = $this->getInboundDomain();

        return $domain !== null && strtolower($inbound) === 'test+' . $reference . '@' . $domain;
    }

    /**
     * @return string|null
     */
    protected function getInboundDomain()
    {
        $domain = defined('WP_UMBRELLA_FORM_TEST_INBOUND_DOMAIN') ? WP_UMBRELLA_FORM_TEST_INBOUND_DOMAIN : self::INBOUND_DOMAIN;

        if (!is_string($domain) || !preg_match(self::DOMAIN_PATTERN, strtolower($domain))) {
            return null;
        }

        return strtolower($domain);
    }

    protected function invalidReference()
    {
        return $this->returnResponse([
            'success' => false,
            'code' => 'invalid_reference',
            'message' => 'The reference or the inbound address is not valid',
        ], 400);
    }

    protected function prepareContactForm7($id, $reference, $inbound)
    {
        $form = function_exists('wpcf7_contact_form') ? wpcf7_contact_form($id) : null;

        if (!is_object($form)) {
            return $this->formNotFound();
        }

        $plan = wp_umbrella_get_service('FormTestFieldPlan')->build($form, $inbound, $reference);
        $testable = $plan['reason'] === null;
        $token = $testable ? wp_umbrella_get_service('FormTestTokens')->mint(ContactForm7::INTEGRATION, $id, $reference, $inbound) : null;

        return $this->returnResponse([
            'success' => true,
            'testable' => $testable,
            'reason' => $plan['reason'],
            'reasonDetail' => $plan['reasonDetail'],
            'plan' => ['fields' => $testable ? $plan['fields'] : []],
            'serverRun' => $testable && $plan['serverRun'],
            'integrations' => wp_umbrella_get_service('FormTestIntegrations')->getHookedIntegrations(),
            'captcha' => wp_umbrella_get_service('FormTestCaptchaCheck')->check(),
            'mail' => $this->describeMail($form),
            'token' => $token === null ? null : $token['token'],
            'tokenExpiresAt' => $token === null ? null : gmdate('c', $token['expiresAt']),
        ]);
    }

    /**
     * Only a Contact Form 7 form can be tested: any other form is reported as is.
     */
    protected function prepareUnsupported($integration, $id)
    {
        if (!wp_umbrella_get_service('FormLookup')->exists($integration, $id)) {
            return $this->formNotFound();
        }

        return $this->returnResponse([
            'success' => true,
            'testable' => false,
            'reason' => self::REASON_INTEGRATION_UNSUPPORTED,
            'reasonDetail' => $integration,
            'plan' => ['fields' => []],
            'serverRun' => false,
            'integrations' => [],
            'captcha' => ['provider' => null, 'secret' => 'unknown'],
            'mail' => ['expectedEmails' => 0, 'demoMode' => false, 'skipMail' => false],
            'token' => null,
            'tokenExpiresAt' => null,
        ]);
    }

    /**
     * How many emails the form sends when it works.
     */
    protected function describeMail($form)
    {
        $demoMode = method_exists($form, 'in_demo_mode') ? (bool) $form->in_demo_mode() : false;
        $skipMail = method_exists($form, 'is_true') ? (bool) $form->is_true('skip_mail') : false;
        $mail2 = $form->prop('mail_2');
        $expected = 0;

        if (!$demoMode && !$skipMail) {
            $expected = 1 + (is_array($mail2) && !empty($mail2['active']) ? 1 : 0);
        }

        return ['expectedEmails' => $expected, 'demoMode' => $demoMode, 'skipMail' => $skipMail];
    }

    protected function formNotFound()
    {
        return $this->returnResponse([
            'success' => false,
            'code' => 'form_not_found',
            'message' => 'The form does not exist',
        ], 404);
    }
}
