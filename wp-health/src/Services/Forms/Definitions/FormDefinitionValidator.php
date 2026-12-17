<?php
namespace WPUmbrella\Services\Forms\Definitions;

use WPUmbrella\Services\Forms\FormTestOperations;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Checks a raw form definition against the closed vocabulary of its schema.
 * Every object is strict and the first failure, in the order of the fields,
 * gives the reason. Schema 2 adds `testMode` and the other places plugins keep
 * their notifications (ADR-004); a schema 1 definition is read as before.
 */
class FormDefinitionValidator
{
    const SCHEMAS = [1, 2, 3, 4, 5];

    const TEST_MODE_SCHEMA = 2;

    const EMBED_SOURCES_SCHEMA = 3;

    const FORM_ATTRIBUTE_SCHEMA = 4;

    const OXYGEN_ELEMENTS_SCHEMA = 5;

    const EMBED_SOURCES = ['postContent', 'postMeta'];

    const TEST_MODE_KEY = 'testMode';

    const REASON_INVALID_JSON = 'invalid_json';

    const REASON_UNSUPPORTED_SCHEMA = 'unsupported_schema';

    const REASON_TABLE_FORBIDDEN = 'table_forbidden';

    const REASON_INVALID_PREFIX = 'invalid:';

    const ROOT_PATH = 'definition';

    const INTEGRATION_PATTERN = '/^[a-z0-9-]{1,40}$/D';

    const LABEL_PATTERN = '/^.{1,60}$/sDu';

    const TARGET_PATTERN = '/^.{1,200}$/sDu';

    const VERSION_PATTERN = '/^\d+(\.\d+){0,3}$/D';

    const FIELD_PATH_PATTERN = '/^[A-Za-z0-9_-]{1,64}(\.[A-Za-z0-9_-]{1,64}){0,3}$/D';

    const KEY_PREFIX_PATTERN = '/^[A-Za-z0-9_-]{1,64}$/D';

    const IDENTIFIER_PATTERN = '/^[a-z0-9_]{1,64}$/D';

    const POST_TYPE_PATTERN = '/^[a-z0-9_-]{1,20}$/D';

    const META_KEY_PATTERN = '/^[A-Za-z0-9_-]{1,64}$/D';

    const EMBED_NAME_PATTERN = '/^[a-z0-9_\/-]{1,60}$/D';

    const EMBED_ATTRIBUTE_PATTERN = '/^[a-zA-Z0-9_-]{1,40}$/D';

    const ELEMENTOR_WIDGET_TYPE = 'form';

    const ELEMENTOR_TITLE_SETTING = 'form_name';

    const FORM_ATTRIBUTE_PATTERN = '/^data-[a-z0-9]+(-[a-z0-9]+)*$/D';

    const MAX_FORM_ATTRIBUTE_LENGTH = 64;

    const HOOK_PATTERN = '/^[a-z0-9_]{3,64}$/D';

    const HOOK_ARGUMENT_PATTERN = '/^\d{1,2}(\.[A-Za-z0-9_-]{1,64})?$/D';

    /**
     * The hooks each integration may listen to or, in a test mode, change:
     * those of its own form plugin. Fluent Forms names its hooks `fluentform/`
     * since 5.0 and `fluentform_` before. Ninja Forms names its hooks
     * `ninja_forms_`, apart from the two submission storage actions it fires
     * as `nf_save_sub` and `nf_create_sub`: those are listed whole, not the
     * short `nf_` prefix. Divi is limited to its Contact Form module
     * (`et_pb_contact_form_submit`), never the other Divi modules. WS Form is
     * limited to its submit and actions hooks, not the whole `wsf_` prefix.
     */
    const HOOK_PREFIXES = [
        'divi' => ['et_pb_contact_form_'],
        'elementor-pro' => ['elementor_pro/forms/'],
        'fluentform' => ['fluentform/', 'fluentform_'],
        'formidable' => ['frm_is_field_hidden', 'frm_run_', 'frm_check_', 'frm_save_spam_entry', 'frm_after_create_entry', 'frm_trigger_'],
        'forminator' => ['forminator_', 'pre_option_forminator_'],
        'gravityforms' => ['gform_'],
        'ninja-forms' => ['ninja_forms_', 'nf_save_sub', 'nf_create_sub'],
        'wpforms' => ['wpforms_'],
        'ws-form' => ['wsf_submit_', 'wsf_actions_post', 'wsf_action_post_do'],
    ];

    const MAX_TARGETS = 4;

    const MAX_CONDITIONS = 4;

    const MAX_ID_PARTS = 4;

    const MAX_POST_TYPES = 3;

    const MAX_WHERE = 4;

    const MAX_IN_VALUES = 5;

    const MAX_VALUE_LENGTH = 200;

    const MAX_SEPARATOR_LENGTH = 3;

    const MAX_BEFORE_LENGTH = 10;

    const MAX_DEFAULT_LENGTH = 120;

    const MAX_CONTAINS = 10;

    const MAX_ASYNC_ACTIONS = 4;

    const MAX_WIDGET_ACTIONS = 4;

    const MAX_REASON_DEPTH = 2;

    const MAX_TEST_MODE_REASON_DEPTH = 4;

    const MAX_ENTRY_TABLES = 2;

    const MAX_FINGERPRINT_COLUMNS = 4;

