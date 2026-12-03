<?php
namespace WPUmbrella\Services\Mail;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Which plugin and which mailer carry the site's emails.
 */
class MailGateway
{
    public function detect()
    {
        if (class_exists('\WPMailSMTP\Options')) {
            return $this->fromOptionsClass('wp-mail-smtp', \WPMailSMTP\Options::init());
        }

        if (class_exists('\EasyWPSMTP\Options')) {
            return $this->fromOptionsClass('easy-wp-smtp', \EasyWPSMTP\Options::init());
        }

        if (defined('FLUENTMAIL_PLUGIN_FILE')) {
            return $this->fromFluentSmtp(get_option('fluentmail-settings', []));
        }

        if (class_exists('PostmanOptions')) {
            return $this->fromPostSmtp(get_option('postman_options', []));
        }

        return $this->gateway(null, 'mail', null);
    }

    protected function fromOptionsClass($plugin, $options)
    {
        $mailer = (string) $options->get('mail', 'mailer');

        return $this->gateway($plugin, $mailer, $mailer === 'smtp' ? $options->get('smtp', 'host') : null);
    }

    public function fromFluentSmtp($settings)
    {
        $key = isset($settings['misc']['default_connection']) ? $settings['misc']['default_connection'] : null;
        $connection = $key !== null && isset($settings['connections'][$key]['provider_settings']) ? $settings['connections'][$key]['provider_settings'] : [];
        $mailer = isset($connection['provider']) ? (string) $connection['provider'] : null;

        return $this->gateway('fluent-smtp', $mailer, $mailer === 'smtp' && isset($connection['host']) ? $connection['host'] : null);
    }

    public function fromPostSmtp($options)
    {
        $mailer = isset($options['transport_type']) ? (string) $options['transport_type'] : 'smtp';

        return $this->gateway('post-smtp', $mailer, $mailer === 'smtp' && isset($options['hostname']) ? $options['hostname'] : null);
    }

    protected function gateway($plugin, $mailer, $host)
    {
        return [
            'plugin' => $plugin,
            'mailer' => $mailer,
            'host' => is_string($host) && $host !== '' ? $host : null,
        ];
    }
}
