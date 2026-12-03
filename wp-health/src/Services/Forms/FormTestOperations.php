<?php
namespace WPUmbrella\Services\Forms;

use WPUmbrella\Services\Forms\Definitions\FormDefinitionValidator;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The operations the `testMode` of a definition applies to one test request
 * (ADR-004, section 2): callbacks removed by name, then filters forced to a
 * constant. `restore()` undoes them in reverse order.
 *
 * A name only removes the callbacks registered under it; nothing named by a
 * definition is ever added or called. The rules are the ones the validator
 * applies, checked again on each entry.
 */
class FormTestOperations
{
    const MAX_OPERATIONS = 16;

    const MAX_HOOK_LENGTH = 96;

    const MAX_CALLBACK_LENGTH = 128;

    const HOOK_PATTERN = '/^[a-z0-9_]+(\/[a-z0-9_]+)*$/D';

    const CALLBACK_PATTERN = '/^\\\\?[A-Za-z_][A-Za-z0-9_]*(\\\\[A-Za-z_][A-Za-z0-9_]*)*(::[A-Za-z_][A-Za-z0-9_]*)?$/D';

    const TABLE_PATTERN = '/^[a-z0-9_]{1,64}$/D';

    const REFUSED_HOOKS = [
        'all', 'query', 'init', 'shutdown', 'pre_http_request',
        'user_has_cap', 'map_meta_cap', 'determine_current_user', 'authenticate',
        'pre_delete_post', 'pre_trash_post', 'pre_untrash_post', 'pre_delete_attachment',
        'schedule_event', 'pre_schedule_event',
    ];

    const REFUSED_HOOK_PREFIXES = ['wp_mail', 'phpmailer', 'pre_wp_mail', 'http_api_', 'action_scheduler'];

    /** Refused wherever they appear in the name: the plugin's own options and filters. */
    const REFUSED_HOOK_FRAGMENTS = ['wp_umbrella'];

    const OWN_NAMESPACE = 'wpumbrella\\';

    const ROLES = ['captcha', 'antispam', 'async', 'integration'];

    /** [[hook, callback, priority, acceptedArgs]] in the order they were removed. */
    protected $removed = [];

    /** [[hook, callback]] */
    protected $forced = [];

    protected $removedNames = [];

    /**
     * Removes the named callbacks, then forces the filters.
     *
     * @param array $testMode The `testMode` of the definition, decoded as arrays
     */
    public function apply(array $testMode)
    {
        $this->removeCallbacks(isset($testMode['removeCallbacks']) ? $testMode['removeCallbacks'] : []);
        $this->forceFilters(isset($testMode['forceFilters']) ? $testMode['forceFilters'] : []);
    }

    /**
     * Removes the callbacks registered under the given names since the last
     * pass. It can run again later in the request, for callbacks added after.
     */
    public function removeCallbacks($entries)
    {
        foreach ($this->readEntries($entries) as $entry) {
            if (!isset($entry['hook'], $entry['callback']) || !$this->isAllowedHook($entry['hook']) || !$this->isCallbackName($entry['callback'])) {
                continue;
            }

            $name = strtolower(ltrim($entry['callback'], '\\'));

            foreach ($this->findRegistered($entry['hook'], $name) as $registered) {
                if (remove_filter($entry['hook'], $registered['function'], $registered['priority'])) {
                    $this->removed[] = [$entry['hook'], $registered['function'], $registered['priority'], $registered['acceptedArgs']];
                    $this->removedNames[$entry['callback']] = true;
                }
            }
        }
    }

    public function forceFilters($entries)
    {
        foreach ($this->readEntries($entries) as $entry) {
            if (!isset($entry['hook']) || !array_key_exists('value', $entry) || !$this->isAllowedHook($entry['hook']) || !$this->isForcedValue($entry['value'])) {
                continue;
            }

            $value = $entry['value'];
            $callback = function () use ($value) {
                return $value;
            };

            add_filter($entry['hook'], $callback, PHP_INT_MAX, 0);
            $this->forced[] = [$entry['hook'], $callback];
        }
    }

