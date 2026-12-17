<?php
namespace WPUmbrella\Actions;

use WPUmbrella\Core\Hooks\ExecuteHooks;
use WPUmbrella\Services\Forms\Adapters\ContactForm7;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Follows every email WordPress sends, whatever the SMTP plugin: the health of
 * the mail gateway, and per form when the email belongs to a form submission.
 *
 * A form plugin that can send its notifications from a background request,
 * with no form field, declares the hooks it fires around each email in the
 * `submission.mailHooks` of its definition: its emails are attributed from
 * these hooks rather than from the submitted fields.
 *
 * A form plugin that sends them from an Action Scheduler action declares the
 * action in `submission.asyncActions`: the submission request notes the form
 * against each such action it schedules, and the emails sent while the action
 * runs are attributed to that form.
 *
 * A captcha rejection is read from the answer of the captcha provider itself,
 * whatever the form plugin: each of them asks the provider to verify the
 * visitor's token through the WordPress HTTP API, from the submission request
 * the definitions already recognise.
 */
class MailTracking implements ExecuteHooks
{
    const ASYNC_TRANSIENT_PREFIX = 'wp_umbrella_form_async_';

    const ASYNC_TRANSIENT_TTL = 7 * DAY_IN_SECONDS;

    /**
     * The token verification endpoints of the captcha providers, host => path.
     * Each answers a JSON object whose `success` is false for a refused token.
     */
    const CAPTCHA_VERIFY_ENDPOINTS = [
        'www.google.com' => '/recaptcha/api/siteverify',
        'google.com' => '/recaptcha/api/siteverify',
        'www.recaptcha.net' => '/recaptcha/api/siteverify',
        'recaptcha.net' => '/recaptcha/api/siteverify',
        'challenges.cloudflare.com' => '/turnstile/v0/siteverify',
        'hcaptcha.com' => '/siteverify',
        'api.hcaptcha.com' => '/siteverify',
        'api.friendlycaptcha.com' => '/api/v1/siteverify',
        'global.frcapi.com' => '/api/v2/captcha/siteverify',
        'eu.frcapi.com' => '/api/v2/captcha/siteverify',
    ];

    protected $lastError = null;

    protected $mailAttempted = false;

    protected $sendingHookedEmail = false;

    protected $inFormEmailHook = false;

    /**
     * @var array [integration => mailHooks] The integrations whose emails this request follows by their hooks
     */
    protected $mailHooks = [];

    protected $countedSubmissions = [];

    protected $countedFailedSubmissions = [];

    protected $countedSpamCaptcha = [];

    /**
     * @var array [integration:formId => ['integration' => string, 'formId' => int|string]] The forms whose captcha refused a token in this request
     */
    protected $captchaRejected = [];

    /**
     * @var array [integration:formId => true] The forms whose captcha accepted a token in this request
     */
    protected $captchaAccepted = [];

    /**
     * @var array [action hook => integration]
     */
    protected $asyncActions = [];

    protected $runningAction = null;

    /**
     * @var array|null ['integration' => string, 'formId' => string, 'submission' => string] The form of the running action
     */
    protected $asyncSource = null;

    protected $submissionToken = null;

    public function hooks()
    {
        add_action('wp_mail_succeeded', [$this, 'onMailSucceeded']);
        add_action('wp_mail_failed', [$this, 'onMailFailed']);
        add_filter('pre_wp_mail', [$this, 'onPreWpMail'], PHP_INT_MAX);
        add_filter('wpcf7_spam', [$this, 'onContactForm7Spam'], PHP_INT_MAX, 2);
        add_action('http_api_debug', [$this, 'onHttpResponse'], 10, 5);

        $store = wp_umbrella_get_service('FormDefinitionStore');
        $validator = wp_umbrella_get_service('FormDefinitionValidator');

        foreach ($store->getMailHooks() as $integration => $mailHooks) {
            if ($this->hasAllowedMailHooks($validator, $integration, $mailHooks)) {
                $this->hookFormEmails($integration, $mailHooks);
            }
        }

        $this->asyncActions = array_filter($store->getAsyncActions(), function ($integration, $action) use ($validator) {
            return $validator->isAllowedHook($integration, $action);
        }, ARRAY_FILTER_USE_BOTH);

        if (!empty($this->asyncActions)) {
            $this->hookAsyncActions();
        }
    }

