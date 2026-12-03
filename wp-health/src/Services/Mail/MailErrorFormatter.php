<?php
namespace WPUmbrella\Services\Mail;

if (!defined('ABSPATH')) {
    exit;
}

class MailErrorFormatter
{
    const MAX_LENGTH = 255;

    public function format($error)
    {
        if (!is_string($error) || $error === '') {
            return null;
        }

        $error = preg_replace('/[^\s@<>()"\']+@[^\s@<>()"\']+/', '[email]', $error);

        return mb_substr($error, 0, self::MAX_LENGTH, 'UTF-8');
    }
}
