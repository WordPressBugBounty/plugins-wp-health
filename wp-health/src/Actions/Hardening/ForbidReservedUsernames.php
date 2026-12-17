<?php
namespace WPUmbrella\Actions\Hardening;

use WPUmbrella\Core\Hooks\ExecuteHooks;

if (!defined('ABSPATH')) {
    exit;
}

class ForbidReservedUsernames implements ExecuteHooks
{
    public function hooks()
    {
        if (!wp_umbrella_get_service('HardeningSettings')->isEnabled('forbid_reserved_usernames')) {
            return;
        }

        add_filter('illegal_user_logins', [$this, 'addReservedLogins']);
    }

    /**
     * WordPress also runs this filter when an existing user is updated, so a
     * login that already exists stays out of the list.
     *
     * @param array $logins
     * @return array
     */
    public function addReservedLogins($logins)
    {
        $logins = (array) $logins;

        foreach (wp_umbrella_get_service('ReservedUsernames')->getLogins() as $login) {
            if (!username_exists($login)) {
                $logins[] = $login;
            }
        }

        return $logins;
    }
}
