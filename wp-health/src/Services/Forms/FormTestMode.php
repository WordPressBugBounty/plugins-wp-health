<?php
namespace WPUmbrella\Services\Forms;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The isolation of one test submission of Contact Form 7 (ADR-002, section 3).
 *
 * It is only entered for a request that carries a valid single-use token, or by
 * the server run, and it only touches the emails Contact Form 7 sends for the
 * form: the recipients are rewritten to the inbound test address, the spam
 * filters that would reject a test are removed, the CRM modules of Contact Form 7
 * are switched off, any outgoing HTTP call outside an email is refused, and the
 * posts the submission created are deleted at the end.
 */
class FormTestMode
{
    const MAX_REPORTED = 20;

    const RECIPIENT_HEADER_PATTERN = '/^\s*(?:resent-)?(?:to|cc|bcc|reply-to)\s*:/i';

    const REMOVED_CALLBACKS = [
        ['wpcf7_spam', 'wpcf7_recaptcha_verify_response'],
        ['wpcf7_spam', 'wpcf7_turnstile_verify_response'],
        ['wpcf7_spam', 'wpcf7_akismet'],
        ['wpcf7_spam', 'wpcf7_disallowed_list'],
        ['wpcf7_submit', 'wpcf7_sendinblue_submit'],
        ['wpcf7_submit', 'wpcf7_brevo_submit'],
        ['wpcf7_submit', 'wpcf7_constant_contact_submit'],
    ];

    const CF7_STATUSES = ['mail_sent', 'mail_failed', 'validation_failed', 'acceptance_missing', 'spam', 'aborted'];

    protected $active = false;

    protected $reference = '';

    protected $inboundAddress = '';

    protected $hooks = [];

    protected $mails = [];

    protected $posts = [];

    protected $deletedEntries = 0;

    protected $blockedHosts = [];

    protected $blocklistMatches = [];

    /** A Contact Form 7 email is about to reach wp_mail(). */
    protected $formMailPending = false;

    /** The email being sent belongs to the form. */
    protected $currentIsFormMail = false;

    /** Inside wp_mail(), where the gateway may call its API. */
    protected $inMail = false;

    public function enter($reference, $inboundAddress)
    {
        if ($this->active) {
            return;
        }

        $this->active = true;
        $this->reference = (string) $reference;
        $this->inboundAddress = (string) $inboundAddress;
        $this->hooks = [];
        $this->mails = [];
        $this->posts = [];
        $this->deletedEntries = 0;
        $this->blockedHosts = [];
        $this->blocklistMatches = [];
        $this->formMailPending = false;
        $this->currentIsFormMail = false;
        $this->inMail = false;

        $this->hook('wpcf7_mail_components', 'onMailComponents', PHP_INT_MAX, 1);
        $this->hook('wp_mail', 'onWpMail', PHP_INT_MAX, 1);
        $this->hook('phpmailer_init', 'onPhpMailerInit', PHP_INT_MAX, 1);
        $this->hook('pre_wp_mail', 'onPreWpMail', PHP_INT_MAX, 2);
        $this->hook('wp_mail_succeeded', 'onMailSucceeded', 10, 1);
        $this->hook('wp_mail_failed', 'onMailFailed', 10, 1);
        $this->hook('wpcf7_spam', 'onSpam', 5, 2);
        $this->hook('wp_insert_post', 'onInsertPost', 10, 3);
        $this->hook('pre_http_request', 'onHttpRequest', -999999, 3);
        $this->hook('wp_umbrella_is_form_test', 'isFormTest', 10, 1);

        $this->removeCallbacks();
    }

    /**
     * Removes the hooks of the test. The callbacks removed from Contact Form 7
     * stay removed: the request ends with the test.
     */
    public function leave()
    {
        foreach ($this->hooks as $hook) {
            remove_filter($hook[0], [$this, $hook[1]], $hook[2]);
        }

        $this->hooks = [];
        $this->active = false;
    }

    public function isActive()
    {
        return $this->active;
    }

