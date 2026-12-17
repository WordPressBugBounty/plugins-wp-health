<?php
namespace WPUmbrella\Services\Forms\Definitions;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Keeps the form definitions pushed by WP Umbrella, with the bundled set as a
 * fallback until the first push. A form plugin activated after a push uses
 * its bundled definition until the next sync: the worker chose for the
 * plugins active when it pushed, not for this one. A rejected definition is
 * left out of the hash and its integration uses its bundled definition.
 */
class FormDefinitionStore
{
    const OPTION = 'wp_umbrella_form_definitions';

    const SOURCE_PUSHED = 'pushed';

    const SOURCE_BUNDLED = 'bundled';

    const BUNDLED_FILE = 'form-definitions.json';

    const MAIL_HOOKS_OPTION = 'wp_umbrella_form_mail_hooks';

    /** A definition from this version, with no maximum, takes any installed version without reading it */
    const UNBOUNDED_MIN_VERSION = '1.0.0';

    protected static $loaded = null;

    /** @var array The installed versions read in this request, by target */
    protected $versions = [];

    /**
     * @param array $entries [['id' => string, 'definition' => string]]
     *
     * @return array ['hash' => string, 'accepted' => string[], 'rejected' => [['id' => string, 'reason' => string]]]
     */
    public function save(array $entries)
    {
        $validator = wp_umbrella_get_service('FormDefinitionValidator');
        $stored = [];
        $accepted = [];
        $rejected = [];

        foreach ($this->sortById($entries) as $entry) {
            $reason = $validator->validate($entry['definition']);

            if ($reason === null) {
                $stored[] = [
                    'id' => $entry['id'],
                    'definition' => $entry['definition'],
                    'reason' => null,
                ];
                $accepted[] = $entry['id'];
                continue;
            }

            $rejection = [
                'id' => $entry['id'],
                'reason' => $reason,
            ];
            $stored[] = $rejection;
            $rejected[] = $rejection;
        }

        $hash = $this->hash(array_filter($stored, function ($entry) {
            return $entry['reason'] === null;
        }));
        $activeAtPush = array_column($this->fromBundled()['definitions'], 'integration');

        update_option(self::OPTION, ['hash' => $hash, 'entries' => $stored, 'activeAtPush' => $activeAtPush], false);
        static::$loaded = null;
        $this->load();

        return [
            'hash' => $hash,
            'accepted' => $accepted,
            'rejected' => $rejected,
        ];
    }

    /**
     * @return array The accepted definitions, decoded, by priority then id
     */
    public function getDefinitions()
    {
        return $this->load()['definitions'];
    }

    /**
     * Every bundled definition, whether its plugin is active or not.
     *
     * @return array
     */
    public function getBundledDefinitions()
    {
        $definitions = [];

        foreach ($this->readBundled() as $entry) {
            $definition = isset($entry['definition']) && is_string($entry['definition']) ? json_decode($entry['definition'], true) : null;

            if (is_array($definition)) {
                $definitions[] = $definition;
            }
        }

        return $this->sortByPriority($definitions);
    }

    /**
     * The `submission.mailHooks` of the definitions, read on every request
     * before any definition is needed, so kept apart in an autoloaded option.
     * load() rewrites it when the definitions change. It also keeps a hash of
     * the active plugins and theme it was computed for, so an activation is
     * seen by the next request even when nothing loads the definitions there,
     * as in the Gravity Forms asynchronous notifications request.
     *
     * @return array [integration => mailHooks]
     */
    public function getMailHooks()
    {
        return $this->readMailCache()['mailHooks'];
    }

    /**
     * The `submission.asyncActions` of the definitions, kept with the mail
     * hooks for the same reason: the Action Scheduler request that sends the
     * emails never loads the definitions.
     *
     * @return array [action hook => integration]
     */
    public function getAsyncActions()
    {
        return $this->readMailCache()['asyncActions'];
    }

    /**
     * The shortcodes and blocks of the `embeds` of the definitions, kept with
     * the mail hooks for the same reason: they are read on every front-end
     * request that renders a shortcode or a block (FormRenderTracking).
     *
     * @return array ['shortcodes' => [name => [['integration' => string, 'attribute' => string]]], 'blocks' => [name => [...]]]
     */
    public function getRenderEmbeds()
    {
        return $this->readMailCache()['renderEmbeds'];
    }

    /**
     * @return array ['hash' => string|null, 'source' => string, 'rejected' => [['id' => string, 'reason' => string]]]
     */
    public function getStatus()
    {
        $loaded = $this->load();

        return [
            'hash' => $loaded['hash'],
            'source' => $loaded['source'],
            'rejected' => $loaded['rejected'],
        ];
    }

    /**
     * @param array $entries [['id' => string, 'definition' => string]]
     *
     * @return string
     */
    public function hash(array $entries)
    {
        $hashes = [];

        foreach ($this->sortById($entries) as $entry) {
            $hashes[] = hash('sha256', $entry['definition']);
        }

        return hash('sha256', implode("\n", $hashes));
    }