    protected function hasAllowedMailHooks($validator, $integration, $mailHooks)
    {
        if (!is_array($mailHooks)) {
            return false;
        }

        foreach ([$mailHooks['start'] ?? null, $mailHooks['sent']['hook'] ?? null, $mailHooks['failed']['hook'] ?? null] as $hook) {
            if (!$validator->isAllowedHook($integration, $hook)) {
                return false;
            }
        }

        return true;
    }

    protected function hookAsyncActions()
    {
        add_action('action_scheduler_stored_action', [$this, 'onActionStored']);
        add_action('action_scheduler_begin_execute', [$this, 'onActionBegin']);
        add_action('action_scheduler_after_execute', [$this, 'onActionEnd']);
        add_action('action_scheduler_failed_execution', [$this, 'onActionEnd']);

        foreach (array_keys($this->asyncActions) as $action) {
            add_action($action, [$this, 'onAsyncAction'], 0, 1);
        }
    }

    /**
     * Notes the form of the submission against the action it schedules to
     * send its emails.
     */
    public function onActionStored($actionId)
    {
        $source = $this->resolveSource();

        if ($source === null || !in_array($source['integration'], $this->asyncActions, true) || $this->isWpUmbrellaSubmission() || !class_exists('ActionScheduler')) {
            return;
        }

        $action = \ActionScheduler::store()->fetch_action($actionId);
        $hook = is_object($action) && method_exists($action, 'get_hook') ? $action->get_hook() : null;

        if (!is_string($hook) || !isset($this->asyncActions[$hook]) || $this->asyncActions[$hook] !== $source['integration']) {
            return;
        }

        if ($this->submissionToken === null) {
            $this->submissionToken = wp_generate_uuid4();
        }

        set_transient(self::ASYNC_TRANSIENT_PREFIX . $actionId, $source + ['submission' => $this->submissionToken, 'page' => $this->resolvePage()], self::ASYNC_TRANSIENT_TTL);
    }

    public function onActionBegin($actionId)
    {
        $this->runningAction = $actionId;
        $this->asyncSource = null;
    }

    /**
     * Runs first on a declared action, so the emails it sends find their form.
     */
    public function onAsyncAction($value = null)
    {
        if ($this->runningAction === null) {
            return $value;
        }

        $source = get_transient(self::ASYNC_TRANSIENT_PREFIX . $this->runningAction);

        if (is_array($source) && isset($source['integration'], $source['formId'], $source['submission'])) {
            $this->asyncSource = $source;
        }

        return $value;
    }

    public function onActionEnd($actionId)
    {
        if ($this->asyncSource !== null) {
            delete_transient(self::ASYNC_TRANSIENT_PREFIX . $actionId);
        }

        $this->runningAction = null;
        $this->asyncSource = null;
    }

    protected function hookFormEmails($integration, array $mailHooks)
    {
        $this->mailHooks[$integration] = $mailHooks;

        add_filter($mailHooks['start'], [$this, 'onFormEmailStart']);
        add_action($mailHooks['sent']['hook'], function () use ($integration) {
            $args = func_get_args();
            $this->runOnce('onFormEmailSent', $integration, $args);

            return $args[0] ?? null;
        }, 10, $this->countArguments($mailHooks['sent']));
        add_action($mailHooks['failed']['hook'], function () use ($integration) {
            $args = func_get_args();
            $this->runOnce('onFormEmailFailed', $integration, $args);

            return $args[0] ?? null;
        }, 10, $this->countArguments($mailHooks['failed']));
    }

