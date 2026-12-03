<?php
namespace WPUmbrella\Services\Core;

class HostManagedUpdates
{
    const NAME_SERVICE = 'CoreHostManagedUpdates';

    const KNOWN_MU_PLUGINS = [
        'hostinger-h5g-plugin.php' => 'hostinger',
    ];

    /**
     * @return array{host: string, source: string}|null
     */
    public function detect()
    {
        if (!$this->rawHoldsOffers() || $this->filteredHoldsOffers()) {
            return null;
        }

        $muPlugin = $this->knownMuPlugin();

        if ($muPlugin !== null) {
            return [
                'host' => self::KNOWN_MU_PLUGINS[$muPlugin],
                'source' => basename($muPlugin, '.php'),
            ];
        }

        if (has_filter('pre_site_transient_update_core') === false && has_filter('site_transient_update_core') === false) {
            return null;
        }

        return [
            'host' => 'unknown',
            'source' => 'filter',
        ];
    }

    /**
     * @return bool
     */
    public function bypass()
    {
        $hooks = ['pre_site_transient_update_core', 'site_transient_update_core', 'pre_option_update_core'];
        $hooked = false;

        foreach ($hooks as $hook) {
            if (has_filter($hook) !== false) {
                remove_all_filters($hook);
                $hooked = true;
            }
        }

        return $hooked;
    }

    protected function rawHoldsOffers()
    {
        if (wp_using_ext_object_cache()) {
            return $this->holdsOffers(wp_cache_get('update_core', 'site-transient'));
        }

        return $this->holdsOffers(get_site_option('_site_transient_update_core'));
    }

    protected function filteredHoldsOffers()
    {
        return $this->holdsOffers(wp_umbrella_get_service('WordPressContext')->getTransient('update_core'));
    }

    protected function holdsOffers($transient)
    {
        return is_object($transient) && !empty($transient->updates) && is_array($transient->updates);
    }

    protected function knownMuPlugin()
    {
        if (!function_exists('wp_get_mu_plugins')) {
            return null;
        }

        foreach (wp_get_mu_plugins() as $file) {
            $name = basename($file);

            if (isset(self::KNOWN_MU_PLUGINS[$name])) {
                return $name;
            }
        }

        return null;
    }
}