    public function getReference()
    {
        return $this->reference;
    }

    /**
     * Deletes the posts created since the last call and returns what the test
     * recorded. It can run several times: the counters add up.
     */
    public function finish()
    {
        $this->deleteCreatedPosts();

        return [
            'status' => $this->getSubmissionStatus(),
            'mails' => $this->mails,
            'blockedHosts' => array_slice(array_values($this->blockedHosts), 0, self::MAX_REPORTED),
            'blocklistMatches' => array_slice(array_values($this->blocklistMatches), 0, self::MAX_REPORTED),
            'spamLog' => $this->getSpamLog(),
            'deletedEntries' => $this->deletedEntries,
        ];
    }

    public function isFormTest($isFormTest = false)
    {
        return true;
    }

    /**
     * Contact Form 7 composes an email: the next wp_mail() call is the form's.
     */
    public function onMailComponents($components)
    {
        $this->formMailPending = true;

        return $components;
    }

    public function onWpMail($args)
    {
        $this->inMail = true;

        if (!$this->formMailPending || !is_array($args)) {
            return $args;
        }

        $this->formMailPending = false;
        $this->currentIsFormMail = true;

        $args['to'] = $this->inboundAddress;
        $args['headers'] = $this->clearHeaders(isset($args['headers']) ? $args['headers'] : '');

        return $args;
    }

    /**
     * A wp_mail() replaced by another plugin may skip the wp_mail filter. The
     * PHPMailer instance still passes here, so the recipients are fixed on it.
     */
    public function onPhpMailerInit($phpmailer)
    {
        if ($this->formMailPending) {
            $this->formMailPending = false;
            $this->currentIsFormMail = true;
            $this->inMail = true;
        }

        if ($this->currentIsFormMail && is_object($phpmailer)) {
            $this->readdress($phpmailer);
        }
    }

    public function onPreWpMail($handed, $atts = null)
    {
        if ($handed === null) {
            return $handed;
        }

        if ($this->currentIsFormMail) {
            $this->mails[] = [
                'result' => $handed ? 'handed_over' : 'failed',
                'error' => $handed ? null : 'pre_wp_mail returned false',
            ];
        }

        $this->endMail();

        return $handed;
    }

    public function onMailSucceeded($mailData = null)
    {
        if ($this->currentIsFormMail) {
            $this->mails[] = ['result' => 'sent', 'error' => null];
        }

        $this->endMail();
    }

    public function onMailFailed($error = null)
    {
        if ($this->currentIsFormMail) {
            $message = is_wp_error($error) ? $error->get_error_message() : null;
            $this->mails[] = [
                'result' => 'failed',
                'error' => wp_umbrella_get_service('MailErrorFormatter')->format($message),
            ];
        }

        $this->endMail();
    }

    /**
     * Notes the blocklist words the submission matches. Contact Form 7's own
     * check is removed, so the words are only reported.
     */
    public function onSpam($spam, $submission = null)
    {
        if (!is_object($submission) || !method_exists($submission, 'get_posted_data')) {
            return $spam;
        }

        $posted = $submission->get_posted_data();
        $text = $this->flatten(is_array($posted) ? $posted : []);

        if ($text === '') {
            return $spam;
        }

        $words = (string) get_option('disallowed_keys', '');
        if ($words === '') {
            $words = (string) get_option('blacklist_keys', '');
        }

        foreach (preg_split('/\R/', $words) as $word) {
            $word = trim($word);

            if ($word !== '' && stripos($text, $word) !== false && !in_array($word, $this->blocklistMatches, true)) {
                $this->blocklistMatches[] = $word;
            }
        }

        return $spam;
    }

    public function onInsertPost($postId, $post = null, $update = false)
    {
        if ($update || !is_object($post) || $post->post_type === 'revision') {
            return;
        }

        $this->posts[(int) $postId] = $post->post_type;
    }

