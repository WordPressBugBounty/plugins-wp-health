<?php
namespace WPUmbrella\Services\Forms;

use WPUmbrella\Services\Forms\Definitions\FormDefinitionValidator;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * What a form depends on. When the hash moves, the last journey no longer proves
 * that the form works. A Contact Form 7 form is read through its API and the
 * captcha keys only enter as a hash; a form described by a definition with a
 * `testMode` is read where the definition says (version 2).
 */
class FormFingerprint
{
    const VERSION_GENERIC = 2;

    const MAX_FORM_COLUMNS = 4;

    const COLUMN_PATTERN = '/^[a-z0-9_]{1,64}$/D';

    /** @var array|null The plugin versions, read once per instance */
    protected $pluginVersions = null;

    /** @var array [postId => array|null] The component of each Elementor post, read once per instance */
    protected $elementorPosts = [];

    /** @var int What is left of the byte budget of `_elementor_data` for this instance */
    protected $elementorBytesLeft = ElementorForms::MAX_SCAN_BYTES;

    const EXTRA_HOOKS = [
        'wp_mail', 'pre_wp_mail', 'phpmailer_init', 'wp_mail_from', 'wp_mail_from_name', 'wp_mail_content_type', 'wp_mail_failed',
        'script_loader_tag', 'script_loader_src',
    ];

    const FORM_PROPS = ['form', 'mail', 'mail_2', 'additional_settings'];

    /**
     * @param \WPCF7_ContactForm $form
     * @param int[] $pageIds The published pages that embed the form.
     *
     * @return array{hash: string, components: array}
     */
    public function build($form, array $pageIds)
    {
        $components = [
            'form' => $this->getFormComponent($form),
            'plugins' => $this->getHookedPlugins(function ($hook) {
                return strpos($hook, 'wpcf7') === 0 || in_array($hook, self::EXTRA_HOOKS, true);
            }),
            'theme' => $this->getTheme(),
            'formPlugin' => defined('WPCF7_VERSION') ? (string) WPCF7_VERSION : '',
            'wordpress' => $this->getWordPressVersion(),
            'captcha' => $this->getCaptchaComponent(),
            'pages' => $this->getPages($pageIds),
        ];

        return ['hash' => $this->shorten($components, 16), 'components' => $components];
    }

    /**
     * @param array      $definition A definition with an inventory and a testMode
     * @param int|string $formId
     * @param int[]      $pageIds    The published pages that embed the form.
     *
     * @return array{hash: string, components: array}
     */
    public function buildGeneric(array $definition, $formId, array $pageIds)
    {
        $hooks = array_flip(array_merge($this->getDeclaredHooks($definition), self::EXTRA_HOOKS));

        $components = [
            'form' => $this->getGenericFormComponent($definition, $formId),
            'plugins' => $this->getHookedPlugins(function ($hook) use ($hooks) {
                return isset($hooks[$hook]);
            }),
            'theme' => $this->getTheme(),
            'formPlugin' => (string) wp_umbrella_get_service('FormDefinitionStore')->getTargetVersion($definition),
            'wordpress' => $this->getWordPressVersion(),
            'pages' => $this->getPages($pageIds),
        ];

        return ['hash' => $this->shorten($components, 16), 'components' => $components];
    }

    /**
     * The Elementor posts read for the fingerprints share the byte budget of the scan
     * that listed their forms (ElementorForms::MAX_SCAN_BYTES): what it left.
     */
    public function setElementorBudget($bytes)
    {
        $this->elementorBytesLeft = max(0, (int) $bytes);
    }

    /**
     * The hooks a submission of the form runs, as the definition declares them.
     *
     * @return string[]
     */
    public function getDeclaredHooks(array $definition)
    {
        $submission = isset($definition['submission']) && is_array($definition['submission']) ? $definition['submission'] : [];
        $testMode = isset($definition['testMode']) && is_array($definition['testMode']) ? $definition['testMode'] : [];
        $hooks = [];

        foreach ([
            isset($submission['mailHooks']) ? $submission['mailHooks'] : [],
            isset($submission['asyncActions']) ? $submission['asyncActions'] : [],
            isset($testMode['integrationHooks']) ? $testMode['integrationHooks'] : [],
            isset($testMode['removeCallbacks']) ? $testMode['removeCallbacks'] : [],
        ] as $list) {
            foreach (is_array($list) ? $list : [] as $entry) {
                if (is_array($entry) && isset($entry['hook'])) {
                    $entry = $entry['hook'];
                }

                if (is_string($entry) && $entry !== '') {
                    $hooks[$entry] = true;
                }
            }
        }

        return array_keys($hooks);
    }