    const MAX_SELECTOR_LENGTH = 64;

    const SELECTOR_PATTERN = '/^#?[A-Za-z0-9_-]+$/D';

    const CLASS_TOKEN_PATTERN = '/^[A-Za-z0-9_-]{1,64}$/D';

    const ANCHOR_PATTERN = '/^[A-Za-z0-9_-]*\\{id(\\.[01])?\\}[A-Za-z0-9_-]*$/D';

    const PLACEHOLDER_PATTERN = '/^\\{id(\\.[01])?\\}$/D';

    const TOKEN_DECODE_VALUES = ['json', 'query'];

    const NOTIFICATIONS_SOURCES = ['postContent', 'meta', 'rows'];

    const CAST_VALUES = ['int', 'clean', 'raw'];

    const FROM_VALUES = ['requestPath', 'keySuffix'];

    const MATCH_VALUES = ['exact', 'prefix'];

    const CORE_TABLES = [
        'users', 'usermeta', 'options', 'posts', 'postmeta', 'comments', 'commentmeta',
        'terms', 'term_taxonomy', 'term_relationships', 'termmeta', 'links',
        'blogs', 'blogmeta', 'site', 'sitemeta', 'signups', 'registration_log', 'blog_versions',
    ];

    protected $schema = 1;

    /**
     * @param mixed $raw
     *
     * @return string|null The rejection reason, null when the definition is valid
     */
    public function validate($raw)
    {
        $definition = is_string($raw) ? json_decode($raw) : null;

        if (!$definition instanceof \stdClass) {
            return self::REASON_INVALID_JSON;
        }

        if (!property_exists($definition, 'schema') || !in_array($definition->schema, self::SCHEMAS, true)) {
            return self::REASON_UNSUPPORTED_SCHEMA;
        }

        $this->schema = $definition->schema;
        $path = $this->findInvalidPath($definition);

        if ($path !== null) {
            $depth = $path[0] === self::TEST_MODE_KEY ? self::MAX_TEST_MODE_REASON_DEPTH : self::MAX_REASON_DEPTH;

            return self::REASON_INVALID_PREFIX . implode('.', array_slice($path, 0, $depth));
        }

        if ($this->readsCoreTable($definition)) {
            return self::REASON_TABLE_FORBIDDEN;
        }

        return null;
    }

    protected function findInvalidPath($definition)
    {
        if (!$this->has($definition, 'id') || !is_string($definition->id) || !$this->idMatches($definition)) {
            return ['id'];
        }

        if (!$this->has($definition, 'integration') || !$this->matches($definition->integration, self::INTEGRATION_PATTERN)) {
            return ['integration'];
        }

        if (!$this->has($definition, 'label') || !$this->matches($definition->label, self::LABEL_PATTERN)) {
            return ['label'];
        }

        $path = $this->has($definition, 'targets') ? $this->checkTargets($definition->targets) : [];

        if ($path !== null) {
            return array_merge(['targets'], $path);
        }

        if (!$this->has($definition, 'minVersion') || !$this->matches($definition->minVersion, self::VERSION_PATTERN)) {
            return ['minVersion'];
        }

        if (!$this->has($definition, 'maxVersion') || ($definition->maxVersion !== null && !$this->matches($definition->maxVersion, self::VERSION_PATTERN))) {
            return ['maxVersion'];
        }

        if (!$this->has($definition, 'priority') || !is_int($definition->priority)) {
            return ['priority'];
        }

        $sections = [
            'submission' => 'checkSubmission',
            'inventory' => 'checkInventory',
            'embeds' => 'checkEmbeds',
        ];

        foreach ($sections as $key => $check) {
            if (!$this->has($definition, $key)) {
                return [$key];
            }

            $path = $definition->{$key} === null ? null : $this->{$check}($definition->{$key}, $definition->integration);

            if ($path !== null) {
                return array_merge([$key], $path);
            }
        }

        $allowed = ['schema', 'id', 'integration', 'label', 'targets', 'minVersion', 'maxVersion', 'priority', 'submission', 'inventory', 'embeds'];

        if ($this->schema >= self::TEST_MODE_SCHEMA && $this->has($definition, self::TEST_MODE_KEY)) {
            $path = $this->checkTestMode($definition->{self::TEST_MODE_KEY}, $definition->inventory, $definition->integration);

            if ($path !== null) {
                return array_merge([self::TEST_MODE_KEY], $path);
            }

            $allowed[] = self::TEST_MODE_KEY;
        }

        return $this->hasOnly($definition, $allowed) ? null : [self::ROOT_PATH];
    }

    protected function idMatches($definition)
    {
        if (!$this->has($definition, 'integration') || !$this->has($definition, 'minVersion') || !is_string($definition->integration) || !is_string($definition->minVersion)) {
            return true;
        }

        return $definition->id === $definition->integration . '@' . $definition->minVersion;
    }

    protected function checkTargets($targets)
    {
        if (!$this->isList($targets, 1, self::MAX_TARGETS)) {
            return [];
        }

        foreach ($targets as $index => $target) {
            $valid = $target instanceof \stdClass
                && count(get_object_vars($target)) === 1
                && (
                    ($this->has($target, 'plugin') && $this->matches($target->plugin, self::TARGET_PATTERN))
                    || ($this->has($target, 'theme') && $this->matches($target->theme, self::TARGET_PATTERN))
                );

            if (!$valid) {
                return [$index];
            }
        }

        return null;
    }

