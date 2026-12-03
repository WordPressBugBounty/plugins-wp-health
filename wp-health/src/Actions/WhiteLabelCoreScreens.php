<?php
namespace WPUmbrella\Actions;

use WPUmbrella\Core\Hooks\ExecuteHooks;

/**
 * Screens of WordPress that read the plugin header straight from the file,
 * past the `all_plugins` filter the plugins list goes through.
 */
class WhiteLabelCoreScreens implements ExecuteHooks
{
    const HEADER_NAME = 'WP Umbrella';

    const HEADER_AUTHOR = 'WP Umbrella - Backup & Manage WordPress';

    const MU_PLUGIN_NAMES = ['WP Umbrella', '_WPHealthHandlerMU.php'];

    public function hooks()
    {
        add_filter('plugins_api', [$this, 'pluginInformation'], 10, 3);
        add_filter('debug_information', [$this, 'siteHealthInformation']);
        add_filter('auto_plugin_theme_update_email', [$this, 'autoUpdateEmail']);
    }

    /**
     * The "View details" modal of the plugins and updates screens. Only the
     * modal: the changelog we read for the dashboard goes through the same
     * call and must keep the real one.
     */
    public function pluginInformation($result, $action, $args)
    {
        global $pagenow;

        if ($action !== 'plugin_information' || $pagenow !== 'plugin-install.php') {
            return $result;
        }

        if (!is_object($args) || !isset($args->slug) || $args->slug !== WP_UMBRELLA_SLUG) {
            return $result;
        }

        $whiteLabel = wp_umbrella_get_service('WhiteLabel');

        if (!$whiteLabel->isBranded()) {
            return $result;
        }

        if ($whiteLabel->hidesPlugin()) {
            return new \WP_Error('plugins_api_failed', __('Plugin not found.'));
        }

        $data = $whiteLabel->getData();
        $update = $this->getUpdate();

        return (object) [
            'name' => esc_html($whiteLabel->getPluginName()),
            'slug' => WP_UMBRELLA_SLUG,
            'version' => $update !== null && isset($update->new_version) ? $update->new_version : WP_UMBRELLA_VERSION,
            'author' => esc_html((string) ($data['plugin_author'] ?? '')),
            'homepage' => esc_url((string) ($data['plugin_author_url'] ?? '')),
            'download_link' => $update !== null && isset($update->package) ? $update->package : '',
            'sections' => [
                'description' => esc_html((string) ($data['plugin_description'] ?? '')),
            ],
        ];
    }

    /**
     * @param array $info
     */
    public function siteHealthInformation($info)
    {
        $whiteLabel = wp_umbrella_get_service('WhiteLabel');

        if (!is_array($info) || !$whiteLabel->isBranded()) {
            return $info;
        }

        $data = $whiteLabel->getData();
        $hidden = $whiteLabel->hidesPlugin();

        foreach (['wp-plugins-active', 'wp-plugins-inactive'] as $section) {
            if (!isset($info[$section]['fields']) || !is_array($info[$section]['fields'])) {
                continue;
            }

            foreach ($info[$section]['fields'] as $key => $field) {
                if (!isset($field['label']) || $field['label'] !== self::HEADER_NAME) {
                    continue;
                }

                unset($info[$section]['fields'][$key]);

                if ($hidden) {
                    continue;
                }

                $name = $whiteLabel->getPluginName();
                $info[$section]['fields'][sanitize_text_field($name)] = $this->rebrand($field, $name, (string) ($data['plugin_author'] ?? ''));
            }
        }

        if (isset($info['wp-mu-plugins']['fields']) && is_array($info['wp-mu-plugins']['fields'])) {
            foreach ($info['wp-mu-plugins']['fields'] as $key => $field) {
                if (isset($field['label']) && in_array($field['label'], self::MU_PLUGIN_NAMES, true)) {
                    unset($info['wp-mu-plugins']['fields'][$key]);
                }
            }
        }

        return $info;
    }

    /**
     * @param array $email
     */
    public function autoUpdateEmail($email)
    {
        // Checked first: an email that does not name us needs no white label,
        // and reading it from a cron could cost a call to our API.
        if (!is_array($email) || !isset($email['body']) || !is_string($email['body']) || strpos($email['body'], self::HEADER_NAME) === false) {
            return $email;
        }

        $whiteLabel = wp_umbrella_get_service('WhiteLabel');

        if (!$whiteLabel->isBranded()) {
            return $email;
        }

        if ($whiteLabel->hidesPlugin()) {
            $lines = explode("\n", $email['body']);
            $email['body'] = implode("\n", array_filter($lines, function ($line) {
                return strpos($line, self::HEADER_NAME) === false;
            }));

            return $email;
        }

        $email['body'] = str_replace(self::HEADER_NAME, $whiteLabel->getPluginName(), $email['body']);

        return $email;
    }

    /**
     * @param array $field
     * @param string $name
     * @param string $author
     */
    protected function rebrand($field, $name, $author)
    {
        foreach (['label', 'value', 'debug'] as $part) {
            if (!isset($field[$part]) || !is_string($field[$part])) {
                continue;
            }

            $field[$part] = str_replace(
                [self::HEADER_AUTHOR, self::HEADER_NAME],
                [$author, $name],
                $field[$part]
            );
        }

        return $field;
    }

    protected function getUpdate()
    {
        $updates = get_site_transient('update_plugins');

        if (!is_object($updates) || !isset($updates->response[WP_UMBRELLA_BNAME])) {
            return null;
        }

        return $updates->response[WP_UMBRELLA_BNAME];
    }
}
