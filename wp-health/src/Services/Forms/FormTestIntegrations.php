<?php
namespace WPUmbrella\Services\Forms;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Who else listens to a Contact Form 7 submission. A test submission may reach
 * these plugins (a CRM, a newsletter list), so the user confirms them before a
 * test runs, and a new one stops the tests until they confirm again.
 */
class FormTestIntegrations
{
    const HOOKS = ['wpcf7_before_send_mail', 'wpcf7_mail_sent', 'wpcf7_mail_failed', 'wpcf7_submit'];

    const OWN_INTEGRATIONS = ['contact-form-7', 'flamingo', 'wp-health'];

    const CORE = 'core';

    /**
     * The plugin directories of the callbacks on the submission hooks, sorted.
     *
     * @return string[]
     */
    public function getHookedIntegrations()
    {
        return $this->getOwnersOn(self::HOOKS);
    }

    /**
     * The owners of the callbacks on the given hooks, sorted, without
     * WordPress itself, the plugins of OWN_INTEGRATIONS, WP Umbrella and the
     * given directories.
     *
     * @param string[] $hooks
     * @param string[] $excluded
     *
     * @return string[]
     */
    public function getOwnersOn(array $hooks, array $excluded = [])
    {
        global $wp_filter;

        $owners = [];
        $excluded = array_merge($this->getOwnIntegrations(), $excluded);

        foreach (array_unique(array_filter($hooks, 'is_string')) as $hook) {
            if (empty($wp_filter[$hook]) || empty($wp_filter[$hook]->callbacks)) {
                continue;
            }

            foreach ($wp_filter[$hook]->callbacks as $callbacks) {
                foreach ($callbacks as $callback) {
                    $owner = $this->getOwner($callback['function']);

                    if ($owner !== self::CORE && !in_array($owner, $excluded, true)) {
                        $owners[$owner] = true;
                    }
                }
            }
        }

        $list = array_keys($owners);
        sort($list);

        return $list;
    }

    /**
     * The plugin, mu-plugin or theme directory a callback is defined in:
     * "some-crm-plugin", "mu:custom.php", "theme:mytheme", "core" for WordPress
     * itself and "unknown" when the callback cannot be inspected.
     */
    public function getOwner($callback)
    {
        try {
            if (is_string($callback) && strpos($callback, '::') !== false) {
                $callback = explode('::', $callback, 2);
            }

            if (is_array($callback)) {
                $reflection = new \ReflectionMethod($callback[0], $callback[1]);
            } elseif (is_object($callback) && !($callback instanceof \Closure)) {
                $reflection = new \ReflectionMethod($callback, '__invoke');
            } else {
                $reflection = new \ReflectionFunction($callback);
            }
        } catch (\ReflectionException $e) {
            return 'unknown';
        }

        $file = wp_normalize_path((string) $reflection->getFileName());

        foreach ($this->getRoots() as $prefix => $root) {
            if (strpos($file, $root) === 0) {
                $parts = explode('/', substr($file, strlen($root)));

                return $prefix . $parts[0];
            }
        }

        return self::CORE;
    }

    protected function getRoots()
    {
        return [
            '' => wp_normalize_path(WP_PLUGIN_DIR) . '/',
            'mu:' => wp_normalize_path(WPMU_PLUGIN_DIR) . '/',
            'theme:' => wp_normalize_path(get_theme_root()) . '/',
        ];
    }

    protected function getOwnIntegrations()
    {
        return array_merge(self::OWN_INTEGRATIONS, [$this->getOwnPluginDirectory()]);
    }

    /**
     * The directory WP Umbrella is installed in.
     */
    public function getOwnPluginDirectory()
    {
        return defined('WP_UMBRELLA_DIR') ? basename(rtrim((string) WP_UMBRELLA_DIR, '/\\')) : 'wp-health';
    }
}