    protected function checkSubmission($submission, $integration)
    {
        if (!$submission instanceof \stdClass) {
            return [];
        }

        if (!$this->has($submission, 'when') || !$this->isListOf($submission->when, 1, self::MAX_CONDITIONS, 'isCondition')) {
            return ['when'];
        }

        if (!$this->has($submission, 'id') || !$this->isListOf($submission->id, 1, self::MAX_ID_PARTS, 'isIdPart')) {
            return ['id'];
        }

        if ($this->has($submission, 'separator') && !$this->isString($submission->separator, 1, self::MAX_SEPARATOR_LENGTH)) {
            return ['separator'];
        }

        if ($this->has($submission, 'mailHooks') && !$this->isMailHooks($submission->mailHooks, $integration)) {
            return ['mailHooks'];
        }

        if ($this->has($submission, 'asyncActions') && !$this->isHookList($submission->asyncActions, $integration)) {
            return ['asyncActions'];
        }

        return $this->hasOnly($submission, ['when', 'id', 'separator', 'mailHooks', 'asyncActions']) ? null : [];
    }

    /**
     * The hooks a form plugin fires around each of its emails, read when it
     * sends them from a request that carries no form field.
     */
    protected function isMailHooks($hooks, $integration)
    {
        return $hooks instanceof \stdClass
            && $this->hasOnly($hooks, ['start', 'sent', 'failed', 'entry', 'emailFields'])
            && $this->has($hooks, 'start')
            && $this->isAllowedHook($integration, $hooks->start)
            && $this->has($hooks, 'sent')
            && $this->isHook($hooks->sent, ['success', 'to', 'entry'], $integration)
            && $this->has($hooks, 'failed')
            && $this->isHook($hooks->failed, ['error', 'to', 'entry'], $integration)
            && $this->has($hooks, 'entry')
            && $this->isEntry($hooks->entry)
            && (!$this->has($hooks, 'emailFields') || $this->isEmailFields($hooks->emailFields));
    }

    /**
     * @param mixed $integration
     * @param mixed $hook
     *
     * @return bool Whether the hook belongs to the form plugin of the integration
     */
    public function isAllowedHook($integration, $hook)
    {
        return $this->matches($hook, self::HOOK_PATTERN) && $this->belongsToFormPlugin($integration, $hook);
    }

    /**
     * @param mixed $integration
     * @param mixed $hook
     *
     * @return bool Whether a test mode may change the hook: one of the form plugin of the integration, never one the test operations refuse
     */
    public function isAllowedTestHook($integration, $hook)
    {
        return $this->operations()->isAllowedHook($hook) && $this->belongsToFormPlugin($integration, $hook);
    }

    /**
     * @param mixed $integration
     * @param mixed $hook
     */
    protected function belongsToFormPlugin($integration, $hook)
    {
        if (!is_string($integration) || !array_key_exists($integration, self::HOOK_PREFIXES) || !is_string($hook)) {
            return false;
        }

        foreach (self::HOOK_PREFIXES[$integration] as $prefix) {
            if (strpos($hook, $prefix) === 0) {
                return true;
            }
        }

        return false;
    }

    protected function isHookList($hooks, $integration)
    {
        if (!$this->isList($hooks, 1, self::MAX_ASYNC_ACTIONS)) {
            return false;
        }

        foreach ($hooks as $hook) {
            if (!$this->isAllowedHook($integration, $hook)) {
                return false;
            }
        }

        return true;
    }

    protected function isHook($hook, array $arguments, $integration)
    {
        if (!$hook instanceof \stdClass || !$this->hasOnly($hook, array_merge(['hook'], $arguments))) {
            return false;
        }

        if (!$this->has($hook, 'hook') || !$this->isAllowedHook($integration, $hook->hook)) {
            return false;
        }

        foreach ($arguments as $argument) {
            if (!$this->has($hook, $argument) || !$this->matches($hook->{$argument}, self::HOOK_ARGUMENT_PATTERN)) {
                return false;
            }
        }

        return true;
    }

    protected function isEntry($entry)
    {
        return $entry instanceof \stdClass
            && $this->hasOnly($entry, ['formId', 'submission'])
            && $this->has($entry, 'formId')
            && $this->matches($entry->formId, self::FIELD_PATH_PATTERN)
            && $this->has($entry, 'submission')
            && $this->matches($entry->submission, self::FIELD_PATH_PATTERN);
    }

    protected function isEmailFields($fields)
    {
        if (!$fields instanceof \stdClass || !$this->hasOnly($fields, ['table', 'form', 'column', 'list', 'typeKey', 'type', 'idKey'])) {
            return false;
        }

        foreach (['table', 'form', 'column'] as $key) {
            if (!$this->has($fields, $key) || !$this->matches($fields->{$key}, self::IDENTIFIER_PATTERN)) {
                return false;
            }
        }

        foreach (['typeKey', 'type', 'idKey'] as $key) {
            if (!$this->has($fields, $key) || !$this->matches($fields->{$key}, self::META_KEY_PATTERN)) {
                return false;
            }
        }

        return $this->has($fields, 'list') && $this->matches($fields->list, self::FIELD_PATH_PATTERN);
    }

