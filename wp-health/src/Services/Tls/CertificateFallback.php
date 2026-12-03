<?php
namespace WPUmbrella\Services\Tls;

if (!defined('ABSPATH')) {
    exit;
}

class CertificateFallback
{
    const OPTION_KEY = 'wp_umbrella_tls_fallback';

    /**
     * @return boolean
     */
    public function isActive()
    {
        return is_array(get_option(self::OPTION_KEY));
    }

    /**
     * @return array|null
     */
    public function getState()
    {
        $state = get_option(self::OPTION_KEY);

        if (!is_array($state)) {
            return null;
        }

        return $state;
    }

    /**
     * @return void
     */
    public function clear()
    {
        delete_option(self::OPTION_KEY);
    }

    /**
     * @return string|null
     */
    public function getBundlePath()
    {
        $path = WP_UMBRELLA_DIR . '/certificates/cacert.pem';

        if (!file_exists($path)) {
            return null;
        }

        return $path;
    }

    /**
     * @param string $message
     * @return boolean
     */
    public function isCertificateError($message)
    {
        $message = strtolower((string) $message);

        if (strpos($message, 'curl error 56:') !== false || strpos($message, 'ssl_read') !== false) {
            return false;
        }

        if (preg_match('/curl error (60|77|83):/', $message)) {
            return true;
        }

        return strpos($message, 'certificate') !== false;
    }

    /**
     * @param string $message
     * @return boolean
     */
    public function isHostnameMismatch($message)
    {
        $message = strtolower((string) $message);

        foreach (['subject name', 'subjectaltname', 'does not match target host'] as $needle) {
            if (strpos($message, $needle) !== false) {
                return true;
            }
        }

        return false;
    }
}