    protected function runOnce($method, $integration, array $args)
    {
        if ($this->inFormEmailHook) {
            return;
        }

        $this->inFormEmailHook = true;

        try {
            $this->{$method}($integration, $args);
        } finally {
            $this->inFormEmailHook = false;
        }
    }

    public function onMailSucceeded()
    {
        $this->mailAttempted = true;
        $this->lastError = null;

        wp_umbrella_get_service('MailHealth')->recordSuccess();
        $this->recordForm(true, null);
    }

    /**
     * A mailer that sends the email itself (Site Mailer, for one) answers
     * pre_wp_mail, and WordPress then fires neither wp_mail_succeeded nor
     * wp_mail_failed: a truthy answer is the email handed over. A false answer
     * carries no error and may be a mailer that stops emails on purpose, so it
     * is left uncounted.
     */
    public function onPreWpMail($return)
    {
        if ($return && !is_wp_error($return)) {
            $this->onMailSucceeded();
        }

        return $return;
    }

    public function onMailFailed($error)
    {
        $message = is_wp_error($error) ? $error->get_error_message() : null;
        $this->mailAttempted = true;
        $this->lastError = $message;
        $recipients = $this->recipientsOfError($error);

        if (!$this->isVisitorRefused($recipients, $this->parseAddresses($_POST), $message)) {
            wp_umbrella_get_service('MailHealth')->recordFailure($message);
        }

        $this->recordForm(false, $message, $recipients);
    }

    public function onContactForm7Spam($spam, $submission = null)
    {
        if ($spam && is_object($submission) && $this->isCaptchaSpam($submission) && !$this->isWpUmbrellaSubmission()) {
            $form = $submission->get_contact_form();

            if (is_object($form)) {
                $this->recordSpamCaptcha(ContactForm7::INTEGRATION, (int) $form->id());
            }
        }

        return $spam;
    }

    /**
     * Notes the answer of a captcha provider to a token verification asked
     * during a form submission. The rejection is counted at the end of the
     * request, once the submission is known not to have gone through anyway.
     *
     * @param array|\WP_Error $response
     * @param string          $context
     * @param string          $class
     * @param array           $args
     * @param string          $url
     */
    public function onHttpResponse($response, $context = null, $class = null, $args = [], $url = '')
    {
        if ($context !== 'response' || !is_string($url) || !$this->isCaptchaVerification($url)) {
            return;
        }

        $verdict = $this->readCaptchaVerdict($response);

        if ($verdict === null || $this->isWpUmbrellaSubmission()) {
            return;
        }

        $source = $this->resolveSource();

        if ($source === null) {
            return;
        }

        $key = $source['integration'] . ':' . $source['formId'];

        if ($verdict) {
            $this->captchaAccepted[$key] = true;

            return;
        }

        if (empty($this->captchaRejected)) {
            add_action('shutdown', [$this, 'onRequestEnd']);
        }

        $this->captchaRejected[$key] = ['integration' => $source['integration'], 'formId' => $source['formId']];
    }

    /**
     * Counts the captcha rejections of the request: a form whose captcha also
     * accepted a token, or whose submission sent an email, was not rejected.
     */
    public function onRequestEnd()
    {
        $rejected = $this->captchaRejected;
        $this->captchaRejected = [];

        foreach ($rejected as $key => $source) {
            if (isset($this->captchaAccepted[$key]) || $this->hasCountedSubmission($key)) {
                continue;
            }

            if ($this->isWpUmbrellaSubmission() || !$this->isSubmittedForm($source['integration'], $source['formId'])) {
                continue;
            }

            $this->recordSpamCaptcha($source['integration'], $source['formId']);
        }
    }

    /**
     * One captcha rejection per request and form, whichever way it was seen.
     */
    protected function recordSpamCaptcha($integration, $formId)
    {
        if ($this->countOnce($this->countedSpamCaptcha, $integration . ':' . $formId)) {
            wp_umbrella_get_service('FormMailStats')->recordSpamCaptcha($integration, $formId);
        }
    }