    protected function isCondition($condition)
    {
        if (!$condition instanceof \stdClass) {
            return false;
        }

        $keys = array_keys(get_object_vars($condition));

        if ($keys === ['keyStartsWith']) {
            return $this->matches($condition->keyStartsWith, self::KEY_PREFIX_PATTERN);
        }

        if (count($keys) !== 2 || !$this->has($condition, 'field') || !$this->matches($condition->field, self::FIELD_PATH_PATTERN)) {
            return false;
        }

        if ($this->has($condition, 'exists')) {
            return $condition->exists === true;
        }

        if ($this->has($condition, 'equals')) {
            return $this->isString($condition->equals, 0, self::MAX_VALUE_LENGTH);
        }

        return $this->has($condition, 'startsWith') && $this->isString($condition->startsWith, 1, self::MAX_VALUE_LENGTH);
    }

    protected function isIdPart($part)
    {
        if (!$part instanceof \stdClass || !$this->hasOnly($part, ['field', 'from', 'decode', 'path', 'before', 'cast', 'default'])) {
            return false;
        }

        if ($this->has($part, 'field') === $this->has($part, 'from')) {
            return false;
        }

        if ($this->has($part, 'field') && !$this->matches($part->field, self::FIELD_PATH_PATTERN)) {
            return false;
        }

        if ($this->has($part, 'from') && !in_array($part->from, self::FROM_VALUES, true)) {
            return false;
        }

        if ($this->has($part, 'decode') && $part->decode !== 'json') {
            return false;
        }

        if ($this->has($part, 'path') && (!$this->has($part, 'decode') || !$this->matches($part->path, self::FIELD_PATH_PATTERN))) {
            return false;
        }

        if ($this->has($part, 'before') && !$this->isString($part->before, 1, self::MAX_BEFORE_LENGTH)) {
            return false;
        }

        if ($this->has($part, 'default') && !$this->isString($part->default, 0, self::MAX_DEFAULT_LENGTH)) {
            return false;
        }

        if (!$this->has($part, 'cast') || !in_array($part->cast, self::CAST_VALUES, true)) {
            return false;
        }

        return $part->cast !== 'raw' || $this->has($part, 'from');
    }

    protected function checkInventory($inventory)
    {
        if (!$inventory instanceof \stdClass) {
            return [];
        }

        $source = $this->has($inventory, 'source') ? $inventory->source : null;

        if ($source === 'table') {
            return $this->checkTableInventory($inventory);
        }

        if ($source === 'postType') {
            return $this->checkPostTypeInventory($inventory);
        }

        if ($source === 'elementor' && $this->schema >= self::TEST_MODE_SCHEMA) {
            return $this->checkElementorInventory($inventory);
        }

        return ['source'];
    }

    /**
     * Schema 2: the widgets of one type found in the `_elementor_data` of the posts.
     */
    protected function checkElementorInventory($inventory)
    {
        // A closed list, not a pattern: the source reads `postmeta`, a core table, so any other
        // setting could expose an integration credential in the forms list.
        $allowed = ['widgetType' => self::ELEMENTOR_WIDGET_TYPE, 'title' => self::ELEMENTOR_TITLE_SETTING];

        foreach ($allowed as $key => $value) {
            if (!$this->has($inventory, $key) || $inventory->{$key} !== $value) {
                return [$key];
            }
        }

        if ($this->has($inventory, 'notifications') && !$this->isWidgetActions($inventory->notifications)) {
            return ['notifications'];
        }

        return $this->hasOnly($inventory, ['source', 'widgetType', 'title', 'notifications']) ? null : [];
    }

    /**
     * The actions of a widget that each send one notification, read from one of
     * its settings. `whenAbsent` is the list that applies when the setting is not
     * saved: Elementor does not save a setting equal to its default.
     */
    protected function isWidgetActions($notifications)
    {
        if (!$notifications instanceof \stdClass
            || !$this->hasOnly($notifications, ['source', 'setting', 'actions', 'whenAbsent'])
            || !$this->has($notifications, 'source')
            || $notifications->source !== 'widgetActions'
            || !$this->has($notifications, 'setting')
            || !$this->matches($notifications->setting, self::EMBED_ATTRIBUTE_PATTERN)
            || !$this->has($notifications, 'actions')
            || !$this->isListOfMatches($notifications->actions, self::META_KEY_PATTERN, self::MAX_WIDGET_ACTIONS)
        ) {
            return false;
        }

        return !$this->has($notifications, 'whenAbsent')
            || $this->isListOfMatches($notifications->whenAbsent, self::META_KEY_PATTERN, self::MAX_WIDGET_ACTIONS);
    }

    protected function checkTableInventory($inventory)
    {
        foreach (['table', 'id', 'title'] as $key) {
            if (!$this->has($inventory, $key) || !$this->matches($inventory->{$key}, self::IDENTIFIER_PATTERN)) {
                return [$key];
            }
        }

        if (!$this->has($inventory, 'where') || !$this->isListOf($inventory->where, 0, self::MAX_WHERE, 'isWhereCondition')) {
            return ['where'];
        }

        if ($this->has($inventory, 'alias') && !$this->isAlias($inventory->alias, 'column', self::IDENTIFIER_PATTERN)) {
            return ['alias'];
        }

        return $this->checkInventoryReads($inventory, ['source', 'table', 'id', 'title', 'where', 'alias']);
    }

