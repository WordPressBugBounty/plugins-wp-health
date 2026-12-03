<?php
namespace WPUmbrella\Services\WordPress;

use WP_Rewrite;
use WPUmbrella\Actions\EnforceSuspendedUser;

class WordPressContext
{
    protected $multisite = false;

    public function __construct()
    {
        if (!function_exists('is_multisite')) {
            return;
        }

        if (is_multisite()) {
            global $blog_id;
            $this->multisite = $blog_id;
        }
    }

    public function isMultiSite()
    {
        return $this->multisite;
    }

    public function set($name, $value)
    {
        $GLOBALS[$name] = $value;
    }

    public function get($name)
    {
        return isset($GLOBALS[$name]) ? $GLOBALS[$name] : null;
    }

    /**
     * @param string $constant
     *
     * @return bool
     */
    public function hasConstant($constant)
    {
        return defined($constant);
    }

    public function getConstant($constant)
    {
        if (!$this->hasConstant($constant)) {
            return null;
        }

        return constant($constant);
    }

    public function setConstant($name, $value)
    {
        if ($this->hasConstant($name)) {
            return;
        }

        define($name, $value);
    }

    public function getDbHost()
    {
        if (!$this->hasConstant('DB_HOST')) {
            return '';
        }

        return DB_HOST;
    }

    public function getCurrentUser()
    {
        $this->requirePluggable();
        $this->requireCookieConstants();

        return wp_get_current_user();
    }

    public function requirePluggable()
    {
        require_once $this->getConstant('ABSPATH') . $this->getConstant('WPINC') . '/pluggable.php';
    }

    public function requireCookieConstants()
    {
        wp_cookie_constants();
    }

    public function requireAdminUserLibrary()
    {
        require_once $this->getConstant('ABSPATH') . 'wp-admin/includes/user.php';
    }

    public function getTransient($option)
    {
        return get_site_transient($option);
    }

    /**
     * @param WP_User|stdClass $user
     * @param bool             $remember
     * @param string           $secure
     */
    public function setAuthCookie($user, $remember = false, $secure = '')
    {
        $this->requireCookieConstants();

        wp_set_auth_cookie($user->ID, $remember, $secure);
    }

    public function requireWpRewrite()
    {
        if ($this->get('wp_rewrite') instanceof WP_Rewrite) {
            return;
        }

        $this->set('wp_rewrite', new WP_Rewrite());
    }

    public function requireTaxonomies()
    {
        $wpTaxonomies = $this->get('wp_taxonomies');

        if (!empty($wpTaxonomies)) {
            return;
        }

        create_initial_taxonomies();
    }

    public function requirePostTypes()
    {
        $wpPostTypes = $this->get('wp_post_types');

        if (!empty($wpPostTypes)) {
            return;
        }

        create_initial_post_types();
    }

    public function getUserData($userId)
    {
        $this->requirePluggable();
        $this->requireCookieConstants();

        return get_userdata($userId);
    }

    public function canOneClickLoginAs($userId)
    {
        if (get_user_meta($userId, EnforceSuspendedUser::META_KEY, true)) {
            return false;
        }

        if (!is_multisite()) {
            return true;
        }

        if (is_super_admin($userId) && is_main_site()) {
            return true;
        }

        if (!is_user_member_of_blog($userId, get_current_blog_id())) {
            return false;
        }

        if (!is_super_admin($userId)) {
            return true;
        }

        return (bool) apply_filters('wp_umbrella_one_click_allow_super_admin_on_subsite', false, $userId);
    }

    public function getHash($value)
    {
        if ($value === null) {
            $value = '';
        }

        if (!function_exists('wp_hash')) {
            include_once ABSPATH . '/wp-includes/pluggable.php';
        }

        if (!wp_umbrella_is_new_hash()) {
            return wp_hash($value);
        }

        $algosAvailable = function_exists('hash_algos') ? hash_algos() : [];

        if (in_array('sha256', $algosAvailable, true) && function_exists('hash')) {
            return hash('sha256', $value);
        } elseif (in_array('md5', $algosAvailable, true) && function_exists('hash')) {
            return hash('md5', $value);
        } elseif (function_exists('md5')) {
            return md5($value);
        }

        return wp_hash($value);
    }
}