    /**
     * Undoes everything, in reverse order. Calling it again does nothing.
     */
    public function restore()
    {
        foreach (array_reverse($this->forced) as $forced) {
            remove_filter($forced[0], $forced[1], PHP_INT_MAX);
        }

        foreach (array_reverse($this->removed) as $removed) {
            add_filter($removed[0], $removed[1], $removed[2], $removed[3]);
        }

        $this->forced = [];
        $this->removed = [];
    }

    /**
     * @return string[] The names that matched at least one callback, as the definition writes them
     */
    public function getRemovedNames()
    {
        return array_keys($this->removedNames);
    }

    public function isAllowedHook($hook)
    {
        if (!is_string($hook) || strlen($hook) > self::MAX_HOOK_LENGTH || preg_match(self::HOOK_PATTERN, $hook) !== 1) {
            return false;
        }

        if (in_array($hook, self::REFUSED_HOOKS, true)) {
            return false;
        }

        foreach (self::REFUSED_HOOK_PREFIXES as $prefix) {
            if (strpos($hook, $prefix) === 0) {
                return false;
            }
        }

        foreach (self::REFUSED_HOOK_FRAGMENTS as $fragment) {
            if (strpos($hook, $fragment) !== false) {
                return false;
            }
        }

        return true;
    }

    /**
     * A function, or `Class::method`, optionally namespaced, outside the plugin's own classes.
     */
    public function isCallbackName($name)
    {
        return is_string($name)
            && strlen($name) <= self::MAX_CALLBACK_LENGTH
            && preg_match(self::CALLBACK_PATTERN, $name) === 1
            && strpos(strtolower(ltrim($name, '\\')), self::OWN_NAMESPACE) !== 0;
    }

    /**
     * @param mixed $value
     */
    public function isForcedValue($value)
    {
        return $value === true || $value === false || $value === null || is_int($value);
    }

    /**
     * A table of the form plugin, named without the site prefix, never a core table.
     */
    public function isEntryTable($table)
    {
        if (!is_string($table) || preg_match(self::TABLE_PATTERN, $table) !== 1) {
            return false;
        }

        foreach (FormDefinitionValidator::CORE_TABLES as $core) {
            if ($table === $core || substr($table, -strlen($core) - 1) === '_' . $core) {
                return false;
            }
        }

        return true;
    }

    protected function readEntries($entries)
    {
        if (!is_array($entries)) {
            return [];
        }

        return array_filter(array_slice(array_values($entries), 0, self::MAX_OPERATIONS), 'is_array');
    }

    /**
     * The callbacks on a hook whose name is the given one: a function, or a
     * class and method, static or on an instance. Closures and invokable
     * objects have no name and are never matched.
     *
     * @return array [['function' => callable, 'priority' => int, 'acceptedArgs' => int]]
     */
    protected function findRegistered($hook, $name)
    {
        global $wp_filter;

        if (empty($wp_filter[$hook]) || !is_object($wp_filter[$hook]) || !isset($wp_filter[$hook]->callbacks) || !is_array($wp_filter[$hook]->callbacks)) {
            return [];
        }

        $found = [];

        foreach ($wp_filter[$hook]->callbacks as $priority => $callbacks) {
            foreach ((array) $callbacks as $registered) {
                if (!is_array($registered) || !isset($registered['function']) || $this->nameOf($registered['function']) !== $name) {
                    continue;
                }

                $found[] = [
                    'function' => $registered['function'],
                    'priority' => $priority,
                    'acceptedArgs' => isset($registered['accepted_args']) ? (int) $registered['accepted_args'] : 1,
                ];
            }
        }

        return $found;
    }

    /**
     * @return string|null Lower case, without a leading backslash
     */
    protected function nameOf($callback)
    {
        if (is_string($callback)) {
            return strtolower(ltrim($callback, '\\'));
        }

        if (!is_array($callback) || count($callback) !== 2 || !isset($callback[0], $callback[1]) || !is_string($callback[1])) {
            return null;
        }

        if (is_object($callback[0])) {
            if ($callback[0] instanceof \Closure) {
                return null;
            }

            $class = get_class($callback[0]);
        } elseif (is_string($callback[0])) {
            $class = $callback[0];
        } else {
            return null;
        }

        return strtolower(ltrim($class, '\\') . '::' . $callback[1]);
    }
}