    protected function load()
    {
        if (static::$loaded !== null) {
            return static::$loaded;
        }

        $stored = get_option(self::OPTION, null);

        static::$loaded = $this->isStored($stored) ? $this->fromStored($stored) : $this->fromBundled();
        $cached = [
            'active' => $this->activeHash(),
            'mailHooks' => $this->toMailHooks(static::$loaded['definitions']),
            'asyncActions' => $this->toAsyncActions(static::$loaded['definitions']),
            'renderEmbeds' => $this->toRenderEmbeds(static::$loaded['definitions']),
        ];

        if (get_option(self::MAIL_HOOKS_OPTION, null) !== $cached) {
            update_option(self::MAIL_HOOKS_OPTION, $cached, true);
        }

        return static::$loaded;
    }

    protected function readMailCache()
    {
        $cached = get_option(self::MAIL_HOOKS_OPTION, null);

        if (is_array($cached) && isset($cached['active'], $cached['mailHooks'], $cached['asyncActions'], $cached['renderEmbeds']) && is_array($cached['mailHooks']) && is_array($cached['asyncActions']) && is_array($cached['renderEmbeds']) && $cached['active'] === $this->activeHash()) {
            return $cached;
        }

        $definitions = $this->load()['definitions'];

        return [
            'mailHooks' => $this->toMailHooks($definitions),
            'asyncActions' => $this->toAsyncActions($definitions),
            'renderEmbeds' => $this->toRenderEmbeds($definitions),
        ];
    }

    protected function toRenderEmbeds(array $definitions)
    {
        $embeds = ['shortcodes' => [], 'blocks' => []];

        foreach ($definitions as $definition) {
            foreach (!empty($definition['embeds']['shortcodes']) ? $definition['embeds']['shortcodes'] : [] as $shortcode) {
                foreach ($shortcode['names'] as $name) {
                    $embeds['shortcodes'][$name][] = ['integration' => $definition['integration'], 'attribute' => $shortcode['attribute']];
                }
            }

            foreach (!empty($definition['embeds']['blocks']) ? $definition['embeds']['blocks'] : [] as $block) {
                $embeds['blocks'][$block['name']][] = ['integration' => $definition['integration'], 'attribute' => $block['attribute']];
            }
        }

        return $embeds;
    }

    protected function toMailHooks(array $definitions)
    {
        $mailHooks = [];

        foreach ($definitions as $definition) {
            if (!empty($definition['submission']['mailHooks']) && !isset($mailHooks[$definition['integration']])) {
                $mailHooks[$definition['integration']] = $definition['submission']['mailHooks'];
            }
        }

        return $mailHooks;
    }

    protected function toAsyncActions(array $definitions)
    {
        $actions = [];

        foreach ($definitions as $definition) {
            foreach (!empty($definition['submission']['asyncActions']) ? $definition['submission']['asyncActions'] : [] as $action) {
                if (!isset($actions[$action])) {
                    $actions[$action] = $definition['integration'];
                }
            }
        }

        return $actions;
    }

    protected function isStored($stored)
    {
        if (!is_array($stored) || !isset($stored['hash'], $stored['entries']) || !is_string($stored['hash']) || !is_array($stored['entries'])) {
            return false;
        }

        foreach ($stored['entries'] as $entry) {
            if (!is_array($entry) || !isset($entry['id']) || !is_string($entry['id']) || !array_key_exists('reason', $entry)) {
                return false;
            }

            if ($entry['reason'] === null ? !isset($entry['definition']) || !is_string($entry['definition']) : !is_string($entry['reason'])) {
                return false;
            }
        }

        return true;
    }

    protected function fromStored(array $stored)
    {
        $definitions = [];
        $rejected = [];
        $rejectedIntegrations = [];

        foreach ($stored['entries'] as $entry) {
            if ($entry['reason'] !== null) {
                $rejected[] = [
                    'id' => $entry['id'],
                    'reason' => $entry['reason'],
                ];
                $rejectedIntegrations[] = substr($entry['id'], 0, (int) strrpos($entry['id'], '@'));
                continue;
            }

            $definition = json_decode($entry['definition'], true);

            if (is_array($definition)) {
                $definitions[] = $definition;
            }
        }

        $activeAtPush = isset($stored['activeAtPush']) && is_array($stored['activeAtPush']) ? $stored['activeAtPush'] : null;
        $pushed = array_column($definitions, 'integration');

        foreach ($this->fromBundled()['definitions'] as $definition) {
            $integration = $definition['integration'];
            $leftOut = $activeAtPush !== null && !in_array($integration, $activeAtPush, true);
            $replacesRejected = in_array($integration, $rejectedIntegrations, true) && !in_array($integration, $pushed, true);

            if ($leftOut || $replacesRejected) {
                $definitions[] = $definition;
            }
        }

        return [
            'hash' => $stored['hash'],
            'source' => self::SOURCE_PUSHED,
            'rejected' => $rejected,
            'definitions' => $this->sortByPriority($definitions),
        ];
    }

