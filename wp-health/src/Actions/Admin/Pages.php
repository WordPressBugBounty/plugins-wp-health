<?php
namespace WPUmbrella\Actions\Admin;

use WPUmbrella\Core\Hooks\ExecuteHooksBackend;

class Pages implements ExecuteHooksBackend
{
    const SETTINGS_ARGS = ['support', 'credentials', 'wpu_connect', 'wpu_connect_error'];

    protected $optionService;

    protected $getOwnerService;

    protected $owner;

    protected $options;

    public function __construct()
    {
        $this->optionService = wp_umbrella_get_service('Option');
        $this->getOwnerService = wp_umbrella_get_service('Owner');
    }

    public function hooks()
    {
        add_action('admin_menu', [$this, 'addPage']);
        add_action('admin_page_access_denied', [$this, 'redirectPreviousSlug']);
    }

    /**
     * Add menu and sub pages.
     *
     * @see admin_menu
     */
    public function addPage()
    {
        if (!wp_umbrella_current_user_can_manage_settings()) {
            return;
        }

        $whiteLabel = wp_umbrella_get_service('WhiteLabel');

        // Read first: a cache that was just cleared is refilled here, and that
        // is when a new slug is stored. Taken before, the page would register
        // under the previous one while every link already points to the new.
        $pluginName = esc_html($whiteLabel->getPluginName());
        $slug = wp_umbrella_get_service('SettingsPage')->getSlug();

        add_options_page(
            $pluginName,
            $pluginName,
            'manage_options',
            $slug,
            [$this, 'settings']
        );

        // Out of the menu only: the page stays reachable by its address.
        if ($whiteLabel->hideMenu()) {
            remove_submenu_page('options-general.php', $slug);
        }
    }

    /**
     * Sends a bookmark or a link to a slug the page no longer answers to on to
     * the current one. WordPress refuses an unknown page while it builds the
     * menu, before admin_init, and this action is the last call before it does.
     */
    public function redirectPreviousSlug()
    {
        global $pagenow;

        if (!in_array($pagenow, ['options-general.php', 'admin.php'], true) || !isset($_GET['page']) || !wp_umbrella_current_user_can_manage_settings()) {
            return;
        }

        $settingsPage = wp_umbrella_get_service('SettingsPage');

        if (!in_array($_GET['page'], $settingsPage->getPreviousSlugs(), true)) {
            return;
        }

        $args = array_filter(array_intersect_key(wp_unslash($_GET), array_flip(self::SETTINGS_ARGS)), 'is_scalar');

        wp_safe_redirect($settingsPage->getUrl(array_map('rawurlencode', $args)));
        exit;
    }

    public function settings()
    {
        if (wp_umbrella_allowed()) {
            $this->owner = $this->getOwnerService->getOwnerImplicitApiKey();
            $this->options = $this->optionService->getOptions();

            $backupVersion = get_option('wp_umbrella_backup_version');

            if (
                isset($this->owner['project']) &&
                isset($this->owner['project']['ProjectBackupSetting']) &&
                isset($this->owner['project']['ProjectBackupSetting']['process_version']) &&
                $this->owner['project']['ProjectBackupSetting']['process_version'] !== $backupVersion
            ) {
                update_option('wp_umbrella_backup_version', $this->owner['project']['ProjectBackupSetting']['process_version'], false);
            }
        }

        include_once WP_UMBRELLA_TEMPLATES_ADMIN_PAGES . '/settings.php';
    }
}
