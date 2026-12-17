<?php
namespace WPUmbrella\Services\Forms;

if (!defined('ABSPATH')) {
    exit;
}

class FormMailStats
{
    const OPTION = 'wp_umbrella_form_mail_stats';

    const MAX_KEYS = FormsInventory::MAX_FORMS;

    public function record($integration, $formId, $success, $error = null, $context = [])
    {
        $stats = $this->all();
        $key = $integration . ':' . $formId;

        $entry = isset($stats[$key]) ? $stats[$key] : $this->emptyEntry();

        if ($success) {
            $entry['sent']++;
            $entry['lastSentAt'] = gmdate('c');
        } else {
            $entry['failed']++;
            $entry['lastFailedAt'] = gmdate('c');
            $entry['lastError'] = wp_umbrella_get_service('MailErrorFormatter')->format($error);

            if (!empty($context['visitorRefused'])) {
                $entry['mailFailedVisitor']++;
            }
        }

        if (!empty($context['failedSubmission'])) {
            $entry['failedSubmissions']++;
        }

        if (!empty($context['submission'])) {
            $entry['submissions']++;
            $entry['lastSubmissionAt'] = gmdate('c');
        }

        if (!empty($context['page'])) {
            $entry['submissionPage'] = ['postId' => $context['page']['postId'], 'url' => $context['page']['url'], 'at' => gmdate('c')];
        }

        $stats[$key] = $entry;

        $this->save($stats);
    }

    public function recordSpamCaptcha($integration, $formId)
    {
        $stats = $this->all();
        $key = $integration . ':' . $formId;

        $entry = isset($stats[$key]) ? $stats[$key] : $this->emptyEntry();
        $entry['spamCaptcha']++;

        $stats[$key] = $entry;

        $this->save($stats);
    }

    /**
     * Drops the counters of the forms an inventoried integration no longer
     * lists, and keeps the most recently active ones under MAX_KEYS.
     *
     * Purge only when the scan is complete: an integration is inventoried only when
     * its forms were all listed (FormsInventory::getInventoried), so a list cut short
     * by a bound or a failed read keeps every counter of that integration. A counter
     * the inventory keeps on purpose (the form of a post not published) is kept too.
     *
     * @param array    $forms       The forms of FormsInventory::getForms()
     * @param string[] $inventoried The integrations those forms were read whole for
     * @param string[] $kept        The counter keys to keep though unlisted (FormsInventory::getKeptCounters)
     */
    public function prune(array $forms, array $inventoried, array $kept = [])
    {
        $stats = $this->all();
        $listed = array_fill_keys($kept, true);

        foreach ($forms as $form) {
            $listed[$form['integration'] . ':' . $form['id']] = true;
        }

        $remaining = array_filter($stats, function ($key) use ($listed, $inventoried) {
            return isset($listed[$key]) || !in_array(strstr((string) $key, ':', true), $inventoried, true);
        }, ARRAY_FILTER_USE_KEY);

        if (count($remaining) !== count($stats) || count($remaining) > self::MAX_KEYS) {
            $this->save($remaining);
        }
    }

    public function all()
    {
        $stats = get_option(self::OPTION, []);

        if (!is_array($stats)) {
            return [];
        }

        foreach ($stats as $key => $entry) {
            $stats[$key] = array_merge($this->emptyEntry(), is_array($entry) ? $entry : []);
        }

        return $stats;
    }

    public function get($integration, $formId)
    {
        $stats = $this->all();
        $key = $integration . ':' . $formId;

        return isset($stats[$key]) ? $stats[$key] : null;
    }

    protected function save(array $stats)
    {
        if (count($stats) > self::MAX_KEYS) {
            uasort($stats, function ($a, $b) {
                return strcmp($this->lastActivity($b), $this->lastActivity($a));
            });
            $stats = array_slice($stats, 0, self::MAX_KEYS, true);
        }

        update_option(self::OPTION, $stats, false);
    }

    protected function lastActivity(array $entry)
    {
        return (string) max($entry['lastSentAt'], $entry['lastFailedAt'], $entry['lastSubmissionAt']);
    }

    protected function emptyEntry()
    {
        return [
            'sent' => 0,
            'failed' => 0,
            'lastSentAt' => null,
            'lastFailedAt' => null,
            'lastError' => null,
            'submissions' => 0,
            'lastSubmissionAt' => null,
            'mailFailedVisitor' => 0,
            'spamCaptcha' => 0,
            'failedSubmissions' => 0,
        ];
    }
}
