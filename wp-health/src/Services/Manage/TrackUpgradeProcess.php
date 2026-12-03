<?php
namespace WPUmbrella\Services\Manage;

class TrackUpgradeProcess
{
    public function getPluginVersionFromFile($plugin_file)
    {
        $content = file_get_contents($plugin_file);
        if (preg_match('/Version:\s*(\S+)/', $content, $matches)) {
            return $matches[1];
        }
        return null;
    }

    /**
     * @param array $plugins [plugin-slug]
     */
    public function prepareDataBeforePluginUpdate($plugins)
    {
        global $umbrellaPreUpdateData;

        $umbrellaPreUpdateData = $this->withoutEntries($umbrellaPreUpdateData, 'plugin', $plugins);

        foreach ($plugins as $plugin) {
            $pluginData = get_plugin_data(WP_PLUGIN_DIR . '/' . $plugin);
            $oldVersion = $this->getPluginVersionFromFile(WP_PLUGIN_DIR . '/' . $plugin);

            $umbrellaPreUpdateData[] = [
                'name' => $pluginData['Name'],
                'plugin' => $plugin,
                'old_version' => $oldVersion,
                'new_version' => null,
            ];
        }
    }

    /**
     * @param array $plugins [plugin-slug]
     */
    public function getDataAfterPluginUpdate($plugins)
    {
        global $umbrellaPreUpdateData;

        foreach ($plugins as $plugin) {
            $newVersion = $this->getPluginVersionFromFile(WP_PLUGIN_DIR . '/' . $plugin);

            if (!is_array($umbrellaPreUpdateData)) {
                return $umbrellaPreUpdateData;
            }

            $umbrellaPreUpdateData = array_map(function ($item) use ($newVersion, $plugin) {
                if ($item['plugin'] !== $plugin) {
                    return $item;
                }

                $item['new_version'] = $newVersion;
                return $item;
            }, $umbrellaPreUpdateData);
        }

        return $this->onlyEntries($umbrellaPreUpdateData, 'plugin', $plugins);
    }

    public function getThemeVersionFromFile($theme)
    {
        $content = file_get_contents($theme);
        if (preg_match('/Version:\s*(\S+)/', $content, $matches)) {
            return $matches[1];
        }
        return null;
    }

    /**
     * @param array $themes [theme-slug]
     */
    public function prepareDataBeforeThemeUpdate($themes)
    {
        global $umbrellaPreUpdateData;

        $umbrellaPreUpdateData = $this->withoutEntries($umbrellaPreUpdateData, 'theme', $themes);

        foreach ($themes as $theme) {
            $themeData = wp_get_theme($theme);
            $oldVersion = $this->getThemeVersionFromFile(get_theme_root() . DIRECTORY_SEPARATOR . $theme . DIRECTORY_SEPARATOR . 'style.css');

            $umbrellaPreUpdateData[] = [
                'name' => $themeData['Name'],
                'theme' => $theme,
                'old_version' => $oldVersion,
                'new_version' => null,
            ];
        }
    }

    public function getDataAfterThemeUpdate($themes)
    {
        global $umbrellaPreUpdateData;

        foreach ($themes as $theme) {
            $newVersion = $this->getThemeVersionFromFile(get_theme_root() . DIRECTORY_SEPARATOR . $theme . DIRECTORY_SEPARATOR . 'style.css');

            if (!is_array($umbrellaPreUpdateData)) {
                return $umbrellaPreUpdateData;
            }

            $umbrellaPreUpdateData = array_map(function ($item) use ($newVersion, $theme) {
                if ($item['theme'] !== $theme) {
                    return $item;
                }

                $item['new_version'] = $newVersion;
                return $item;
            }, $umbrellaPreUpdateData);
        }

        return $this->onlyEntries($umbrellaPreUpdateData, 'theme', $themes);
    }

    /**
     * @param mixed  $entries
     * @param string $key
     * @param array  $items
     *
     * @return array
     */
    protected function withoutEntries($entries, $key, $items)
    {
        if (!is_array($entries)) {
            return [];
        }

        return array_values(array_filter($entries, function ($entry) use ($key, $items) {
            return is_array($entry) && isset($entry[$key]) && !in_array($entry[$key], $items, true);
        }));
    }

    /**
     * @param mixed  $entries
     * @param string $key
     * @param array  $items
     *
     * @return array
     */
    protected function onlyEntries($entries, $key, $items)
    {
        if (!is_array($entries)) {
            return [];
        }

        return array_values(array_filter($entries, function ($entry) use ($key, $items) {
            return is_array($entry) && isset($entry[$key]) && in_array($entry[$key], $items, true);
        }));
    }
}