    protected function getPages(array $pageIds)
    {
        $pages = [];

        foreach ($pageIds as $pageId) {
            $pages[(int) $pageId] = (string) get_post_field('post_modified_gmt', (int) $pageId);
        }

        ksort($pages);

        return $pages;
    }

    /**
     * The form post, or the columns the definition names: of the form row,
     * of the row of a linked table keyed by the form id, or both.
     *
     * @return array|null null when the form cannot be read
     */
    protected function getGenericFormComponent(array $definition, $formId)
    {
        global $wpdb;

        $inventory = $definition['inventory'];

        if ($inventory['source'] === 'postType') {
            if (!is_int($formId) || empty($inventory['postTypes'])) {
                return null;
            }

            $placeholders = implode(', ', array_fill(0, count($inventory['postTypes']), '%s'));
            $row = $wpdb->get_row($wpdb->prepare(
                "SELECT post_modified_gmt, post_content FROM {$wpdb->posts} WHERE ID = %d AND post_type IN ({$placeholders}) LIMIT 1",
                array_merge([$formId], array_values($inventory['postTypes']))
            ), ARRAY_A);

            if (!is_array($row)) {
                return null;
            }

            return [
                'modified' => (string) $row['post_modified_gmt'],
                'content' => $this->shorten((string) $row['post_content'], 12),
            ];
        }

        if ($inventory['source'] === 'elementor') {
            return $this->getElementorFormComponent($formId);
        }

        $fingerprint = isset($definition['testMode']['fingerprint']) && is_array($definition['testMode']['fingerprint']) ? $definition['testMode']['fingerprint'] : [];
        $values = [];

        if (isset($fingerprint['columns'])) {
            $values = $this->readFormRow(
                isset($inventory['table']) ? $inventory['table'] : null,
                isset($inventory['id']) ? $inventory['id'] : null,
                $fingerprint['columns'],
                $formId
            );

            if ($values === null) {
                return null;
            }
        }

        if (isset($fingerprint['linked'])) {
            $linked = is_array($fingerprint['linked']) ? $fingerprint['linked'] : [];
            $row = $this->readFormRow(
                isset($linked['table']) ? $linked['table'] : null,
                isset($linked['form']) ? $linked['form'] : null,
                isset($linked['columns']) ? $linked['columns'] : null,
                $formId
            );

            if ($row === null) {
                return null;
            }

            $values['linked'] = $row;
        }

        return empty($values) ? null : $values;
    }