    protected function readBundled()
    {
        $bundled = json_decode((string) file_get_contents(__DIR__ . '/' . self::BUNDLED_FILE), true);

        return is_array($bundled) && isset($bundled['definitions']) && is_array($bundled['definitions']) ? $bundled['definitions'] : [];
    }

    /**
     * @return bool Whether a plugin or the theme the definition targets is active
     */
    public function isActive(array $definition)
    {
        return $this->hasActiveTarget($definition, $this->readActive());
    }

    /**
     * @return string The version of the first active target of the definition, '' when none can be read
     */
    public function getTargetVersion(array $definition)
    {
        $active = $this->readActive();

        foreach ($definition['targets'] as $target) {
            if ($this->isTargetActive($target, $active)) {
                $version = $this->readVersion($target);

                return $version === null ? '' : $version;
            }
        }

        return '';
    }

    protected function readActive()
    {
        return [
            'plugins' => (array) get_option('active_plugins', []),
            'sitewidePlugins' => (array) get_site_option('active_sitewide_plugins', []),
            'template' => get_template(),
        ];
    }

    protected function fromBundled()
    {
        $entries = $this->readBundled();
        $active = $this->readActive();
        $definitions = [];

        foreach ($entries as $entry) {
            $definition = isset($entry['definition']) && is_string($entry['definition']) ? json_decode($entry['definition'], true) : null;

            if (is_array($definition) && $this->hasActiveTargetInRange($definition, $active)) {
                $definitions[] = $definition;
            }
        }

        return [
            'hash' => null,
            'source' => self::SOURCE_BUNDLED,
            'rejected' => [],
            'definitions' => $this->sortByPriority($definitions),
        ];
    }

    protected function activeHash()
    {
        return hash('sha256', (string) json_encode($this->readActive()));
    }

    protected function hasActiveTarget(array $definition, array $active)
    {
        foreach ($definition['targets'] as $target) {
            if ($this->isTargetActive($target, $active)) {
                return true;
            }
        }

        return false;
    }

    protected function isTargetActive(array $target, array $active)
    {
        if (isset($target['plugin']) && (in_array($target['plugin'], $active['plugins'], true) || isset($active['sitewidePlugins'][$target['plugin']]))) {
            return true;
        }

        return isset($target['theme']) && $target['theme'] === $active['template'];
    }

    /**
     * Same selection as the worker: an active target whose installed version is
     * in [minVersion, maxVersion). The version is only read for a definition
     * with a real bound, and a version that cannot be read excludes it.
     */
    protected function hasActiveTargetInRange(array $definition, array $active)
    {
        $bounded = version_compare($definition['minVersion'], self::UNBOUNDED_MIN_VERSION, '>') || $definition['maxVersion'] !== null;

        foreach ($definition['targets'] as $target) {
            if (!$this->isTargetActive($target, $active)) {
                continue;
            }

            if (!$bounded) {
                return true;
            }

            $version = $this->readVersion($target);

            if ($version !== null && version_compare($version, $definition['minVersion'], '>=') && ($definition['maxVersion'] === null || version_compare($version, $definition['maxVersion'], '<'))) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return string|null The version in the header of the plugin or of the theme
     */
    protected function readVersion(array $target)
    {
        $key = isset($target['plugin']) ? 'plugin:' . $target['plugin'] : 'theme:' . $target['theme'];

        if (!array_key_exists($key, $this->versions)) {
            $this->versions[$key] = isset($target['plugin']) ? $this->readPluginVersion($target['plugin']) : $this->readThemeVersion($target['theme']);
        }

        return $this->versions[$key];
    }

    protected function readPluginVersion($plugin)
    {
        $data = get_file_data(WP_PLUGIN_DIR . '/' . $plugin, ['Version' => 'Version'], 'plugin');
        $version = is_array($data) && isset($data['Version']) ? trim((string) $data['Version']) : '';

        return $version === '' ? null : $version;
    }

    protected function readThemeVersion($template)
    {
        $version = trim((string) wp_get_theme($template)->get('Version'));

        return $version === '' ? null : $version;
    }

    protected function sortById(array $entries)
    {
        usort($entries, function ($left, $right) {
            return strcmp($left['id'], $right['id']);
        });

        return $entries;
    }

    protected function sortByPriority(array $definitions)
    {
        usort($definitions, function ($left, $right) {
            if ($left['priority'] !== $right['priority']) {
                return $left['priority'] < $right['priority'] ? -1 : 1;
            }

            // Two ranges of one integration are open at the top and can both be
            // active: the one with the highest minVersion is the newest, and the
            // resolver takes the first match, so it has to come first.
            if ($left['integration'] === $right['integration'] && $left['minVersion'] !== $right['minVersion']) {
                return version_compare($left['minVersion'], $right['minVersion']) > 0 ? -1 : 1;
            }

            return strcmp($left['id'], $right['id']);
        });

        return $definitions;
    }
}