    protected function checkPostTypeInventory($inventory)
    {
        if (!$this->has($inventory, 'postTypes') || !$this->isList($inventory->postTypes, 1, self::MAX_POST_TYPES)) {
            return ['postTypes'];
        }

        foreach ($inventory->postTypes as $postType) {
            if (!$this->matches($postType, self::POST_TYPE_PATTERN)) {
                return ['postTypes'];
            }
        }

        if ($this->has($inventory, 'alias') && !$this->isAlias($inventory->alias, 'meta', self::META_KEY_PATTERN)) {
            return ['alias'];
        }

        return $this->checkInventoryReads($inventory, ['source', 'postTypes', 'alias']);
    }

    /**
     * The entries and the notifications of each form, in the plugin's own tables.
     */
    protected function checkInventoryReads($inventory, array $keys)
    {
        if ($this->has($inventory, 'entries') && !$this->isEntriesRead($inventory->entries)) {
            return ['entries'];
        }

        if ($this->has($inventory, 'notifications') && !$this->isNotificationsRead($inventory->notifications, $inventory)) {
            return ['notifications'];
        }

        return $this->hasOnly($inventory, array_merge($keys, ['entries', 'notifications'])) ? null : [];
    }

    protected function isEntriesRead($entries)
    {
        if (!$entries instanceof \stdClass || !$this->hasOnly($entries, ['table', 'form', 'date', 'where'])) {
            return false;
        }

        foreach (['table', 'form', 'date'] as $key) {
            if (!$this->has($entries, $key) || !$this->matches($entries->{$key}, self::IDENTIFIER_PATTERN)) {
                return false;
            }
        }

        return $this->has($entries, 'where') && $this->isListOf($entries->where, 0, self::MAX_WHERE, 'isWhereCondition');
    }

    protected function isNotificationsRead($notifications, $inventory)
    {
        if ($notifications instanceof \stdClass && $this->has($notifications, 'source')) {
            return $this->schema >= self::TEST_MODE_SCHEMA && $this->isNotificationsSource($notifications, $inventory);
        }

        if (!$notifications instanceof \stdClass || !$this->hasOnly($notifications, ['table', 'form', 'column', 'activeKey'])) {
            return false;
        }

        foreach (['table', 'form', 'column'] as $key) {
            if (!$this->has($notifications, $key) || !$this->matches($notifications->{$key}, self::IDENTIFIER_PATTERN)) {
                return false;
            }
        }

        return $this->has($notifications, 'activeKey') && $this->matches($notifications->activeKey, self::META_KEY_PATTERN);
    }

    /**
     * Schema 2: the notifications kept in the form post, in one of its metas,
     * or one row each in a table of the plugin.
     */
    protected function isNotificationsSource($notifications, $inventory)
    {
        $source = $notifications->source;
        $postType = $inventory->source === 'postType';

        if ($source === 'postContent') {
            return $postType
                && $this->hasOnly($notifications, ['source', 'path', 'activeKey'])
                && $this->has($notifications, 'path')
                && $this->matches($notifications->path, self::FIELD_PATH_PATTERN)
                && $this->has($notifications, 'activeKey')
                && $this->matches($notifications->activeKey, self::META_KEY_PATTERN);
        }

        if ($source === 'meta') {
            return $postType
                && $this->hasOnly($notifications, ['source', 'key', 'path', 'activeKey'])
                && $this->has($notifications, 'key')
                && $this->matches($notifications->key, self::META_KEY_PATTERN)
                && (!$this->has($notifications, 'path') || $this->matches($notifications->path, self::FIELD_PATH_PATTERN))
                && $this->has($notifications, 'activeKey')
                && $this->matches($notifications->activeKey, self::META_KEY_PATTERN);
        }

        if ($source !== 'rows' || !$this->hasOnly($notifications, ['source', 'table', 'parent', 'type', 'activeKey'])) {
            return false;
        }

        foreach (['table', 'parent', 'activeKey'] as $key) {
            if (!$this->has($notifications, $key) || !$this->matches($notifications->{$key}, self::IDENTIFIER_PATTERN)) {
                return false;
            }
        }

        if ($this->isCoreTable($notifications->table)) {
            return false;
        }

        return !$this->has($notifications, 'type') || $this->isTypeFilter($notifications->type);
    }

    protected function isTypeFilter($type)
    {
        return $type instanceof \stdClass
            && $this->hasOnly($type, ['column', 'equals'])
            && $this->has($type, 'column')
            && $this->matches($type->column, self::IDENTIFIER_PATTERN)
            && $this->has($type, 'equals')
            && $this->isString($type->equals, 1, self::MAX_VALUE_LENGTH);
    }

