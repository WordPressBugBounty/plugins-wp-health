<?php
namespace WPUmbrella\Actions;

use WPUmbrella\Core\Hooks\ExecuteHooks;
use WPUmbrella\Services\Forms\Adapters\ContactForm7;
use WPUmbrella\Services\Forms\FormTestTokens;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Entry point of the form journey test. On an ordinary request it only reads
 * the posted fields, a cookie and an autoloaded option; everything else lives
 * in services that load when a submission carries a test token, or when a
 * generic test of a form is pending.
 *
 * - Legacy: a Contact Form 7 submission with a legacy token (ADR-002).
 * - Generic: a submission resolved by the definitions whose definition has a
 *   `testMode`, with its token at the definition's locator, in the posted
 *   field or in the cookie (ADR-004). A token this site minted that can no
 *   longer be claimed (used, expired, another form) still sends every email
 *   to its inbound address and cleans what the request created, without the
 *   operations of the definition. Any other token changes nothing.
 * - Queued action: an Action Scheduler action queued by a generic test.
 */
class FormTestGate implements ExecuteHooks
{
    const TOKEN_FIELD = '_wpu_form_test';

    const TOKEN_COOKIE = 'wp-wpu-form-test';

    /** Autoloaded: the generic tests prepared and not claimed yet. */
    const PENDING_OPTION = 'wp_umbrella_form_journey_pending';

    /** Autoloaded: the queued actions of a test, by Action Scheduler id. */
    const ACTIONS_OPTION = 'wp_umbrella_form_journey_actions';

    const KIND_LEGACY = 'legacy';

    const KIND_GENERIC = 'generic';

    const KIND_ACTION = 'action';

    const KIND_REUSED = 'reused';

    protected $mode = null;

    protected $kind = null;

    protected $reference = '';

    protected $actionId = 0;

    public function hooks()
    {
        add_action('init', [$this, 'onInit'], 1);
        add_action('shutdown', [$this, 'onShutdown'], PHP_INT_MAX);

        if (!empty($this->readAutoloaded(self::ACTIONS_OPTION))) {
            add_action('action_scheduler_begin_execute', [$this, 'onActionBegin'], -999999, 1);
            add_action('action_scheduler_after_execute', [$this, 'onActionEnd'], PHP_INT_MAX, 1);
            add_action('action_scheduler_failed_execution', [$this, 'onActionEnd'], PHP_INT_MAX, 1);
        }
    }

    public function onInit()
    {
        if (!$this->mayBeATest()) {
            return;
        }

        $legacyShape = isset($_POST[self::TOKEN_FIELD], $_POST['_wpcf7']);

        if ($legacyShape && $this->enterLegacy()) {
            return;
        }

        if ($this->enterGeneric()) {
            return;
        }

        if ($legacyShape) {
            $token = is_string($_POST[self::TOKEN_FIELD]) ? $_POST[self::TOKEN_FIELD] : '';

            // A stale Contact Form 7 test this site minted must not reach the
            // owner's inbox; an unknown token leaves the submission alone.
            if (wp_umbrella_get_service('FormTestTokens')->isKnown($token)) {
                add_filter('wpcf7_skip_mail', '__return_true', PHP_INT_MAX);
            }
        }
    }

    public function storeResult()
    {
        if ($this->mode === null || $this->kind !== self::KIND_LEGACY || !$this->mode->isActive()) {
            return;
        }

        wp_umbrella_get_service('FormTestTokens')->storeResult($this->reference, $this->mode->finish());
    }

    /**
     * Ends a generic test first thing at shutdown, so the work that follows in
     * the same request (queued actions of visitors) sees the site as it is.
     */
    public function onEarlyShutdown()
    {
        if ($this->kind === self::KIND_GENERIC || $this->kind === self::KIND_REUSED) {
            $this->closeGeneric();
        }
    }

    public function onShutdown()
    {
        if ($this->mode === null) {
            return;
        }

        if ($this->kind === self::KIND_GENERIC || $this->kind === self::KIND_REUSED) {
            $this->closeGeneric();

            return;
        }

        if ($this->kind === self::KIND_ACTION) {
            $this->closeAction();

            return;
        }

        $this->storeResult();
        $this->mode->leave();
        $this->mode = null;
        $this->kind = null;
    }

    public function onLateCallbacks()
    {
        if ($this->kind === self::KIND_GENERIC && $this->mode !== null) {
            $this->mode->removeLateCallbacks();
        }
    }

    public function onActionBegin($actionId)
    {
        // An action of the test still open when another one starts did not end
        // through a hook we listen to: the next action must not run as a test.
        if ($this->kind === self::KIND_ACTION) {
            $this->closeAction();
        }

        if ($this->mode !== null || !is_numeric($actionId)) {
            return;
        }

        $binding = wp_umbrella_get_service('FormTestTokens')->findAction((int) $actionId);

        if ($binding === null) {
            return;
        }

        $this->kind = self::KIND_ACTION;
        $this->actionId = (int) $actionId;
        $this->reference = $binding['reference'];
        $this->mode = wp_umbrella_get_service('FormTestGenericMode');
        $this->mode->enter($binding['reference'], $binding['inbound'], []);
    }

    public function onActionEnd($actionId)
    {
        if ($this->kind === self::KIND_ACTION && is_numeric($actionId) && (int) $actionId === $this->actionId) {
            $this->closeAction();
        }
    }

    /**
     * Without the test field, the cookie or a pending generic test, the request
     * is no test.
     */
    protected function mayBeATest()
    {
        if (empty($_POST) || !is_array($_POST)) {
            return false;
        }

        if (isset($_POST[self::TOKEN_FIELD]) || isset($_COOKIE[self::TOKEN_COOKIE])) {
            return true;
        }

        $now = time();

        foreach ($this->readAutoloaded(self::PENDING_OPTION) as $entry) {
            if (is_array($entry) && isset($entry['expiresAt']) && $entry['expiresAt'] >= $now) {
                return true;
            }
        }

        return false;
    }

