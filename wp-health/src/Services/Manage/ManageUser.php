<?php
namespace WPUmbrella\Services\Manage;

use WPUmbrella\Services\Security\HiddenAdminAnalyzer;

if (!defined('ABSPATH')) {
    exit;
}

class ManageUser
{
    const NAME_SERVICE = 'ManageUser';

    const META_KEY = 'wp_umbrella_suspended';

    public function suspend($userId)
    {
        $userId = (int) $userId;

        $user = get_userdata($userId);

        if (!$user) {
            return [
                'status' => 'error',
                'code' => 'user_not_exist',
            ];
        }

        if ($userId === get_current_user_id()) {
            return [
                'status' => 'error',
                'code' => 'cannot_suspend_current_user',
            ];
        }

        $refusal = $this->networkRefusal($userId);

        if ($refusal !== null) {
            return $refusal;
        }

        if ($this->isLastAdministrator($user)) {
            return [
                'status' => 'error',
                'code' => 'cannot_suspend_last_administrator',
            ];
        }

        update_user_meta($userId, self::META_KEY, 1);

        if (class_exists('WP_Session_Tokens')) {
            \WP_Session_Tokens::get_instance($userId)->destroy_all();
        }

        if (class_exists('WP_Application_Passwords')) {
            \WP_Application_Passwords::delete_all_application_passwords($userId);
        }

        return [
            'status' => 'success',
            'code' => 'success',
        ];
    }

    public function unsuspend($userId)
    {
        $userId = (int) $userId;

        $user = get_userdata($userId);

        if (!$user) {
            return [
                'status' => 'error',
                'code' => 'user_not_exist',
            ];
        }

        $refusal = $this->networkRefusal($userId);

        if ($refusal !== null) {
            return $refusal;
        }

        delete_user_meta($userId, self::META_KEY);

        return [
            'status' => 'success',
            'code' => 'success',
        ];
    }

    public function create($userLogin, $userEmail, $role, $firstName = '', $lastName = '')
    {
        if (!wp_roles()->is_role($role)) {
            return [
                'status' => 'error',
                'code' => 'invalid_role',
            ];
        }

        if (!\wp_umbrella_get_service('Option')->canOneClickAccess() && $this->roleHasAdministratorCapability($role)) {
            return [
                'status' => 'error',
                'code' => 'one_click_access_disabled',
            ];
        }

        if (!validate_username($userLogin)) {
            return [
                'status' => 'error',
                'code' => 'invalid_user_login',
            ];
        }

        $illegalLogins = array_map('strtolower', (array) apply_filters('illegal_user_logins', []));

        if (in_array(strtolower(trim($userLogin)), $illegalLogins, true)) {
            return [
                'status' => 'error',
                'code' => 'reserved_login',
            ];
        }

        if (!is_email($userEmail)) {
            return [
                'status' => 'error',
                'code' => 'invalid_user_email',
            ];
        }

        if (username_exists($userLogin)) {
            return [
                'status' => 'error',
                'code' => 'existing_user_login',
            ];
        }

        if (email_exists($userEmail)) {
            return [
                'status' => 'error',
                'code' => 'existing_user_email',
            ];
        }

        $password = wp_generate_password(24, true, false);

        $userId = wp_insert_user([
            'user_login' => $userLogin,
            'user_email' => $userEmail,
            'user_pass' => $password,
            'role' => $role,
            'first_name' => $firstName,
            'last_name' => $lastName,
        ]);

        if (is_wp_error($userId)) {
            return [
                'status' => 'error',
                'code' => 'create_failed',
            ];
        }

        if (is_multisite()) {
            add_user_to_blog(get_current_blog_id(), $userId, $role);
        }

        $user = $this->formatUser(get_userdata($userId));

        return [
            'status' => 'success',
            'code' => 'success',
            'user' => $user,
            'password' => $password,
        ];
    }

