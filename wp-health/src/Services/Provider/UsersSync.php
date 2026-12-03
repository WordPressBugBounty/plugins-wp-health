<?php
namespace WPUmbrella\Services\Provider;

class UsersSync
{
    const NAME_SERVICE = 'UsersSyncProvider';

    const WOOCOMMERCE_CUSTOMER_ROLE = 'customer';

    /**
     * @param int $offset
     * @param int $number
     * @param string|null $role
     * @return array
     */
    public function getPage($offset, $number, $role = null)
    {
        $excludedRoles = $this->getExcludedRoles();

        $args = [
            'fields' => ['ID', 'user_login', 'user_email', 'display_name', 'user_registered'],
            'count_total' => true,
            'orderby' => 'ID',
            'order' => 'ASC',
            'offset' => $offset,
            'number' => $number,
            'role__in' => array_values(array_diff(array_keys(wp_roles()->roles), $excludedRoles)),
            'role__not_in' => $excludedRoles,
        ];

        if (!empty($role)) {
            $args['role'] = $role;
        }

        $query = new \WP_User_Query($args);
        $rows = $query->get_results();
        $rolesByUser = $this->getRolesByUser(wp_list_pluck($rows, 'ID'));

        $users = [];
        foreach ($rows as $row) {
            $id = (int) $row->ID;
            $users[] = [
                'id' => $id,
                'user_login' => $row->user_login,
                'user_email' => $row->user_email,
                'display_name' => $row->display_name,
                'user_registered' => $row->user_registered,
                'roles' => isset($rolesByUser[$id]) ? $rolesByUser[$id] : [],
            ];
        }

        return [
            'total' => (int) $query->get_total(),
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
     * @param int[] $userIds
     * @return array<int, string[]>
     */
    protected function getRolesByUser($userIds)
    {
        if (empty($userIds)) {
            return [];
        }

        global $wpdb;

        $userIds = array_map('intval', $userIds);
        $placeholders = implode(',', array_fill(0, count($userIds), '%d'));

        $metas = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT user_id, meta_value FROM {$wpdb->usermeta} WHERE meta_key = %s AND user_id IN ($placeholders)",
                array_merge([$wpdb->get_blog_prefix() . 'capabilities'], $userIds)
            )
        );

        $registeredRoles = wp_roles()->roles;
        $rolesByUser = [];
        foreach ((array) $metas as $meta) {
            $capabilities = maybe_unserialize($meta->meta_value);
            if (!is_array($capabilities)) {
                continue;
            }

            $rolesByUser[(int) $meta->user_id] = array_values(array_filter(array_keys($capabilities), function ($key) use ($registeredRoles) {
                return isset($registeredRoles[$key]);
            }));
        }

        return $rolesByUser;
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