    protected function hasCountedSubmission($formKey)
    {
        foreach (array_keys($this->countedSubmissions) as $key) {
            if (strpos($key, $formKey . ':') === 0) {
                return true;
            }
        }

        return false;
    }

    protected function isCaptchaVerification($url)
    {
        $host = strtolower((string) wp_parse_url($url, PHP_URL_HOST));
        $path = rtrim((string) wp_parse_url($url, PHP_URL_PATH), '/');

        return isset(self::CAPTCHA_VERIFY_ENDPOINTS[$host]) && self::CAPTCHA_VERIFY_ENDPOINTS[$host] === $path;
    }

    /**
     * @param array|\WP_Error $response
     *
     * @return bool|null True for an accepted token, false for a refused one, null when the provider gave no verdict
     */
    protected function readCaptchaVerdict($response)
    {
        if (is_wp_error($response) || !is_array($response)) {
            return null;
        }

        $code = (int) wp_remote_retrieve_response_code($response);

        if ($code < 200 || $code >= 500) {
            return null;
        }

        $body = json_decode((string) wp_remote_retrieve_body($response), true);

        if (!is_array($body) || !array_key_exists('success', $body) || !is_bool($body['success'])) {
            return null;
        }

        return $body['success'];
    }

    public function onFormEmailStart($value = null)
    {
        $this->sendingHookedEmail = true;
        $this->mailAttempted = false;
        $this->lastError = null;

        return $value;
    }

    public function onFormEmailSent($integration, array $arguments)
    {
        $hook = $this->mailHooks[$integration]['sent'];
        $attempted = $this->mailAttempted;
        $error = $this->lastError;
        $this->sendingHookedEmail = false;
        $this->mailAttempted = false;
        $this->lastError = null;

        $isSuccess = $this->readArgument($arguments, $hook['success']);
        $success = $isSuccess && !is_wp_error($isSuccess);

        if ($success || $attempted) {
            $this->recordHookedEmail($integration, $this->readArgument($arguments, $hook['entry']), $success, $error, $this->parseAddresses($this->readArgument($arguments, $hook['to'])));
        }
    }

    public function onFormEmailFailed($integration, array $arguments)
    {
        if ($this->sendingHookedEmail) {
            return;
        }

        $hook = $this->mailHooks[$integration]['failed'];
        $error = $this->readArgument($arguments, $hook['error']);

        if (is_wp_error($error)) {
            $error = $error->get_error_message();
        }

        $recipients = $this->parseAddresses($this->readArgument($arguments, $hook['to']));

        $this->recordHookedEmail($integration, $this->readArgument($arguments, $hook['entry']), false, is_string($error) ? $error : null, $recipients);
    }

    protected function recordHookedEmail($integration, $entry, $success, $error, $recipients = [])
    {
        $keys = $this->mailHooks[$integration]['entry'];
        $formId = is_array($entry) ? $this->readPath($entry, $keys['formId']) : null;

        if (!is_scalar($formId)) {
            return;
        }

        if ($this->isWpUmbrellaSubmission()) {
            return;
        }

        $formId = wp_umbrella_get_service('FormsInventory')->toFormId($formId);

        if ($formId === null || !$this->isSubmittedForm($integration, $formId)) {
            return;
        }

        $submission = $this->readPath($entry, $keys['submission']);
        $submission = is_scalar($submission) ? (string) $submission : null;
        $visitorRefused = !$success && $this->isVisitorRefused($recipients, $this->hookedVisitorAddresses($integration, $entry, $formId), $error);

        $counted = $this->countSubmission($integration, $formId, $submission);

        wp_umbrella_get_service('FormMailStats')->record($integration, $formId, $success, $error, [
            'submission' => $counted,
            'page' => $counted ? $this->resolvePage() : null,
            'visitorRefused' => $visitorRefused,
            'failedSubmission' => !$success && !$visitorRefused && $this->countFailedSubmission($integration, $formId, $submission),
        ]);
    }

