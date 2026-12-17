<?php
namespace WPUmbrella\Services\Security;

if (!defined('ABSPATH')) {
    exit;
}

class ReservedUsernames
{
    const NAME_SERVICE = 'ReservedUsernames';

    const LOGINS = [
        'admin',
        'admin1',
        'administrator',
        'administrateur',
        'adm',
        'root',
        'sysadmin',
        'superadmin',
        'webmaster',
        'wordpress',
        'wp',
        'wpadmin',
        'test',
        'tester',
        'demo',
        'user',
        'username',
        'guest',
        'support',
        'info',
        'contact',
        'editor',
        'manager',
        'owner',
        'operator',
        'default',
    ];

    /**
     * @return string[]
     */
    public function getLogins()
    {
        return self::LOGINS;
    }

    /**
     * @param string $login
     * @return bool
     */
    public function isReserved($login)
    {
        return in_array(strtolower(trim((string) $login)), self::LOGINS, true);
    }
}
