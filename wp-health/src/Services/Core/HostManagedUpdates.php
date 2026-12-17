<?php
namespace WPUmbrella\Services\Core;

class HostManagedUpdates
{
    const NAME_SERVICE = 'CoreHostManagedUpdates';

    const KNOWN_MU_PLUGINS = [
        'hostinger-h5g-plugin.php' => 'hostinger',
    ];

    /**
     * A known host plugin is enough on its own: the stored offers it hides are
     * often empty too, and the site must not be reported as unmanaged then.
     * An unknown filter only counts when it hides offers WordPress does hold.
     *
     * @return array{host: string, source: string}|null
     */
    public function detect()
    {
        if ($this->filteredHoldsOffers()) {
            return null;
        }

        $rawHoldsOffers = $this->rawHoldsOffers();
        $filtersUpdateCore = $this->filtersUpdateCore();
        $muPlugin = $this->knownMuPlugin();

        if ($muPlugin !== null && ($rawHoldsOffers || $filtersUpdateCore)) {
            return [
                'host' => self::KNOWN_MU_PLUGINS[$muPlugin],
                'source' => basename($muPlugin, '.php'),
            ];
        }

        if (!$rawHoldsOffers || !$filtersUpdateCore) {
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

    protected function filtersUpdateCore()
    {
        return has_filter('pre_site_transient_update_core') !== false || has_filter('site_transient_update_core') !== false;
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