    /**
     * The test mode of schema 2. Each path goes down to the entry and the key
     * at fault: `testMode.removeCallbacks.0.callback`.
     */
    protected function checkTestMode($testMode, $inventory, $integration)
    {
        if (!$testMode instanceof \stdClass) {
            return [];
        }

        $operations = [
            'removeCallbacks' => 'checkRemovedCallback',
            'forceFilters' => 'checkForcedFilter',
        ];

        foreach ($operations as $key => $check) {
            $path = $this->has($testMode, $key) ? $this->checkEach($testMode->{$key}, FormTestOperations::MAX_OPERATIONS, $check, $integration) : null;

            if ($path !== null) {
                return array_merge([$key], $path);
            }
        }

        if ($this->has($testMode, 'token') && !$this->isTokenLocator($testMode->token)) {
            return ['token'];
        }

        if ($this->has($testMode, 'form') && !$this->isFormLocator($testMode->form)) {
            return ['form'];
        }

        foreach (['success', 'invalid'] as $key) {
            if ($this->has($testMode, $key) && !($this->isString($testMode->{$key}, 1, self::MAX_SELECTOR_LENGTH) && $this->matches($testMode->{$key}, self::SELECTOR_PATTERN))) {
                return [$key];
            }
        }

        $path = $this->has($testMode, 'integrationHooks') ? $this->checkEach($testMode->integrationHooks, FormTestOperations::MAX_OPERATIONS, 'checkIntegrationHook', $integration) : null;

        if ($path !== null) {
            return array_merge(['integrationHooks'], $path);
        }

        $path = $this->has($testMode, 'entryTables') ? $this->checkEach($testMode->entryTables, self::MAX_ENTRY_TABLES, 'checkEntryTable') : null;

        if ($path !== null) {
            return array_merge(['entryTables'], $path);
        }

        if ($this->has($testMode, 'fingerprint') && !$this->isFingerprintRead($testMode->fingerprint, $inventory)) {
            return ['fingerprint'];
        }

        $allowed = ['removeCallbacks', 'forceFilters', 'token', 'form', 'success', 'invalid', 'integrationHooks', 'entryTables', 'fingerprint'];

        return $this->hasOnly($testMode, $allowed) ? null : [];
    }

    /**
     * @return array|null The path to the first entry at fault, [] for the list itself
     */
    protected function checkEach($items, $max, $check, $integration = null)
    {
        if (!$this->isList($items, 0, $max)) {
            return [];
        }

        foreach ($items as $index => $item) {
            $path = $this->{$check}($item, $integration);

            if ($path !== null) {
                return array_merge([$index], $path);
            }
        }

        return null;
    }

    protected function checkRemovedCallback($entry, $integration)
    {
        if (!$entry instanceof \stdClass || !$this->hasOnly($entry, ['hook', 'callback', 'role'])) {
            return [];
        }

        if (!$this->has($entry, 'hook') || !$this->isAllowedTestHook($integration, $entry->hook)) {
            return ['hook'];
        }

        if (!$this->has($entry, 'callback') || !$this->operations()->isCallbackName($entry->callback)) {
            return ['callback'];
        }

        return $this->checkRole($entry);
    }

    protected function checkForcedFilter($entry, $integration)
    {
        if (!$entry instanceof \stdClass || !$this->hasOnly($entry, ['hook', 'value', 'role'])) {
            return [];
        }

        if (!$this->has($entry, 'hook') || !$this->isAllowedTestHook($integration, $entry->hook)) {
            return ['hook'];
        }

        if (!$this->has($entry, 'value') || !$this->operations()->isForcedValue($entry->value)) {
            return ['value'];
        }

        return $this->checkRole($entry);
    }

    protected function checkRole($entry)
    {
        return !$this->has($entry, 'role') || in_array($entry->role, FormTestOperations::ROLES, true) ? null : ['role'];
    }

    protected function checkIntegrationHook($hook, $integration)
    {
        return $this->isAllowedTestHook($integration, $hook) ? null : [];
    }

    protected function checkEntryTable($table)
    {
        return $this->operations()->isEntryTable($table) ? null : [];
    }

    /**
     * Where the token travels when it is not posted at top level: a field,
     * decoded as JSON or as a query string, and a path inside it.
     */
    protected function isTokenLocator($token)
    {
        if (!$token instanceof \stdClass || !$this->hasOnly($token, ['field', 'decode', 'path'])) {
            return false;
        }

        if (!$this->has($token, 'field') || !$this->matches($token->field, self::FIELD_PATH_PATTERN)) {
            return false;
        }

        if ($this->has($token, 'decode') && !in_array($token->decode, self::TOKEN_DECODE_VALUES, true)) {
            return false;
        }

        return !$this->has($token, 'path') || ($this->has($token, 'decode') && $this->matches($token->path, self::FIELD_PATH_PATTERN));
    }

    protected function isFormLocator($form)
    {
        if (!$form instanceof \stdClass || !$this->hasOnly($form, ['anchor', 'field', 'attribute', 'required'])) {
            return false;
        }

        if ($this->has($form, 'required') && !$this->matches($form->required, self::CLASS_TOKEN_PATTERN)) {
            return false;
        }

        if ((int) $this->has($form, 'anchor') + (int) $this->has($form, 'field') + (int) $this->has($form, 'attribute') !== 1) {
            return false;
        }

        if ($this->has($form, 'anchor')) {
            return $this->isString($form->anchor, 1, self::MAX_SELECTOR_LENGTH) && $this->matches($form->anchor, self::ANCHOR_PATTERN);
        }

        if ($this->has($form, 'attribute')) {
            return $this->schema >= self::FORM_ATTRIBUTE_SCHEMA
                && $form->attribute instanceof \stdClass
                && $this->hasOnly($form->attribute, ['name', 'value', 'class'])
                && $this->has($form->attribute, 'name')
                && $this->isString($form->attribute->name, 1, self::MAX_FORM_ATTRIBUTE_LENGTH)
                && $this->matches($form->attribute->name, self::FORM_ATTRIBUTE_PATTERN)
                && $this->has($form->attribute, 'value')
                && $this->matches($form->attribute->value, self::PLACEHOLDER_PATTERN)
                && (!$this->has($form->attribute, 'class') || $this->matches($form->attribute->class, self::CLASS_TOKEN_PATTERN));
        }

        return $form->field instanceof \stdClass
            && $this->hasOnly($form->field, ['name', 'value'])
            && $this->has($form->field, 'name')
            && $this->matches($form->field->name, self::CLASS_TOKEN_PATTERN)
            && $this->has($form->field, 'value')
            && $this->matches($form->field->value, self::PLACEHOLDER_PATTERN);
    }