    protected function resolveSource()
    {
        $requestPath = isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '/';

        return wp_umbrella_get_service('FormSubmissionResolver')->resolve($_POST, $requestPath);
    }

    /**
     * The page the form was submitted from. An email sent later by a scheduled
     * action takes the page its submission stored with the action.
     */
    protected function resolvePage()
    {
        if ($this->asyncSource !== null) {
            return isset($this->asyncSource['page']) && is_array($this->asyncSource['page']) ? $this->asyncSource['page'] : null;
        }

        return wp_umbrella_get_service('FormSubmissionPage')->resolve($_SERVER);
    }

    protected function recordForm($success, $error, $recipients = [])
    {
        $source = $this->asyncSource !== null ? $this->asyncSource : $this->resolveSource();

        if ($source === null || isset($this->mailHooks[$source['integration']])) {
            return;
        }

        if ($this->isWpUmbrellaSubmission() || !$this->isSubmittedForm($source['integration'], $source['formId'])) {
            return;
        }

        $submission = isset($source['submission']) ? $source['submission'] : null;
        $visitorRefused = !$success
            && $source['integration'] === ContactForm7::INTEGRATION
            && $this->isVisitorRefused($recipients, $this->contactForm7VisitorAddresses($source['formId']), $error);

        $counted = $this->countSubmission($source['integration'], $source['formId'], $submission);

        wp_umbrella_get_service('FormMailStats')->record($source['integration'], $source['formId'], $success, $error, [
            'submission' => $counted,
            'page' => $counted ? $this->resolvePage() : null,
            'visitorRefused' => $visitorRefused,
            'failedSubmission' => !$success && !$visitorRefused && $this->countFailedSubmission($source['integration'], $source['formId'], $submission),
        ]);
    }

    /**
     * A form journey test (FormTestMode) answers true while it runs: its emails
     * and spam checks must not count in the figures of the site.
     */
    protected function isWpUmbrellaSubmission()
    {
        return (bool) apply_filters('wp_umbrella_is_form_test', false);
    }

    protected function countSubmission($integration, $formId, $submission = null)
    {
        return $this->countOnce($this->countedSubmissions, $integration . ':' . $formId . ':' . $submission);
    }

    /**
     * A submission with at least one email lost for another reason than the
     * address the visitor typed, once per request and form like submissions.
     */
    protected function countFailedSubmission($integration, $formId, $submission = null)
    {
        return $this->countOnce($this->countedFailedSubmissions, $integration . ':' . $formId . ':' . $submission);
    }

    protected function countOnce(&$counted, $key)
    {
        if (isset($counted[$key])) {
            return false;
        }

        $counted[$key] = true;

        return true;
    }

    protected function isCaptchaSpam($submission)
    {
        if (!method_exists($submission, 'get_spam_log') || !method_exists($submission, 'get_contact_form')) {
            return false;
        }

        $log = $submission->get_spam_log();

        if (!is_array($log)) {
            return false;
        }

        foreach ($log as $item) {
            if (is_array($item) && isset($item['agent']) && in_array($item['agent'], ['recaptcha', 'turnstile'], true)) {
                return true;
            }
        }

        return false;
    }

    protected function isVisitorRefused($recipients, $visitorAddresses, $error)
    {
        if (empty($recipients) || empty($visitorAddresses) || !is_string($error)) {
            return false;
        }

        if (!preg_match('/invalid address: \((?:to|cc|bcc)\)|recipients? failed|rcpt to/i', $error)) {
            return false;
        }

        return count(array_diff($recipients, $visitorAddresses)) === 0;
    }

    protected function recipientsOfError($error)
    {
        $data = is_wp_error($error) ? $error->get_error_data() : null;

        return is_array($data) && isset($data['to']) ? $this->parseAddresses($data['to']) : [];
    }

