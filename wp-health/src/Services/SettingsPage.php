<?php
namespace WPUmbrella\Services;

use WPUmbrella\Helpers\Pages;

/**
 * Slug of the settings page.
 *
 * An agency with white label can pick its own slug, so the URL of the page no
 * longer carries our name. The API sends it whole, suffix included, and the
 * last one received is kept in an option: the white label settings fall back
 * to their defaults whenever the API does not answer, and the page must not
 * change URL every time that happens.
 */
class SettingsPage
{
    const OPTION = 'wp_umbrella_settings_page_slug';

    const MAX_LENGTH = 37;

    const MAX_PREVIOUS = 5;

    public function getSlug()
    {
        $stored = get_option(self::OPTION);

        if (is_array($stored) && isset($stored['current']) && $this->isValid($stored['current'])) {
            return $stored['current'];
        }

        return Pages::SETTINGS;
    }

    /**
     * Slugs the page answered to before, the default one included, so old
     * bookmarks and links can be sent to the current one.
     *
     * @return string[]
     */
    public function getPreviousSlugs()
    {
        $stored = get_option(self::OPTION);
        $previous = is_array($stored) && isset($stored['previous']) && is_array($stored['previous']) ? $stored['previous'] : [];

        $previous[] = Pages::SETTINGS;

        return array_values(array_diff(array_unique($previous), [$this->getSlug()]));
    }

    public function getHookSuffix()
    {
        return 'settings_page_' . $this->getSlug();
    }

    public function getUrl($args = [])
    {
        return add_query_arg(array_merge(['page' => $this->getSlug()], $args), admin_url('options-general.php'));
    }

    /**
     * @param string $slug
     */
    public function isValid($slug)
    {
        if ($slug === Pages::SETTINGS) {
            return true;
        }

        if (!is_string($slug) || strlen($slug) > self::MAX_LENGTH) {
            return false;
        }

        return (bool) preg_match('/^[a-z0-9]+(-[a-z0-9]+)+$/D', $slug);
    }

    /**
     * Keeps the slug from white label settings the API actually answered with.
     *
     * @param array $whiteLabel
     */
    public function remember($whiteLabel)
    {
        $slug = is_array($whiteLabel) && isset($whiteLabel['settings_slug']) && $this->isValid($whiteLabel['settings_slug'])
            ? $whiteLabel['settings_slug']
            : Pages::SETTINGS;

        $current = $this->getSlug();

        if ($slug === $current) {
            return;
        }

        $previous = array_slice(array_merge([$current], $this->getPreviousSlugs()), 0, self::MAX_PREVIOUS);

        update_option(self::OPTION, [
            'current' => $slug,
            'previous' => array_values(array_diff($previous, [$slug, Pages::SETTINGS])),
        ], true);
    }
}