    protected function enterLegacy()
    {
        $token = is_string($_POST[self::TOKEN_FIELD]) ? $_POST[self::TOKEN_FIELD] : '';
        $formId = is_scalar($_POST['_wpcf7']) ? (int) $_POST['_wpcf7'] : 0;
        $binding = wp_umbrella_get_service('FormTestTokens')->claim($token, ContactForm7::INTEGRATION, $formId);

        if ($binding === null) {
            return false;
        }

        $this->kind = self::KIND_LEGACY;
        $this->reference = $binding['reference'];
        $this->mode = wp_umbrella_get_service('FormTestMode');
        $this->mode->enter($binding['reference'], $binding['inbound']);

        add_action('wpcf7_submit', [$this, 'storeResult'], PHP_INT_MAX, 0);

        return true;
    }

    protected function enterGeneric()
    {
        $requestPath = isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '/';
        $resolver = wp_umbrella_get_service('FormSubmissionResolver');
        $match = $resolver->match($_POST, $requestPath);

        if ($match === null || empty($match['definition']['testMode']) || !is_array($match['definition']['testMode'])) {
            return false;
        }

        $testMode = $match['definition']['testMode'];
        $formId = (string) $match['formId'];
        $tokens = wp_umbrella_get_service('FormTestTokens');
        $candidates = $this->findTokens($resolver, $testMode);

        if (empty($candidates)) {
            $tokens->markUntokened($match['integration'], $formId);

            return false;
        }

        $binding = null;

        foreach ($candidates as $token) {
            $binding = $tokens->claim($token, $match['integration'], $formId, null, FormTestTokens::MODE_GENERIC);

            if ($binding !== null) {
                break;
            }
        }

        if ($binding === null) {
            return $this->enterReused($tokens, $candidates, $testMode, $formId);
        }

        $this->kind = self::KIND_GENERIC;
        $this->reference = $binding['reference'];
        $this->mode = wp_umbrella_get_service('FormTestGenericMode');
        $this->mode->enter($binding['reference'], $binding['inbound'], $testMode, $formId);

        add_action('wp_loaded', [$this, 'onLateCallbacks'], -999999, 0);
        add_action('shutdown', [$this, 'onEarlyShutdown'], PHP_INT_MIN, 0);

        return true;
    }

    /**
     * A token this site minted that can no longer be claimed: the earlier
     * step of a multi-step form, a retry, or a late resubmission. Its emails
     * still go to the inbound address only and the entries it creates are
     * recorded, but nothing of the definition is removed or forced.
     */
    protected function enterReused($tokens, array $candidates, array $testMode, $formId)
    {
        $binding = null;

        foreach ($candidates as $token) {
            $binding = $tokens->findMinted($token);

            if ($binding !== null) {
                break;
            }
        }

        if ($binding === null) {
            return false;
        }

        $this->kind = self::KIND_REUSED;
        $this->reference = $binding['reference'];
        $this->mode = wp_umbrella_get_service('FormTestGenericMode');
        $this->mode->enter($binding['reference'], $binding['inbound'], isset($testMode['entryTables']) ? ['entryTables' => $testMode['entryTables']] : [], $formId);

        add_action('shutdown', [$this, 'onEarlyShutdown'], PHP_INT_MIN, 0);

        return true;
    }

    /**
     * The tokens the submission carries, in order: at the definition's locator,
     * in the posted field, in the cookie.
     *
     * @return string[]
     */
    protected function findTokens($resolver, array $testMode)
    {
        $candidates = [
            isset($testMode['token']) ? $resolver->readLocator($_POST, $testMode['token']) : null,
            isset($_POST[self::TOKEN_FIELD]) ? $_POST[self::TOKEN_FIELD] : null,
            isset($_COOKIE[self::TOKEN_COOKIE]) ? $_COOKIE[self::TOKEN_COOKIE] : null,
        ];
        $tokens = [];

        foreach ($candidates as $candidate) {
            if (is_string($candidate) && preg_match(FormTestTokens::TOKEN_PATTERN, $candidate) && !in_array($candidate, $tokens, true)) {
                $tokens[] = $candidate;
            }
        }

        return $tokens;
    }

    /**
     * An autoloaded option, read without a query when it does not exist.
     *
     * @return array
     */
    protected function readAutoloaded($name)
    {
        if (function_exists('wp_load_alloptions')) {
            $all = wp_load_alloptions();
            $value = isset($all[$name]) ? maybe_unserialize($all[$name]) : [];
        } else {
            $value = get_option($name, []);
        }

        return is_array($value) ? $value : [];
    }

    protected function closeGeneric()
    {
        $mode = $this->mode;
        $reused = $this->kind === self::KIND_REUSED;
        $this->mode = null;
        $this->kind = null;

        $result = $mode->finish();
        $mode->leave();

        if ($reused) {
            wp_umbrella_get_service('FormTestTokens')->mergeResult($this->reference, $result);

            return;
        }

        wp_umbrella_get_service('FormTestTokens')->storeResult($this->reference, $result);
    }

    protected function closeAction()
    {
        $mode = $this->mode;
        $actionId = $this->actionId;
        $this->mode = null;
        $this->kind = null;
        $this->actionId = 0;

        $result = $mode->finish();
        $mode->leave();

        $tokens = wp_umbrella_get_service('FormTestTokens');
        $tokens->storeActionMails($this->reference, $result['mails']);
        $tokens->unbindAction($actionId);
    }
}