    /**
     * The columns of the form row, of one row of a linked table keyed by the
     * form id, or both.
     */
    protected function isFingerprintRead($fingerprint, $inventory)
    {
        if (!$inventory instanceof \stdClass
            || $inventory->source !== 'table'
            || !$fingerprint instanceof \stdClass
            || !$this->hasOnly($fingerprint, ['columns', 'linked'])
            || (!$this->has($fingerprint, 'columns') && !$this->has($fingerprint, 'linked'))
        ) {
            return false;
        }

        if ($this->has($fingerprint, 'columns') && !$this->isFingerprintColumns($fingerprint->columns)) {
            return false;
        }

        return !$this->has($fingerprint, 'linked') || $this->isLinkedFingerprintRead($fingerprint->linked);
    }

    protected function isLinkedFingerprintRead($linked)
    {
        return $linked instanceof \stdClass
            && $this->hasOnly($linked, ['table', 'form', 'columns'])
            && $this->has($linked, 'table')
            && $this->operations()->isEntryTable($linked->table)
            && $this->has($linked, 'form')
            && $this->matches($linked->form, self::IDENTIFIER_PATTERN)
            && $this->has($linked, 'columns')
            && $this->isFingerprintColumns($linked->columns);
    }

    protected function isFingerprintColumns($columns)
    {
        return $this->isList($columns, 1, self::MAX_FINGERPRINT_COLUMNS)
            && $this->isListOfMatches($columns, self::IDENTIFIER_PATTERN);
    }

    protected function operations()
    {
        return new FormTestOperations();
    }

    protected function isWhereCondition($condition)
    {
        if (!$condition instanceof \stdClass || count(get_object_vars($condition)) !== 2) {
            return false;
        }

        if (!$this->has($condition, 'column') || !$this->matches($condition->column, self::IDENTIFIER_PATTERN)) {
            return false;
        }

        if ($this->has($condition, 'equals')) {
            return $this->isWhereValue($condition->equals);
        }

        if (!$this->has($condition, 'in') || !$this->isList($condition->in, 1, self::MAX_IN_VALUES)) {
            return false;
        }

        foreach ($condition->in as $value) {
            if ($value !== null && !$this->isWhereValue($value)) {
                return false;
            }
        }

        return true;
    }

    protected function isWhereValue($value)
    {
        return is_int($value) || $this->isString($value, 0, self::MAX_VALUE_LENGTH);
    }

    protected function isAlias($alias, $key, $pattern)
    {
        return $alias instanceof \stdClass
            && $this->hasOnly($alias, [$key, 'match'])
            && $this->has($alias, $key)
            && $this->matches($alias->{$key}, $pattern)
            && $this->has($alias, 'match')
            && in_array($alias->match, self::MATCH_VALUES, true);
    }

    protected function checkEmbeds($embeds)
    {
        if (!$embeds instanceof \stdClass) {
            return [];
        }

        $kinds = [
            'shortcodes' => 'isShortcode',
            'blocks' => 'isBlock',
            'elementorWidgets' => 'isElementorWidget',
        ];

        foreach ($kinds as $key => $check) {
            if (!$this->has($embeds, $key) || !$this->isListOf($embeds->{$key}, 0, PHP_INT_MAX, $check)) {
                return [$key];
            }
        }

        $keys = array_keys($kinds);

        if ($this->schema >= self::OXYGEN_ELEMENTS_SCHEMA && $this->has($embeds, 'oxygenElements')) {
            if (!$this->isListOf($embeds->oxygenElements, 0, PHP_INT_MAX, 'isOxygenElement')) {
                return ['oxygenElements'];
            }

            $keys[] = 'oxygenElements';
        }

        return $this->hasOnly($embeds, $keys) ? null : [];
    }

    /**
     * Schema 3 adds `in` to every embed: where the plugin searches it.
     */
    protected function embedKeys(array $keys)
    {
        return $this->schema >= self::EMBED_SOURCES_SCHEMA ? array_merge($keys, ['in']) : $keys;
    }

    /**
     * `in` is required in schema 3 (1 to 2 distinct known sources); in schema 1 and 2
     * it is refused by embedKeys().
     */
    protected function hasValidSources($embed)
    {
        if ($this->schema < self::EMBED_SOURCES_SCHEMA) {
            return true;
        }

        if (!$this->has($embed, 'in') || !$this->isList($embed->in, 1, count(self::EMBED_SOURCES))) {
            return false;
        }

        foreach ($embed->in as $source) {
            if (!in_array($source, self::EMBED_SOURCES, true)) {
                return false;
            }
        }

        return count(array_unique($embed->in)) === count($embed->in);
    }

