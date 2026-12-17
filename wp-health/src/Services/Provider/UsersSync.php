<?php
namespace WPUmbrella\Services\Provider;

class UsersSync
{
    const NAME_SERVICE = 'UsersSyncProvider';

    const WOOCOMMERCE_CUSTOMER_ROLE = 'customer';

    const NO_ROLE_CAPABILITIES = 'a:0:{}';

    /**
     * Reads the users of the site through their capabilities row only: one row
     * per user, filtered and paged in SQL. A WP_User_Query with role filters
     * joins usermeta once per filter, and on sites that keep many meta rows
     * per user (LMS, memberships) those joins ran for hours.
     *
     * @param int $offset
     * @param int $number
     * @param string|null $role
     * @return array
     */
    public function getPage($offset, $number, $role = null)
    {
        $excludedRoles = $this->getExcludedRoles();
        $rows = $this->getUsersPage($excludedRoles, $role, $offset, $number);
        $registeredRoles = wp_roles()->roles;
        $reservedUsernames = wp_umbrella_get_service('ReservedUsernames');
        $pendingIds = wp_umbrella_get_service('AdminValidation')->getPendingIds();

        $users = [];
        foreach ($rows as $row) {
            $id = (int) $row->ID;
            $users[] = [
                'id' => $id,
                'user_login' => $row->user_login,
                'user_email' => $row->user_email,
                'display_name' => $row->display_name,
                'user_registered' => $row->user_registered,
                'roles' => $this->getRegisteredRoles($row->meta_value, $registeredRoles),
                'reserved_login' => $reservedUsernames->isReserved($row->user_login),
                'admin_validation_pending' => in_array($id, $pendingIds, true),
            ];
        }

        return [
            'total' => $this->countUsers($excludedRoles, $role),
            'offset' => $offset,
            'number' => $number,
            'users' => $users,
            'counts_by_role' => (int) $offset === 0 ? $this->getCountsByRole() : null,
            'excluded_roles' => $excludedRoles,
        ];
    }

    /**
     * @return string[]
     */
    protected function getExcludedRoles()
    {
        if (apply_filters('wp_umbrella_sync_woocommerce_customers', false)) {
            return [];
        }

        return [self::WOOCOMMERCE_CUSTOMER_ROLE];
    }

    /**
     * @param string[] $excludedRoles
     * @param string|null $role
     * @param int $offset
     * @param int $number
     * @return object[] the user columns and its capabilities, by ID
     */
    protected function getUsersPage($excludedRoles, $role, $offset, $number)
    {
        global $wpdb;

        list($where, $args) = $this->buildCapabilitiesWhere($excludedRoles, $role);

        return (array) $wpdb->get_results(
            $wpdb->prepare(
                "SELECT u.ID, u.user_login, u.user_email, u.display_name, u.user_registered, m.meta_value FROM {$wpdb->usermeta} m INNER JOIN {$wpdb->users} u ON u.ID = m.user_id WHERE $where ORDER BY m.user_id ASC LIMIT %d OFFSET %d",
                array_merge($args, [(int) $number, (int) $offset])
            )
        );
    }

    /**
     * @param string[] $excludedRoles
     * @param string|null $role
     * @return int
     */
    protected function countUsers($excludedRoles, $role)
    {
        global $wpdb;

        list($where, $args) = $this->buildCapabilitiesWhere($excludedRoles, $role);

        return (int) $wpdb->get_var(
            $wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->usermeta} m INNER JOIN {$wpdb->users} u ON u.ID = m.user_id WHERE $where", $args)
        );
    }

    /**
     * A user is on the site when it has a capabilities row that is not empty.
     *
     * @param string[] $excludedRoles
     * @param string|null $role
     * @return array [string $where, array $args]
     */
    protected function buildCapabilitiesWhere($excludedRoles, $role)
    {
        global $wpdb;

        $where = 'm.meta_key = %s AND m.meta_value != %s';
        $args = [$wpdb->get_blog_prefix() . 'capabilities', self::NO_ROLE_CAPABILITIES];

        foreach ($excludedRoles as $excludedRole) {
            $where .= ' AND m.meta_value NOT LIKE %s';
            $args[] = $this->roleLikePattern($excludedRole);
        }

        if (!empty($role)) {
            $where .= ' AND m.meta_value LIKE %s';
            $args[] = $this->roleLikePattern($role);
        }

        return [$where, $args];
    }

    /**
     * @param string $role
     * @return string
     */
    protected function roleLikePattern($role)
    {
        global $wpdb;

        return '%' . $wpdb->esc_like('"' . $role . '"') . '%';
    }

    /**
     * @param string $capabilities serialized capabilities row
     * @param array $registeredRoles
     * @return string[]
     */
    protected function getRegisteredRoles($capabilities, $registeredRoles)
    {
        $userCapabilities = maybe_unserialize($capabilities);

        if (!is_array($userCapabilities)) {
            return [];
        }

        return array_values(array_filter(array_keys($userCapabilities), function ($key) use ($registeredRoles) {
            return isset($registeredRoles[$key]);
        }));
    }

    /**
     * @return array<string, int>
     */
    protected function getCountsByRole()
    {
        $counts = count_users();

        return array_filter(array_map('intval', $counts['avail_roles']));
    }
}
