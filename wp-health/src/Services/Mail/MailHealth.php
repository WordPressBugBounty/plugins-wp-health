<?php
namespace WPUmbrella\Services\Mail;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Health of the site's mail gateway, from every email WordPress sends.
 * A success is only persisted once a minute, unless it ends a failure streak.
 */
class MailHealth
{
    const OPTION = 'wp_umbrella_mail_health';

    const SUCCESS_WRITE_INTERVAL = 60;

    public function get()
    {
        $health = get_option(self::OPTION, []);

        return array_merge([
            'failed' => 0,
            'consecutiveFailures' => 0,
            'lastSentAt' => null,
            'lastFailedAt' => null,
            'lastError' => null,
        ], is_array($health) ? $health : []);
    }

    public function recordSuccess()
    {
        $health = $this->get();
        $now = $this->now();

        if ($health['consecutiveFailures'] === 0 && $health['lastSentAt'] !== null && $now - strtotime($health['lastSentAt']) < self::SUCCESS_WRITE_INTERVAL) {
            return;
        }

        $health['lastSentAt'] = gmdate('c', $now);
        $health['consecutiveFailures'] = 0;

        update_option(self::OPTION, $health, false);
    }

    public function recordFailure($error)
    {
        $health = $this->get();

        $health['failed']++;
        $health['consecutiveFailures']++;
        $health['lastFailedAt'] = gmdate('c', $this->now());
        $health['lastError'] = wp_umbrella_get_service('MailErrorFormatter')->format($error);

        update_option(self::OPTION, $health, false);
    }

    protected function now()
    {
        return time();
    }
}