    protected function isShortcode($shortcode)
    {
        if (!$shortcode instanceof \stdClass || !$this->hasOnly($shortcode, $this->embedKeys(['names', 'attribute'])) || !$this->hasValidSources($shortcode)) {
            return false;
        }

        if (!$this->has($shortcode, 'names') || !$this->isList($shortcode->names, 1, PHP_INT_MAX)) {
            return false;
        }

        foreach ($shortcode->names as $name) {
            if (!$this->matches($name, self::EMBED_NAME_PATTERN)) {
                return false;
            }
        }

        return $this->has($shortcode, 'attribute') && $this->matches($shortcode->attribute, self::EMBED_ATTRIBUTE_PATTERN);
    }

    protected function isBlock($block)
    {
        return $block instanceof \stdClass
            && $this->hasOnly($block, $this->embedKeys(['name', 'attribute']))
            && $this->hasValidSources($block)
            && $this->has($block, 'name')
            && $this->matches($block->name, self::EMBED_NAME_PATTERN)
            && $this->has($block, 'attribute')
            && $this->matches($block->attribute, self::EMBED_ATTRIBUTE_PATTERN);
    }

    /**
     * Either an exact widget type and setting, or a widget type and settings
     * containing one of the fragments, for widgets made by third parties.
     */
    protected function isElementorWidget($widget)
    {
        if (!$widget instanceof \stdClass) {
            return false;
        }

        if ($this->has($widget, 'widgetTypeContains')) {
            return $this->hasOnly($widget, $this->embedKeys(['widgetTypeContains', 'settingContains']))
                && $this->hasValidSources($widget)
                && $this->isListOfMatches($widget->widgetTypeContains, self::EMBED_NAME_PATTERN)
                && $this->has($widget, 'settingContains')
                && $this->isListOfMatches($widget->settingContains, self::EMBED_ATTRIBUTE_PATTERN);
        }

        return $this->hasOnly($widget, $this->embedKeys(['widgetType', 'setting']))
            && $this->hasValidSources($widget)
            && $this->has($widget, 'widgetType')
            && $this->matches($widget->widgetType, self::EMBED_NAME_PATTERN)
            && $this->has($widget, 'setting')
            && $this->matches($widget->setting, self::EMBED_ATTRIBUTE_PATTERN);
    }

    protected function isOxygenElement($element)
    {
        return $element instanceof \stdClass
            && $this->hasOnly($element, ['element', 'option'])
            && $this->has($element, 'element')
            && $this->matches($element->element, self::EMBED_NAME_PATTERN)
            && $this->has($element, 'option')
            && $this->matches($element->option, self::EMBED_ATTRIBUTE_PATTERN);
    }

    protected function isListOfMatches($values, $pattern, $max = self::MAX_CONTAINS)
    {
        if (!$this->isList($values, 1, $max)) {
            return false;
        }

        foreach ($values as $value) {
            if (!$this->matches($value, $pattern)) {
                return false;
            }
        }

        return true;
    }

    /**
     * A core table alone or after any `_`: a `<blog id>_` prefix, or a prefix
     * nested in the site's own (`shop_users` is `wp_shop_users`). Every table
     * a definition reads is checked.
     */
    protected function readsCoreTable($definition)
    {
        foreach ($this->readTables($definition) as $table) {
            if ($this->isCoreTable($table)) {
                return true;
            }
        }

        return false;
    }

    protected function isCoreTable($table)
    {
        foreach (self::CORE_TABLES as $core) {
            if ($table === $core || substr($table, -strlen($core) - 1) === '_' . $core) {
                return true;
            }
        }

        return false;
    }

    protected function readTables($definition)
    {
        $inventory = $definition->inventory;
        $mailHooks = $definition->submission !== null && $this->has($definition->submission, 'mailHooks') ? $definition->submission->mailHooks : null;
        $tables = [];

        if ($inventory !== null && $inventory->source === 'table') {
            $tables[] = $inventory->table;
        }

        foreach (['entries', 'notifications'] as $key) {
            if ($inventory !== null && $this->has($inventory, $key) && $this->has($inventory->{$key}, 'table')) {
                $tables[] = $inventory->{$key}->table;
            }
        }

        if ($mailHooks !== null && $this->has($mailHooks, 'emailFields')) {
            $tables[] = $mailHooks->emailFields->table;
        }

        return $tables;
    }

    protected function isListOf($value, $min, $max, $check)
    {
        if (!$this->isList($value, $min, $max)) {
            return false;
        }

        foreach ($value as $item) {
            if (!$this->{$check}($item)) {
                return false;
            }
        }

        return true;
    }

    protected function isList($value, $min, $max)
    {
        return is_array($value) && count($value) >= $min && count($value) <= $max;
    }

    protected function isString($value, $min, $max)
    {
        return is_string($value) && strlen($value) >= $min && strlen($value) <= $max;
    }

    protected function matches($value, $pattern)
    {
        return is_string($value) && preg_match($pattern, $value) === 1;
    }

    protected function has($object, $key)
    {
        return property_exists($object, $key);
    }

    protected function hasOnly($object, array $keys)
    {
        return array_diff(array_keys(get_object_vars($object)), $keys) === [];
    }
}
