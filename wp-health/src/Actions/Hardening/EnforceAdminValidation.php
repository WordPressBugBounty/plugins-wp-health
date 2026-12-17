<?php
namespace WPUmbrella\Actions\Hardening;

use WPUmbrella\Core\Hooks\ExecuteHooks;

if (!defined('ABSPATH')) {
    exit;
}

class EnforceAdminValidation implements ExecuteHooks
{
    const ALLOWED_CAPABILITIES = ['read', 'exist'];

    /**
     * @var \WPUmbrella\Services\Security\AdminValidation|null
     */
    protected $validation = null;

    public function hooks()
    {
        $validation = wp_umbrella_get_service('AdminValidation');

        if (!$validation->isEnabled()) {
            return;
        }

        $this->validation = $validation;

        add_filter('user_has_cap', [$this, 'restrictCapabilities'], PHP_INT_MAX, 4);
        add_filter('map_meta_cap', [$this, 'restrictSuperAdmin'], PHP_INT_MAX, 4);

        add_action('set_user_role', [$this, 'approveAdministratorRole'], 10, 2);
        add_action('add_user_role', [$this, 'approveAdministratorRole'], 10, 2);
        add_action('add_user_to_blog', [$this, 'approveAdministratorRole'], 10, 2);
        add_action('granted_super_admin', [$this, 'approveSuperAdmin'], 10, 1);

        add_action('deleted_user', [$this, 'forgetDeletedUser'], 10, 1);
        add_action('wpmu_delete_user', [$this, 'forgetNetworkDeletedUser'], 10, 1);
    }

    /**
     * @param array    $allcaps
     * @param array    $caps
     * @param array    $args
     * @param \WP_User $user
     *
     * @return array
     */
    public function restrictCapabilities($allcaps, $caps = [], $args = [], $user = null)
    {
        if (!is_object($user) || !isset($user->ID) || $this->isUmbrellaRequest()) {
            return $allcaps;
        }

        if (!$this->validation->isPending($user->ID)) {
            return $allcaps;
        }

        return array_intersect_key((array) $allcaps, array_flip(self::ALLOWED_CAPABILITIES));
    }

    /**
     * Super admins are granted every capability before user_has_cap runs, so
     * a pending one is denied here instead.
     *
     * @param array  $caps
     * @param string $cap
     * @param int    $userId
     * @param array  $args
     *
     * @return array
     */
    public function restrictSuperAdmin($caps, $cap = '', $userId = 0, $args = [])
    {
        if (in_array($cap, self::ALLOWED_CAPABILITIES, true) || $this->isUmbrellaRequest()) {
            return $caps;
        }

        if (!$this->validation->isSuperAdmin($userId) || !$this->validation->isPending($userId)) {
            return $caps;
        }

        return ['do_not_allow'];
    }

    /**
     * @param int    $userId
     * @param string $role
     */
    public function approveAdministratorRole($userId, $role = '')
    {
        if ($role !== 'administrator') {
            return;
        }

        $this->validation->approveFromUmbrella($userId);
    }

    /**
     * @param int $userId
     */
    public function approveSuperAdmin($userId)
    {
        $this->validation->approveFromUmbrella($userId);
    }

    /**
     * On multisite deleted_user only removes the user from one site.
     *
     * @param int $userId
     */
    public function forgetDeletedUser($userId)
    {
        if (is_multisite()) {
            return;
        }

        $this->validation->removeApproved($userId);
    }

    /**
     * @param int $userId
     */
    public function forgetNetworkDeletedUser($userId)
    {
        $this->validation->removeApproved($userId);
    }

    /**
     * Requests authenticated by WP Umbrella run as an administrator picked by
     * the plugin.
     *
     * @return bool
     */
    protected function isUmbrellaRequest()
    {
        return defined('WP_UMBRELLA_IS_ADMIN') && WP_UMBRELLA_IS_ADMIN;
    }
}