    /**
     * Refuses every outgoing HTTP request, except the ones of the gateway while
     * it sends an email.
     */
    public function onHttpRequest($preempt, $args = [], $url = '')
    {
        if ($this->inMail) {
            return $preempt;
        }

        $host = wp_parse_url((string) $url, PHP_URL_HOST);
        $host = is_string($host) && $host !== '' ? strtolower($host) : 'unknown';

        if (!in_array($host, $this->blockedHosts, true)) {
            $this->blockedHosts[] = $host;
        }

        return new \WP_Error('wpu_form_test', 'Outgoing request skipped during a form test.');
    }

    protected function hook($name, $method, $priority, $acceptedArgs)
    {
        add_filter($name, [$this, $method], $priority, $acceptedArgs);
        $this->hooks[] = [$name, $method, $priority];
    }

    protected function removeCallbacks()
    {
        foreach (self::REMOVED_CALLBACKS as $callback) {
            $priority = has_filter($callback[0], $callback[1]);

            if ($priority !== false) {
                remove_filter($callback[0], $callback[1], $priority);
            }
        }
    }

    protected function endMail()
    {
        $this->inMail = false;
        $this->currentIsFormMail = false;
        $this->formMailPending = false;
    }

    protected function clearHeaders($headers)
    {
        $lines = is_array($headers) ? $headers : explode("\n", str_replace("\r\n", "\n", (string) $headers));
        $kept = [];

        foreach ($lines as $line) {
            if (is_string($line) && !preg_match(self::RECIPIENT_HEADER_PATTERN, $line)) {
                $kept[] = $line;
            }
        }

        return $kept;
    }

    /**
     * Leaves the inbound address as the only recipient of a PHPMailer
     * instance, custom recipient headers included.
     */
    protected function readdress($phpmailer)
    {
        $phpmailer->clearAllRecipients();
        $phpmailer->clearReplyTos();

        if (method_exists($phpmailer, 'getCustomHeaders') && method_exists($phpmailer, 'clearCustomHeaders')) {
            $custom = $phpmailer->getCustomHeaders();
            $phpmailer->clearCustomHeaders();

            foreach (is_array($custom) ? $custom : [] as $header) {
                if (is_array($header) && isset($header[0]) && is_string($header[0])
                    && !preg_match(self::RECIPIENT_HEADER_PATTERN, $header[0] . ':')
                ) {
                    $phpmailer->addCustomHeader($header[0], isset($header[1]) ? $header[1] : null);
                }
            }
        }

        $phpmailer->addAddress($this->inboundAddress);
    }

    protected function flatten(array $values)
    {
        $parts = [];

        foreach ($values as $value) {
            $parts[] = is_array($value) ? $this->flatten($value) : (is_scalar($value) ? (string) $value : '');
        }

        return implode("\n", $parts);
    }

    protected function deleteCreatedPosts()
    {
        foreach ($this->posts as $postId => $postType) {
            if (wp_delete_post($postId, true)) {
                $this->deletedEntries++;
            }
        }

        $this->posts = [];
    }

    protected function getSubmission()
    {
        return class_exists('WPCF7_Submission') ? \WPCF7_Submission::get_instance() : null;
    }

    protected function getSubmissionStatus()
    {
        $submission = $this->getSubmission();
        $status = is_object($submission) ? $submission->get_status() : null;

        return in_array($status, self::CF7_STATUSES, true) ? $status : 'aborted';
    }

    protected function getSpamLog()
    {
        $submission = $this->getSubmission();
        $log = is_object($submission) && method_exists($submission, 'get_spam_log') ? $submission->get_spam_log() : [];
        $entries = [];

        foreach ((array) $log as $entry) {
            $entry = (array) $entry;
            $entries[] = [
                'agent' => isset($entry['agent']) && is_scalar($entry['agent']) ? mb_substr((string) $entry['agent'], 0, 80, 'UTF-8') : '',
                'reason' => isset($entry['reason']) && is_scalar($entry['reason']) ? mb_substr((string) $entry['reason'], 0, 200, 'UTF-8') : '',
            ];
        }

        return array_slice($entries, 0, self::MAX_REPORTED);
    }
}