    /**
     * Without $reassignTo (0) the user is deleted only when they own no content,
     * so nothing is ever deleted with them.
     */
    public function delete($userId, $reassignTo = 0)
    {
        $userId = (int) $userId;
        $reassignTo = (int) $reassignTo;

        $user = get_userdata($userId);

        if (!$user) {
            return [
                'status' => 'error',
                'code' => 'user_not_exist',
            ];
        }

        if ($userId === get_current_user_id()) {
            return [
                'status' => 'error',
                'code' => 'cannot_delete_current_user',
            ];
        }

        $refusal = $this->networkRefusal($userId);

        if ($refusal !== null) {
            return $refusal;
        }

        if ($reassignTo === 0) {
            if ($this->hasContent($userId)) {
                return [
                    'status' => 'error',
                    'code' => 'reassign_required',
                ];
            }
        } else {
            if ($reassignTo === $userId) {
                return [
                    'status' => 'error',
                    'code' => 'reassign_same_user',
                ];
            }

            if (!get_userdata($reassignTo) || (is_multisite() && !is_user_member_of_blog($reassignTo, get_current_blog_id()))) {
                return [
                    'status' => 'error',
                    'code' => 'reassign_user_not_exist',
                ];
            }
        }

        if ($this->isLastAdministrator($user)) {
            return [
                'status' => 'error',
                'code' => 'cannot_delete_last_administrator',
            ];
        }

        if (!function_exists('wp_delete_user')) {
            require_once ABSPATH . 'wp-admin/includes/user.php';
        }

        if (!wp_delete_user($userId, $reassignTo === 0 ? null : $reassignTo)) {
            return [
                'status' => 'error',
                'code' => 'delete_failed',
            ];
        }

        return [
            'status' => 'success',
            'code' => 'success',
        ];
    }

    /**
     * What wp_delete_user() would delete without a reassignment on this site:
     * posts of any type and status, and links.
     */
    protected function hasContent($userId)
    {
        global $wpdb;

        $post = $wpdb->get_var(
            $wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE post_author = %d LIMIT 1", $userId)
        );

        if (!empty($post)) {
            return true;
        }

        $link = $wpdb->get_var(
            $wpdb->prepare("SELECT link_id FROM {$wpdb->links} WHERE link_owner = %d LIMIT 1", $userId)
        );

        return !empty($link);
    }

    public function cleanOrphanCapabilities($userId)
    {
        global $wpdb;

        $userId = (int) $userId;

        if ($userId <= 0) {
            return [
                'status' => 'error',
                'code' => 'invalid_user_id',
            ];
        }

        $existingUser = $wpdb->get_var(
            $wpdb->prepare("SELECT ID FROM {$wpdb->users} WHERE ID = %d", $userId)
        );

        if (!empty($existingUser)) {
            return [
                'status' => 'error',
                'code' => 'user_exists',
            ];
        }

        $metaKeys = [
            $wpdb->prefix . 'capabilities',
            $wpdb->prefix . 'user_level',
        ];

        $placeholders = implode(', ', array_fill(0, count($metaKeys), '%s'));

        $found = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->usermeta} WHERE user_id = %d AND meta_key IN ({$placeholders})",
                array_merge([$userId], $metaKeys)
            )
        );

        if ($found === 0) {
            return [
                'status' => 'error',
                'code' => 'no_orphan',
            ];
        }

        $deleted = 0;

        foreach ($metaKeys as $metaKey) {
            $deleted += (int) $wpdb->delete($wpdb->usermeta, [
                'user_id' => $userId,
                'meta_key' => $metaKey,
            ]);
        }

        return [
            'status' => 'success',
            'code' => 'success',
            'deleted' => $deleted,
        ];
    }

    protected function networkRefusal($userId)
    {
        if (!is_multisite()) {
            return null;
        }

        if (!is_user_member_of_blog($userId, get_current_blog_id())) {
            return [
                'status' => 'error',
                'code' => 'user_not_member',
            ];
        }

        if (is_super_admin($userId) && !is_main_site()) {
            return [
                'status' => 'error',
                'code' => 'not_authorized',
            ];
        }

        return null;
    }

    protected function roleHasAdministratorCapability($role)
    {
        $roleObject = get_role($role);

        if (!$roleObject) {
            return false;
        }

        foreach (HiddenAdminAnalyzer::CRITICAL_CAPABILITIES as $capability) {
            if (!empty($roleObject->capabilities[$capability])) {
                return true;
            }
        }

        return false;
    }

    protected function formatUser($user)
    {
        return [
            'id' => (int) $user->ID,
            'user_login' => $user->user_login,
            'user_email' => $user->user_email,
            'display_name' => $user->display_name,
            'user_registered' => $user->user_registered,
            'roles' => array_values((array) $user->roles),
        ];
    }

    protected function isLastAdministrator($user)
    {
        if (!in_array('administrator', (array) $user->roles, true)) {
            return false;
        }

        $otherAdmins = get_users([
            'role' => 'administrator',
            'fields' => 'ID',
            'number' => 1,
            'exclude' => [(int) $user->ID],
            'meta_query' => [
                [
                    'key' => self::META_KEY,
                    'compare' => 'NOT EXISTS',
                ],
            ],
        ]);

        return count($otherAdmins) === 0;
    }
}
