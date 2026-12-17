<?php
namespace WPUmbrella\Services\Provider\Compatibility;

class PremiumUpdateDetector
{
    /**
     * @param object|false $transient
     * @param string $type 'plugins' or 'themes'
     * @return object
     */
    public function enrich($transient, $type)
    {
        if (!is_object($transient)) {
            $transient = new \stdClass();
            $transient->last_checked = time();
            $transient->checked = [];
            $transient->response = [];
        }

        try {
            $enriched = apply_filters("pre_set_site_transient_update_{$type}", $transient, "update_{$type}");
        } catch (\Exception $e) {
            return $transient;
        }

        if (!is_object($enriched) || empty($enriched->response)) {
            return $transient;
        }

        foreach ($enriched->response as $basename => $updateInfo) {
            if (!isset($transient->response[$basename])) {
                $transient->response[$basename] = $updateInfo;
            }
        }

        return $transient;
    }

    public function cacheTransients()
    {
        foreach (['plugins', 'themes'] as $type) {
            $transient = get_site_transient("update_{$type}");

            if (!is_object($transient)) {
                continue;
            }

            update_option("wp_umbrella_transient_update_{$type}", $transient, false);
        }
    }

    public function cacheAdminPluginUpdates()
    {
        $transient = get_site_transient('update_plugins');
        $response = is_object($transient) && isset($transient->response) && is_array($transient->response) ? $transient->response : [];

        update_option('wp_umbrella_admin_update_plugins', $response, false);
    }

    /**
     * @return array
     */
    public function getAdminPluginUpdates()
    {
        $response = get_option('wp_umbrella_admin_update_plugins', []);

        return is_array($response) ? $response : [];
    }

    /**
     * Some premium theme updaters (Enfold) only register their update check on
     * admin_init, which the theme sync never fires. The signed admin loopback
     * runs after admin_init, so what it sees is kept for the sync and the
     * update to read.
     */
    public function cacheAdminThemeUpdates()
    {
        // A third-party filter raising an Error must not stop the rest of the
        // snapshot handler.
        try {
            $transient = $this->enrich(get_site_transient('update_themes'), 'themes');
        } catch (\Throwable $e) {
            return;
        }

        $response = [];

        foreach ((array) $transient->response as $stylesheet => $entry) {
            $entry = $this->toThemeEntry($entry);
            if ($entry !== null) {
                $response[$stylesheet] = $entry;
            }
        }

        update_option('wp_umbrella_admin_update_themes', $response, false);
    }

    /**
     * @return array
     */
    public function getAdminThemeUpdates()
    {
        $response = get_option('wp_umbrella_admin_update_themes', []);

        return is_array($response) ? $response : [];
    }

    /**
     * Adds the updates seen in the admin context for the installed themes the
     * transient has no entry for.
     *
     * @param object $transient
     * @param array $installedVersions stylesheet => installed version
     * @return object
     */
    public function addAdminThemeUpdates($transient, array $installedVersions)
    {
        if (!is_object($transient)) {
            return $transient;
        }

        if (!isset($transient->response) || !is_array($transient->response)) {
            $transient->response = [];
        }

        foreach ($this->getAdminThemeUpdates() as $stylesheet => $entry) {
            if (isset($transient->response[$stylesheet]) || !isset($installedVersions[$stylesheet])) {
                continue;
            }

            if (!$this->isNewerThemeEntry($entry, $installedVersions[$stylesheet])) {
                continue;
            }

            $transient->response[$stylesheet] = $entry;
        }

        return $transient;
    }

    /**
     * Writes the admin context update of a theme into the update_themes
     * transient when the current request cannot see it, so that the upgrader
     * finds its package.
     *
     * @param string $stylesheet
     * @param string|null $installedVersion
     * @return array|null The entry written, null when there is none to write.
     */
    public function seedAdminThemeUpdate($stylesheet, $installedVersion)
    {
        $updates = $this->getAdminThemeUpdates();

        if (!isset($updates[$stylesheet])) {
            return null;
        }

        $entry = $updates[$stylesheet];

        if (!$this->isNewerThemeEntry($entry, $installedVersion) || empty($entry['package']) || !is_string($entry['package'])) {
            return null;
        }

        $transient = get_site_transient('update_themes');
        if (!is_object($transient)) {
            $transient = new \stdClass();
            $transient->last_checked = time();
            $transient->checked = [];
        }

        if (!isset($transient->response) || !is_array($transient->response)) {
            $transient->response = [];
        }

        $transient->response[$stylesheet] = $entry;
        set_site_transient('update_themes', $transient);

        return $entry;
    }

    /**
     * Theme updaters store an array or an object; the upgrader reads an array.
     *
     * @param mixed $entry
     * @return array|null
     */
    protected function toThemeEntry($entry)
    {
        if (is_object($entry) && !($entry instanceof \__PHP_Incomplete_Class)) {
            $entry = get_object_vars($entry);
        }

        if (!is_array($entry) || !isset($entry['new_version'])) {
            return null;
        }

        if (is_int($entry['new_version']) || is_float($entry['new_version'])) {
            $entry['new_version'] = (string) $entry['new_version'];
        }

        return $entry;
    }

    /**
     * @param mixed $entry
     * @param mixed $installedVersion
     * @return bool
     */
    protected function isNewerThemeEntry($entry, $installedVersion)
    {
        if (!is_array($entry) || !isset($entry['new_version'])) {
            return false;
        }

        $newVersion = $entry['new_version'];

        if (is_int($newVersion) || is_float($newVersion)) {
            $newVersion = (string) $newVersion;
        }

        if (!is_string($newVersion) || trim($newVersion) === '' || !is_string($installedVersion) || trim($installedVersion) === '') {
            return false;
        }

        return version_compare(trim($newVersion), trim($installedVersion), '>');
    }

    public function restoreTransients()
    {
        foreach (['plugins', 'themes'] as $type) {
            add_filter("site_transient_update_{$type}", function ($value) use ($type) {
                if (is_object($value) && (!empty($value->response) || !empty($value->updates))) {
                    return $value;
                }

                $cached = get_option("wp_umbrella_transient_update_{$type}");

                if (is_object($cached)) {
                    return $cached;
                }

                return $value;
            });
        }
    }
}