    protected function isSubmittedForm($integration, $formId)
    {
        if ($integration === ContactForm7::INTEGRATION) {
            return $this->contactForm7Submission($formId) !== null;
        }

        return wp_umbrella_get_service('FormLookup')->hasForm($integration, $formId);
    }

    /**
     * @return object|null The Contact Form 7 submission of this request, when it submits the given form
     */
    protected function contactForm7Submission($formId)
    {
        if (!class_exists('WPCF7_Submission')) {
            return null;
        }

        $submission = \WPCF7_Submission::get_instance();

        if (!$submission || !method_exists($submission, 'get_contact_form')) {
            return null;
        }

        $form = $submission->get_contact_form();

        if (!is_object($form) || !method_exists($form, 'id') || (int) $form->id() !== (int) $formId) {
            return null;
        }

        return $submission;
    }

    protected function contactForm7VisitorAddresses($formId)
    {
        $submission = $this->contactForm7Submission($formId);
        $form = $submission !== null ? $submission->get_contact_form() : null;

        if ($form === null || !method_exists($form, 'scan_form_tags')) {
            return [];
        }

        $addresses = [];

        foreach ($form->scan_form_tags(['basetype' => 'email']) as $tag) {
            $addresses = array_merge($addresses, $this->parseAddresses($submission->get_posted_data($tag->name)));
        }

        return $addresses;
    }

    /**
     * The addresses the visitor typed in the email fields of the form, from
     * the `emailFields` of its mail hooks.
     */
    protected function hookedVisitorAddresses($integration, array $entry, $formId)
    {
        if (empty($this->mailHooks[$integration]['emailFields'])) {
            return [];
        }

        $read = $this->mailHooks[$integration]['emailFields'];
        $values = wp_umbrella_get_service('FormsInventory')->readFormColumn($read, [$formId]);
        $fields = isset($values[$formId]) ? $this->readPath($values[$formId], $read['list']) : null;
        $addresses = [];

        foreach (is_array($fields) ? $fields : [] as $field) {
            if (!is_array($field) || !isset($field[$read['typeKey']], $field[$read['idKey']]) || $field[$read['typeKey']] !== $read['type'] || !is_scalar($field[$read['idKey']])) {
                continue;
            }

            $id = (string) $field[$read['idKey']];

            if (isset($entry[$id])) {
                $addresses = array_merge($addresses, $this->parseAddresses($entry[$id]));
            }
        }

        return $addresses;
    }

    /**
     * The value at `<index>` or `<index>.<key>` among the arguments of a hook.
     */
    protected function readArgument(array $arguments, $locator)
    {
        $parts = explode('.', $locator, 2);
        $value = isset($arguments[(int) $parts[0]]) ? $arguments[(int) $parts[0]] : null;

        if (!isset($parts[1])) {
            return $value;
        }

        return is_array($value) ? $this->readPath($value, $parts[1]) : null;
    }

    protected function countArguments(array $hook)
    {
        $count = 1;

        foreach ($hook as $key => $locator) {
            if ($key !== 'hook') {
                $count = max($count, (int) explode('.', $locator, 2)[0] + 1);
            }
        }

        return $count;
    }

    protected function readPath($data, $path)
    {
        foreach (explode('.', $path) as $segment) {
            if (!is_array($data) || !array_key_exists($segment, $data)) {
                return null;
            }

            $data = $data[$segment];
        }

        return $data;
    }

    protected function parseAddresses($value)
    {
        if (is_array($value)) {
            $addresses = [];

            foreach ($value as $item) {
                $addresses = array_merge($addresses, $this->parseAddresses($item));
            }

            return array_values(array_unique($addresses));
        }

        if (!is_string($value)) {
            return [];
        }

        preg_match_all('/[^\s<>,;"\']+@[^\s<>,;"\']+/', $value, $matches);

        return array_values(array_unique(array_map('strtolower', $matches[0])));
    }
}