    /**
     * The post holding an Elementor form: its modification date and a hash of its
     * `_elementor_data`, so any edit of the page moves the fingerprint (coarser than a
     * table source, which reads the form's own row). The forms of one post share
     * one read. A global widget is fingerprinted by the post that uses it: an edit of
     * its template alone does not move the fingerprint.
     *
     * @return array|null null when the form's post cannot be read, is not published or is past the byte budget
     */
    protected function getElementorFormComponent($formId)
    {
        global $wpdb;

        if (!is_string($formId) || !preg_match(FormsInventory::ELEMENTOR_KEY_PATTERN, $formId)) {
            return null;
        }

        $postId = (int) explode(':', $formId, 2)[0];

        if (array_key_exists($postId, $this->elementorPosts)) {
            return $this->elementorPosts[$postId];
        }

        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT p.post_modified_gmt AS modified, p.post_type AS postType, p.post_status AS postStatus, pm.meta_value AS content FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID WHERE p.ID = %d AND p.post_status = %s AND p.post_type <> %s AND pm.meta_key = %s AND LENGTH(pm.meta_value) <= %d LIMIT 1",
            $postId,
            'publish',
            'revision',
            ElementorForms::DATA_KEY,
            min(ElementorForms::MAX_DATA_BYTES, $this->elementorBytesLeft)
        ), ARRAY_A);

        if (!is_array($row) || !isset($row['postStatus'], $row['postType']) || $row['postStatus'] !== 'publish' || $row['postType'] === 'revision') {
            return $this->elementorPosts[$postId] = null;
        }

        $this->elementorBytesLeft = max(0, $this->elementorBytesLeft - strlen((string) $row['content']));

        return $this->elementorPosts[$postId] = [
            'modified' => (string) $row['modified'],
            'content' => $this->shorten((string) $row['content'], 12),
        ];
    }

    /**
     * The shortened columns of the row of a table whose key is the form id.
     *
     * @return array|null null when the read is malformed or finds no row
     */
    protected function readFormRow($table, $key, $columns, $formId)
    {
        global $wpdb;

        $columns = $this->getFormColumns($columns);

        if (empty($columns)
            || !wp_umbrella_get_service('FormTestOperations')->isEntryTable($table)
            || !is_string($key) || !preg_match(FormDefinitionValidator::IDENTIFIER_PATTERN, $key)
        ) {
            return null;
        }

        $select = implode(', ', array_map(function ($column) {
            return "`{$column}`";
        }, $columns));
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT {$select} FROM `{$wpdb->prefix}{$table}` WHERE `{$key}` = " . (is_int($formId) ? '%d' : '%s') . ' LIMIT 1',
            $formId
        ), ARRAY_A);

        if (!is_array($row) || !empty($wpdb->last_error)) {
            return null;
        }

        $values = [];

        foreach ($columns as $column) {
            $values[$column] = $this->shorten(isset($row[$column]) ? (string) $row[$column] : null, 12);
        }

        return $values;
    }

    /**
     * @return string[]
     */
    protected function getFormColumns($columns)
    {
        if (!is_array($columns) || count($columns) > self::MAX_FORM_COLUMNS) {
            return [];
        }

        foreach ($columns as $column) {
            if (!is_string($column) || !preg_match(self::COLUMN_PATTERN, $column)) {
                return [];
            }
        }

        return array_values(array_unique($columns));
    }

    protected function getFormComponent($form)
    {
        $props = [];

        foreach (self::FORM_PROPS as $name) {
            $props[$name] = $this->shorten($form->prop($name), 12);
        }

        return $props;
    }

    /**
     * The plugins with a callback on a hook the form depends on, and their
     * version. WP Umbrella itself is left out: its updates must not move it.
     *
     * @param callable $accepts Whether a hook counts
     *
     * @return array<string, string>
     */
    protected function getHookedPlugins($accepts)
    {
        global $wp_filter;

        $integrations = wp_umbrella_get_service('FormTestIntegrations');
        $versions = $this->getPluginVersions();
        $own = $integrations->getOwnPluginDirectory();
        $hooked = [];

        foreach ((array) $wp_filter as $hook => $handlers) {
            if (!$accepts((string) $hook)) {
                continue;
            }

            if (!is_object($handlers) || empty($handlers->callbacks)) {
                continue;
            }

            foreach ($handlers->callbacks as $callbacks) {
                foreach ($callbacks as $callback) {
                    $owner = $integrations->getOwner($callback['function']);

                    if ($owner === FormTestIntegrations::CORE || $owner === $own) {
                        continue;
                    }

                    $hooked[$owner] = $this->getOwnerVersion($owner, $versions);
                }
            }
        }

        ksort($hooked);

        return $hooked;
    }

    protected function getOwnerVersion($owner, array $versions)
    {
        if (isset($versions[$owner])) {
            return (string) $versions[$owner];
        }

        if (strpos($owner, 'mu:') === 0 && defined('WPMU_PLUGIN_DIR')) {
            return (string) @filemtime(WPMU_PLUGIN_DIR . '/' . substr($owner, 3));
        }

        return '';
    }

    /**
     * @return array<string, string> Plugin directory => version.
     */
    protected function getPluginVersions()
    {
        if ($this->pluginVersions !== null) {
            return $this->pluginVersions;
        }

        if (!function_exists('get_plugins')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        $versions = [];

        foreach (get_plugins() as $file => $data) {
            $versions[explode('/', $file)[0]] = isset($data['Version']) ? $data['Version'] : '';
        }

        $this->pluginVersions = $versions;

        return $versions;
    }

    protected function getTheme()
    {
        $theme = wp_get_theme();

        return $theme->get_stylesheet() . ' ' . $theme->get('Version');
    }

    protected function getWordPressVersion()
    {
        global $wp_version;

        return (string) $wp_version;
    }

    protected function getCaptchaComponent()
    {
        if (!class_exists('WPCF7')) {
            return $this->shorten([], 12);
        }

        return $this->shorten([\WPCF7::get_option('recaptcha'), \WPCF7::get_option('turnstile')], 12);
    }

    protected function shorten($value, $length)
    {
        return substr(hash('sha256', (string) wp_json_encode($value)), 0, $length);
    }
}
