<?php
namespace WPUmbrella\Services\Security;

if (!defined('ABSPATH')) {
    exit;
}

class AdminValidation
{
    const SETTING_KEY = 'require_admin_validation';

    const APPROVED_OPTION_KEY = 'wp_umbrella_admin_validation_approved';

    const ADMINISTRATOR_ROLE = 'administrator';

    const FALLBACK_ROLE = 'subscriber';

    protected $enabled = null;

    protected $approvedIds = null;

    protected $administratorIds = null;

    protected $superAdminIds = null;

    /**
     * @return bool
     */
    public function isEnabled()
    {
        if ($this->enabled === null) {
            $this->enabled = (bool) wp_umbrella_get_service('HardeningSettings')->isEnabled(self::SETTING_KEY);
        }

        return $this->enabled;
    }

    /**
     * Called when the setting changes. Enabling approves every current
     * administrator, disabling forgets the list.
     *
     * @param bool $enabled
     */
    public function onSettingChanged($enabled)
    {
        $this->resetCache();
        $this->enabled = (bool) $enabled;

        if (!$enabled) {
            $this->deleteApprovedOption();

            return;
        }

        $this->saveApprovedIds($this->getAdministratorIds());
    }

    /**
     * @param int $userId
     *
     * @return bool
     */
    public function isApproved($userId)
    {
        return in_array((int) $userId, $this->getApprovedIds(), true);
    }

    /**
     * @param int $userId
     *
     * @return bool
     */
    public function isPending($userId)
    {
        $userId = (int) $userId;

        if ($userId <= 0 || !$this->isEnabled() || $this->isApproved($userId)) {
            return false;
        }

        return in_array($userId, $this->getAdministratorIds(), true);
    }

    /**
     * @param int $userId
     *
     * @return bool
     */
    public function isSuperAdmin($userId)
    {
        return in_array((int) $userId, $this->getSuperAdminIds(), true);
    }

    /**
     * @return int[]
     */
    public function getPendingIds()
    {
        if (!$this->isEnabled()) {
            return [];
        }

        return array_values(array_diff($this->getAdministratorIds(), $this->getApprovedIds()));
    }

    /**
     * @return array
     */
    public function getPendingUsers()
    {
        $users = [];

        foreach ($this->getPendingIds() as $userId) {
            $user = get_userdata($userId);

            if (!$user) {
                continue;
            }

            $users[] = [
                'id' => (int) $user->ID,
                'user_login' => (string) $user->user_login,
                'user_email' => (string) $user->user_email,
                'display_name' => (string) $user->display_name,
                'user_registered' => (string) $user->user_registered,
                'roles' => array_values((array) $user->roles),
                'is_super_admin' => $this->isSuperAdmin($userId),
            ];
        }

        return $users;
    }

    /**
     * @param int $userId
     *
     * @return array
     */
    public function approve($userId)
    {
        $refusal = $this->refusal($userId);

        if ($refusal !== null) {
            return $refusal;
        }

        $this->addApproved($userId);

        return [
            'status' => 'success',
            'code' => 'approved',
        ];
    }

    /**
     * Removes the administrator role on every site, revokes super admin and
     * logs the account out. The account itself is kept.
     *
     * @param int $userId
     *
     * @return array
     */
    public function reject($userId)
    {
        $refusal = $this->refusal($userId);

        if ($refusal !== null) {
            return $refusal;
        }

        $userId = (int) $userId;

        if (is_multisite()) {
            foreach (array_keys((array) get_blogs_of_user($userId, true)) as $blogId) {
                switch_to_blog($blogId);
                $this->demote($userId);
                restore_current_blog();
            }

            if ($this->isSuperAdmin($userId)) {
                if (!function_exists('revoke_super_admin')) {
                    require_once ABSPATH . 'wp-admin/includes/ms.php';
                }

                revoke_super_admin($userId);
            }
        } else {
            $this->demote($userId);
        }

        \WP_Session_Tokens::get_instance($userId)->destroy_all();

        $this->resetCache();

        if (in_array($userId, $this->getAdministratorIds(), true)) {
            return [
                'status' => 'error',
                'code' => 'reject_failed',
            ];
        }

        return [
            'status' => 'success',
            'code' => 'rejected',
        ];
    }

    /**
     * Approves an account WP Umbrella itself made an administrator.
     *
     * @param int $userId
     */
    public function approveFromUmbrella($userId)
    {
        if (!$this->isUmbrellaProcess() || !$this->isEnabled()) {
            return;
        }

        $this->addApproved($userId);
    }

    /**
     * @param int $userId
     */
    public function addApproved($userId)
    {
        $userId = (int) $userId;

        if ($userId <= 0 || $this->isApproved($userId)) {
            return;
        }

        $ids = $this->getApprovedIds();
        $ids[] = $userId;

        $this->saveApprovedIds($ids);
    }

    /**
     * @param int $userId
     */
    public function removeApproved($userId)
    {
        if (!$this->isApproved($userId)) {
            return;
        }

        $this->saveApprovedIds(array_diff($this->getApprovedIds(), [(int) $userId]));
    }

    /**
     * @return int[]
     */
    public function getApprovedIds()
    {
        if ($this->approvedIds === null) {
            $stored = is_multisite()
                ? get_site_option(self::APPROVED_OPTION_KEY, [])
                : get_option(self::APPROVED_OPTION_KEY, []);

            $this->approvedIds = $this->normalizeIds(is_array($stored) ? $stored : []);
        }

        return $this->approvedIds;
    }

    /**
     * Users holding the administrator role on any site, plus super admins.
     *
     * @return int[]
     */
    public function getAdministratorIds()
    {
        if ($this->administratorIds === null) {
            $ids = is_multisite()
                ? $this->queryNetworkAdministratorIds()
                : get_users(['role' => self::ADMINISTRATOR_ROLE, 'fields' => 'ID']);

            $this->administratorIds = $this->normalizeIds(array_merge((array) $ids, $this->getSuperAdminIds()));
        }

        return $this->administratorIds;
    }

    /**
     * @return int[]
     */
    public function getSuperAdminIds()
    {
        if ($this->superAdminIds === null) {
            $ids = [];

            if (is_multisite()) {
                foreach ((array) get_super_admins() as $login) {
                    $user = get_user_by('login', $login);

                    if ($user) {
                        $ids[] = $user->ID;
                    }
                }
            }

            $this->superAdminIds = $this->normalizeIds($ids);
        }

        return $this->superAdminIds;
    }

    public function resetCache()
    {
        $this->enabled = null;
        $this->approvedIds = null;
        $this->administratorIds = null;
        $this->superAdminIds = null;
    }

    /**
     * @return int[]
     */
    protected function queryNetworkAdministratorIds()
    {
        global $wpdb;

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT user_id, meta_key, meta_value FROM {$wpdb->usermeta} WHERE meta_key LIKE %s AND meta_value LIKE %s",
                $wpdb->esc_like($wpdb->base_prefix) . '%capabilities',
                '%' . $wpdb->esc_like('"' . self::ADMINISTRATOR_ROLE . '"') . '%'
            )
        );

        $keyPattern = '/^' . preg_quote($wpdb->base_prefix, '/') . '(\d+_)?capabilities$/';
        $ids = [];

        foreach ((array) $rows as $row) {
            if (!preg_match($keyPattern, (string) $row->meta_key)) {
                continue;
            }

            $capabilities = maybe_unserialize($row->meta_value);

            if (is_array($capabilities) && !empty($capabilities[self::ADMINISTRATOR_ROLE])) {
                $ids[] = $row->user_id;
            }
        }

        return $ids;
    }

    /**
     * @param int $userId
     *
     * @return array|null
     */
    protected function refusal($userId)
    {
        if (!$this->isEnabled()) {
            return ['status' => 'error', 'code' => 'feature_disabled'];
        }

        if (!get_userdata((int) $userId)) {
            return ['status' => 'error', 'code' => 'user_not_found'];
        }

        if (!$this->isPending($userId)) {
            return ['status' => 'error', 'code' => 'not_pending'];
        }

        return null;
    }

    /**
     * @param int $userId
     */
    protected function demote($userId)
    {
        $user = get_userdata($userId);

        if ($user && in_array(self::ADMINISTRATOR_ROLE, (array) $user->roles, true)) {
            $user->set_role(self::FALLBACK_ROLE);
        }
    }

    /**
     * @return bool
     */
    protected function isUmbrellaProcess()
    {
        return defined('WP_UMBRELLA_PROCESS_FROM_UMBRELLA') && WP_UMBRELLA_PROCESS_FROM_UMBRELLA;
    }

    /**
     * @param int[] $ids
     */
    protected function saveApprovedIds($ids)
    {
        $ids = $this->normalizeIds($ids);

        if (is_multisite()) {
            update_site_option(self::APPROVED_OPTION_KEY, $ids);
        } else {
            update_option(self::APPROVED_OPTION_KEY, $ids);
        }

        $this->approvedIds = $ids;
    }

    protected function deleteApprovedOption()
    {
        if (is_multisite()) {
            delete_site_option(self::APPROVED_OPTION_KEY);
        } else {
            delete_option(self::APPROVED_OPTION_KEY);
        }

        $this->approvedIds = [];
    }

    /**
     * @param array $ids
     *
     * @return int[]
     */
    protected function normalizeIds($ids)
    {
        $ids = array_filter(array_map('intval', (array) $ids), function ($id) {
            return $id > 0;
        });

        return array_values(array_unique($ids));
    }
}
