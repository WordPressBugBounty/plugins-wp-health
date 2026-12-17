<?php
namespace WPUmbrella\Services\Forms;

use WPUmbrella\Services\Forms\Adapters\ContactForm7;
use WPUmbrella\Services\Forms\Definitions\FormDefinitionValidator;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Lists the forms of the site from the `inventory` of the form definitions,
 * with their entries and notifications when the definition reads them, then
 * lets the Contact Form 7 adapter add what only its API knows. The entries
 * recorded by the form tests (FormTestEntries) are not counted.
 */
class FormsInventory
{
    const MAX_FORMS = 500;

    const MAX_TITLE_LENGTH = 200;

    const MAX_NOTIFICATION_ROWS = 100;

    const REASON_TABLE_MISSING = 'table_missing';

    /** The key of an Elementor form: the id of the document holding it and the element id of its widget. */
    const ELEMENTOR_KEY_PATTERN = '/^\d{1,10}:[A-Za-z0-9_-]{1,64}$/D';

    protected $unavailable = [];

    protected $inventoried = [];

    /** @var string[] The counters of unlisted forms the last getForms() keeps: their post exists but is not published */
    protected $keptCounters = [];

    /** @var ElementorForms|null The Elementor reads of this instance: one byte budget and one template cache per request */
    protected $elementor = null;

    public function getForms()
    {
        $this->unavailable = [];
        $this->inventoried = [];
        $this->keptCounters = [];
        $this->elementor = null;
        $listed = [];
        $forms = [];
        $aliases = [];
        $fingerprinted = [];
        $scanned = [];

        foreach (wp_umbrella_get_service('FormDefinitionStore')->getDefinitions() as $definition) {
            if (empty($definition['inventory'])) {
                continue;
            }

            $inventory = $definition['inventory'];
            $rows = $this->readRows($inventory);

            if ($rows === null) {
                $this->unavailable[] = ['id' => $definition['id'], 'reason' => self::REASON_TABLE_MISSING];
                continue;
            }

            $listed[] = $definition;
            $integration = $definition['integration'];

            if ($inventory['source'] !== 'elementor' || $this->isElementorScanComplete($integration, $rows)) {
                $this->inventoried[$integration] = true;
            }

            if (isset($inventory['alias'])) {
                $aliases[$integration] = ['match' => $inventory['alias']['match'], 'values' => []];
            }

            $details = $inventory['source'] === 'elementor' ? $this->readScanDetails($rows) : $this->readDetails($inventory, array_column($rows, 'id'));

            foreach ($rows as $row) {
                $forms[] = array_merge([
                    'integration' => $integration,
                    'id' => $row['id'],
                    'title' => $row['title'],
                ], isset($details[$row['id']]) ? $details[$row['id']] : []);

                if (isset($row['pages'])) {
                    $scanned[$integration . ':' . $row['id']] = $row['pages'];
                }

                if (!empty($definition['testMode'])) {
                    $fingerprinted[count($forms) - 1] = $definition;
                }

                if (isset($aliases[$integration]) && $row['alias'] !== '') {
                    $aliases[$integration]['values'][$row['alias']] = $row['id'];
                }
            }
        }

        if (empty($forms)) {
            return [];
        }

        $embeds = array_merge(wp_umbrella_get_service('FormEmbeds')->find($listed, $aliases), $scanned);
        $stats = wp_umbrella_get_service('FormMailStats');
        $rendered = wp_umbrella_get_service('FormRenderPage')->pages($aliases);
        $contactForm7 = wp_umbrella_get_service('ContactForm7');
        $fingerprints = null;

        foreach ($forms as $index => $form) {
            $adapter = $form['integration'] === ContactForm7::INTEGRATION ? $contactForm7 : null;
            $key = $form['integration'] . ':' . $form['id'];

            if ($adapter !== null) {
                $form = array_merge($form, $adapter->describe($form));
            }

            $mail = $stats->get($form['integration'], $form['id']);
            $form['pages'] = isset($embeds[$key]) ? $embeds[$key] : wp_umbrella_get_service('FormSubmissionPage')->pages($mail);
            $form['pages'] = $form['pages'] === [] && isset($rendered[$key]) ? $rendered[$key] : $form['pages'];
            $form['mail'] = $mail === null ? null : array_diff_key($mail, ['submissionPage' => true]);
            $form['fingerprint'] = null;
            $form['hookedIntegrations'] = [];

            if ($adapter === null && isset($fingerprinted[$index])) {
                if ($fingerprints === null) {
                    $fingerprints = wp_umbrella_get_service('FormFingerprint');
                    $fingerprints->setElementorBudget(ElementorForms::MAX_SCAN_BYTES - $this->getElementor()->getBytesRead());
                }

                $form['fingerprint'] = $this->getGenericFingerprint($fingerprints, $fingerprinted[$index], $form);

                if ($form['fingerprint'] !== null) {
                    $form['fingerprintVersion'] = FormFingerprint::VERSION_GENERIC;
                }
            }

            $forms[$index] = $adapter !== null ? $adapter->complete($form) : $form;
        }

        return $forms;
    }

    /**
     * A failure here must not hide the forms: the fingerprint is then absent.
     */
    protected function getGenericFingerprint($fingerprints, array $definition, array $form)
    {
        try {
            $pageIds = array_map(function ($page) {
                return (int) $page['postId'];
            }, $form['pages']);

            return $fingerprints->buildGeneric($definition, $form['id'], $pageIds);
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * @return array [['id' => string, 'reason' => 'table_missing']] for the last getForms()
     */
    public function getUnavailable()
    {
        return $this->unavailable;
    }

    /**
     * @return string[] The integrations whose forms the last getForms() listed whole, even when none were found
     */
    public function getInventoried()
    {
        return array_keys($this->inventoried);
    }

    /**
     * @return string[] The counter keys (`integration:formId`) of FormMailStats an inventoried integration does not list but keeps
     */
    public function getKeptCounters()
    {
        return $this->keptCounters;
    }

    /**
     * Whether the Elementor forms just listed are all the forms of the site, so the
     * counters of the others may be dropped (FormMailStats::prune). Not when a bound
     * or a failed read cut the scan short. The scan only reads published posts: the
     * counters of the forms of a post that still exists unpublished (a draft, a
     * private or a scheduled page) are kept, not taken for forms that are gone.
     */
    protected function isElementorScanComplete($integration, array $rows)
    {
        if (!$this->getElementor()->isComplete()) {
            return false;
        }

        $listed = array_flip(array_column($rows, 'id'));
        $unlisted = [];

        foreach (array_keys(wp_umbrella_get_service('FormMailStats')->all()) as $key) {
            $formId = strpos((string) $key, $integration . ':') === 0 ? substr((string) $key, strlen($integration) + 1) : null;

            if ($formId !== null && preg_match(self::ELEMENTOR_KEY_PATTERN, $formId) && !isset($listed[$formId])) {
                $unlisted[$key] = (int) $formId;
            }
        }

        $unpublished = $this->getElementor()->findUnpublished(array_values(array_unique($unlisted)));

        if ($unpublished === null) {
            return false;
        }

        foreach ($unlisted as $key => $postId) {
            if (isset($unpublished[$postId])) {
                $this->keptCounters[] = (string) $key;
            }
        }

        return true;
    }

    protected function getElementor()
    {
        if ($this->elementor === null) {
            $this->elementor = wp_umbrella_get_service('ElementorForms');
        }

        return $this->elementor;
    }

    /**
     * @param array      $inventory
     * @param int|string $formId
     *
     * @return array|null ['alias' => string] whatever the status of the form, null when it does not exist;
     *                    an Elementor form, only in a published post (['alias', 'pages'])
     */
    public function findForm(array $inventory, $formId)
    {
        global $wpdb;

        if ($inventory['source'] === 'elementor') {
            return $this->getElementor()->findForm($inventory, $formId);
        }

        if ($inventory['source'] === 'table') {
            $aliasColumn = isset($inventory['alias']) ? $this->valueOf($inventory['alias'], 'column') : false;

            if (!$this->isTable($this->valueOf($inventory, 'table')) || !$this->areColumns([$this->valueOf($inventory, 'id'), $aliasColumn === false ? 'id' : $aliasColumn])) {
                return null;
            }

            $table = $wpdb->prefix . $inventory['table'];

            if (!$this->tableExists($table)) {
                return null;
            }

            $alias = isset($inventory['alias']) ? ", `{$inventory['alias']['column']}` AS alias" : '';
            $row = $wpdb->get_row($wpdb->prepare(
                "SELECT `{$inventory['id']}` AS id{$alias} FROM `{$table}` WHERE `{$inventory['id']}` = {$this->placeholder($formId)} LIMIT 1",
                $formId
            ), ARRAY_A);
        } else {
            $postTypes = implode(', ', array_fill(0, count($inventory['postTypes']), '%s'));
            $hasAlias = isset($inventory['alias']);
            $args = array_merge($hasAlias ? [$inventory['alias']['meta']] : [], [(int) $formId], $inventory['postTypes']);
            $alias = $hasAlias ? ', pm.meta_value AS alias' : '';
            $aliasJoin = $hasAlias ? " LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = %s" : '';

            $row = $wpdb->get_row($wpdb->prepare(
                "SELECT p.ID AS id{$alias} FROM {$wpdb->posts} p{$aliasJoin} WHERE p.ID = %d AND p.post_type IN ({$postTypes}) LIMIT 1",
                $args
            ), ARRAY_A);
        }

        if (!is_array($row)) {
            return null;
        }

        return ['alias' => isset($row['alias']) ? (string) $row['alias'] : ''];
    }

    /**
     * One column of the rows of the given forms, decoded as the plugin stores
     * it: serialized by older versions, JSON by newer ones.
     *
     * @param array $read    ['table' => string, 'form' => string, 'column' => string]
     * @param array $formIds
     *
     * @return array|null [formId => array|null], null when the table is missing
     */
    public function readFormColumn(array $read, array $formIds)
    {
        global $wpdb;

        if (!$this->isTable($this->valueOf($read, 'table')) || !$this->areColumns([$this->valueOf($read, 'form'), $this->valueOf($read, 'column')])) {
            return null;
        }

        $table = $wpdb->prefix . $read['table'];

        if (!$this->tableExists($table)) {
            return null;
        }

        if (empty($formIds)) {
            return [];
        }

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT `{$read['form']}` AS form, `{$read['column']}` AS value FROM `{$table}` WHERE `{$read['form']}` IN ({$this->placeholders($formIds)})",
            $formIds
        ), ARRAY_A);
        $values = [];

        foreach ((array) $rows as $row) {
            $formId = $this->toFormId(isset($row['form']) ? $row['form'] : null);

            if ($formId !== null) {
                $values[$formId] = $this->decode(isset($row['value']) ? $row['value'] : null);
            }
        }

        return $values;
    }

    /**
     * The active notifications of one form, read where its definition says the
     * plugin keeps them.
     *
     * @param array      $inventory
     * @param int|string $formId
     *
     * @return int|null null when the definition does not read them or the read fails
     */
    public function countNotifications(array $inventory, $formId)
    {
        $read = isset($inventory['notifications']) && is_array($inventory['notifications']) ? $inventory['notifications'] : null;
        $formId = $this->toFormId($formId);

        if ($read === null || $formId === null) {
            return null;
        }

        $source = isset($read['source']) ? $read['source'] : 'table';

        if ($source === 'widgetActions') {
            return $inventory['source'] === 'elementor' ? $this->getElementor()->countNotifications($inventory, $read, $formId) : null;
        }

        if (!isset($read['activeKey'])) {
            return null;
        }

        if ($source === 'table') {
            $values = $this->readFormColumn($read, [$formId]);

            return $values === null ? null : $this->countActive(isset($values[$formId]) ? $values[$formId] : null, $read['activeKey']);
        }

        if ($source === 'rows') {
            return $this->countNotificationRows($read, $formId);
        }

        if (!is_int($formId) || !isset($inventory['postTypes']) || ($source !== 'postContent' && $source !== 'meta')) {
            return null;
        }

        $value = $source === 'postContent' ? $this->readPostContent($inventory['postTypes'], $formId) : $this->readPostMeta($formId, $read['key']);

        if ($value === null) {
            return null;
        }

        if (isset($read['path'])) {
            $value = $this->readPath($value, $read['path']);
        }

        return is_array($value) ? $this->countActive($value, $read['activeKey']) : 0;
    }

    /**
     * @return int|string|null An id as the inventory lists it: digits as an integer, `post_id:element_id` as it is
     */
    public function toFormId($value)
    {
        if (!is_scalar($value)) {
            return null;
        }

        if (preg_match('/^\d+$/D', (string) $value)) {
            return (int) $value;
        }

        if (preg_match(self::ELEMENTOR_KEY_PATTERN, (string) $value)) {
            return (string) $value;
        }

        $id = substr(preg_replace('/[^A-Za-z0-9_-]/', '', (string) $value), 0, FormSubmissionResolver::MAX_ID_LENGTH);

        return $id === '' ? null : $id;
    }

    /**
     * @return array [formId => ['activeNotifications' => int, 'entryCount' => int|null, 'lastEntryAt' => string|null]]
     */
    protected function readDetails(array $inventory, array $formIds)
    {
        $details = [];

        $source = isset($inventory['notifications']['source']) ? $inventory['notifications']['source'] : 'table';

        if (isset($inventory['notifications']) && $source !== 'table') {
            foreach ($formIds as $formId) {
                $count = $this->countNotifications($inventory, $formId);

                if ($count !== null) {
                    $details[$formId]['activeNotifications'] = $count;
                }
            }
        } elseif (isset($inventory['notifications'])) {
            $notifications = $this->readFormColumn($inventory['notifications'], $formIds);

            foreach ($notifications === null ? [] : $formIds as $formId) {
                $details[$formId]['activeNotifications'] = $this->countActive(
                    isset($notifications[$formId]) ? $notifications[$formId] : null,
                    $inventory['notifications']['activeKey']
                );
            }
        }

        if (isset($inventory['entries'])) {
            $entries = $this->readEntries($inventory['entries'], $formIds);

            foreach ($formIds as $formId) {
                $details[$formId]['entryCount'] = $entries === null ? null : (isset($entries[$formId]) ? $entries[$formId]['count'] : 0);
                $details[$formId]['lastEntryAt'] = $entries === null || !isset($entries[$formId]) ? null : $entries[$formId]['lastAt'];
            }
        }

        return $details;
    }

    protected function countActive($items, $activeKey)
    {
        $active = array_filter(is_array($items) ? $items : [], function ($item) use ($activeKey) {
            return !is_array($item) || !isset($item[$activeKey]) || $item[$activeKey];
        });

        return count($active);
    }

    /**
     * @return array|null [formId => ['count' => int, 'lastAt' => string|null]], null when they cannot be read
     */
    protected function readEntries(array $entries, array $formIds)
    {
        global $wpdb;

        $where = $this->buildWhere(isset($entries['where']) ? $entries['where'] : []);

        if ($where === null || !$this->isTable($this->valueOf($entries, 'table')) || !$this->areColumns([$this->valueOf($entries, 'form'), $this->valueOf($entries, 'date')])) {
            return null;
        }

        $table = $wpdb->prefix . $entries['table'];

        if (!$this->tableExists($table)) {
            return null;
        }

        if (empty($formIds)) {
            return [];
        }

        $conditions = array_merge(["`{$entries['form']}` IN ({$this->placeholders($formIds)})"], $where['sql']);
        $args = array_merge($formIds, $where['args']);

        $recorded = wp_umbrella_get_service('FormTestEntries');
        $testIds = $recorded->findKept($table, $formIds);

        if (!empty($testIds)) {
            $key = $recorded->findAutoIncrementKey($table);

            if ($key === null) {
                return null;
            }

            $conditions[] = "`{$key}` NOT IN (" . implode(', ', array_fill(0, count($testIds), '%d')) . ')';
            $args = array_merge($args, $testIds);
        }

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT `{$entries['form']}` AS form, COUNT(*) AS total, MAX(`{$entries['date']}`) AS lastAt FROM `{$table}` WHERE " . implode(' AND ', $conditions) . " GROUP BY `{$entries['form']}`",
            $args
        ), ARRAY_A);

        if (!empty($wpdb->last_error)) {
            return null;
        }

        $counts = [];

        foreach ((array) $rows as $row) {
            $formId = $this->toFormId(isset($row['form']) ? $row['form'] : null);

            if ($formId !== null) {
                $counts[$formId] = [
                    'count' => (int) $row['total'],
                    'lastAt' => empty($row['lastAt']) ? null : gmdate('c', strtotime($row['lastAt'] . ' UTC')),
                ];
            }
        }

        return $counts;
    }

    /**
     * Notifications kept one row each: the rows of the form, of a type when
     * given, whose active column is set.
     */
    protected function countNotificationRows(array $read, $formId)
    {
        global $wpdb;

        $hasType = isset($read['type']['column'], $read['type']['equals']);

        if (!$this->isTable($this->valueOf($read, 'table'))
            || !$this->areColumns([$this->valueOf($read, 'parent'), $this->valueOf($read, 'activeKey'), $hasType ? $read['type']['column'] : 'id'])
        ) {
            return null;
        }

        $table = $wpdb->prefix . $read['table'];

        if (!$this->tableExists($table)) {
            return null;
        }

        $conditions = ["`{$read['parent']}` = {$this->placeholder($formId)}"];
        $args = [$formId];

        if ($hasType) {
            $conditions[] = "`{$read['type']['column']}` = %s";
            $args[] = (string) $read['type']['equals'];
        }

        $args[] = self::MAX_NOTIFICATION_ROWS;
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT `{$read['activeKey']}` AS active FROM `{$table}` WHERE " . implode(' AND ', $conditions) . ' LIMIT %d',
            $args
        ), ARRAY_A);

        if (!empty($wpdb->last_error) || !is_array($rows)) {
            return null;
        }

        return count(array_filter($rows, function ($row) {
            return is_array($row) && !empty($row['active']);
        }));
    }

    /**
     * @return array|null The decoded post_content of the form post, null when it is missing or not JSON
     */
    protected function readPostContent(array $postTypes, $formId)
    {
        global $wpdb;

        $placeholders = implode(', ', array_fill(0, count($postTypes), '%s'));
        $content = $wpdb->get_var($wpdb->prepare(
            "SELECT post_content FROM {$wpdb->posts} WHERE ID = %d AND post_type IN ({$placeholders}) LIMIT 1",
            array_merge([(int) $formId], $postTypes)
        ));

        return $this->decode($content);
    }

    /**
     * @return array|null The decoded meta of the form post, null when it is missing
     */
    protected function readPostMeta($formId, $key)
    {
        global $wpdb;

        $value = $wpdb->get_var($wpdb->prepare(
            "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = %s LIMIT 1",
            (int) $formId,
            $key
        ));

        return $this->decode($value);
    }

    protected function readPath($data, $path)
    {
        foreach (explode('.', (string) $path) as $segment) {
            if (!is_array($data) || !array_key_exists($segment, $data)) {
                return null;
            }

            $data = $data[$segment];
        }

        return $data;
    }

    protected function decode($value)
    {
        if (!is_string($value)) {
            return null;
        }

        $decoded = is_serialized($value) ? unserialize($value, ['allowed_classes' => false]) : json_decode($value, true);

        return is_array($decoded) ? $decoded : null;
    }

    protected function tableExists($table)
    {
        global $wpdb;

        return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) === $table;
    }

    protected function isTable($table)
    {
        return is_string($table) && wp_umbrella_get_service('FormTestOperations')->isEntryTable($table);
    }

    protected function areColumns(array $columns)
    {
        foreach ($columns as $column) {
            if (!is_string($column) || !preg_match(FormDefinitionValidator::IDENTIFIER_PATTERN, $column)) {
                return false;
            }
        }

        return true;
    }

    protected function valueOf($values, $key)
    {
        return is_array($values) && isset($values[$key]) ? $values[$key] : null;
    }

    protected function placeholders(array $values)
    {
        return implode(', ', array_map(function ($value) {
            return $this->placeholder($value);
        }, $values));
    }

    protected function readTable(array $inventory)
    {
        global $wpdb;

        $aliasColumn = isset($inventory['alias']) ? $this->valueOf($inventory['alias'], 'column') : false;
        $where = $this->buildWhere(isset($inventory['where']) ? $inventory['where'] : []);

        if ($where === null || !$this->isTable($this->valueOf($inventory, 'table'))
            || !$this->areColumns([$this->valueOf($inventory, 'id'), $this->valueOf($inventory, 'title'), $aliasColumn === false ? 'id' : $aliasColumn])
        ) {
            return null;
        }

        $table = $wpdb->prefix . $inventory['table'];

        if (!$this->tableExists($table)) {
            return null;
        }

        $columns = "`{$inventory['id']}` AS id, `{$inventory['title']}` AS title";
        $columns .= isset($inventory['alias']) ? ", `{$inventory['alias']['column']}` AS alias" : '';
        $whereSql = empty($where['sql']) ? '' : ' WHERE ' . implode(' AND ', $where['sql']);
        $args = $where['args'];
        $args[] = self::MAX_FORMS;

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT {$columns} FROM `{$table}`{$whereSql} ORDER BY `{$inventory['id']}` ASC LIMIT %d",
            $args
        ), ARRAY_A);

        return $this->toForms($rows);
    }

    /**
     * @return array|null ['sql' => string[], 'args' => array], null when a condition is malformed
     */
    protected function buildWhere($wheres)
    {
        if (!is_array($wheres)) {
            return null;
        }

        $sql = [];
        $args = [];

        foreach ($wheres as $where) {
            $condition = is_array($where) ? $this->whereCondition($where) : null;

            if ($condition === null) {
                return null;
            }

            $sql[] = $condition['sql'];
            $args = array_merge($args, $condition['args']);
        }

        return ['sql' => $sql, 'args' => $args];
    }

    /**
     * @return array|null ['sql' => string, 'args' => array], null when the condition is malformed
     */
    protected function whereCondition(array $where)
    {
        if (!$this->areColumns([$this->valueOf($where, 'column')]) || (!array_key_exists('equals', $where) && !(isset($where['in']) && is_array($where['in'])))) {
            return null;
        }

        $column = "`{$where['column']}`";

        if (array_key_exists('equals', $where)) {
            return [
                'sql' => $column . ' = ' . $this->placeholder($where['equals']),
                'args' => [$where['equals']],
            ];
        }

        $values = array_values(array_filter($where['in'], function ($value) {
            return $value !== null;
        }));
        $hasNull = count($values) < count($where['in']);

        if (empty($values)) {
            return ['sql' => $column . ' IS NULL', 'args' => []];
        }

        $placeholders = array_map(function ($value) {
            return $this->placeholder($value);
        }, $values);
        $sql = $column . ' IN (' . implode(', ', $placeholders) . ')';

        return [
            'sql' => $hasNull ? '(' . $sql . ' OR ' . $column . ' IS NULL)' : $sql,
            'args' => $values,
        ];
    }

    protected function placeholder($value)
    {
        return is_int($value) ? '%d' : '%s';
    }

    protected function readPostTypes(array $inventory)
    {
        global $wpdb;

        $postTypes = implode(', ', array_fill(0, count($inventory['postTypes']), '%s'));
        $hasAlias = isset($inventory['alias']);
        $args = $hasAlias ? [$inventory['alias']['meta']] : [];
        $args = array_merge($args, $inventory['postTypes'], [self::MAX_FORMS]);
        $aliasColumn = $hasAlias ? ', pm.meta_value AS alias' : '';
        $aliasJoin = $hasAlias ? " LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = %s" : '';

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT p.ID AS id, p.post_title AS title{$aliasColumn} FROM {$wpdb->posts} p{$aliasJoin} WHERE p.post_type IN ({$postTypes}) AND p.post_status = 'publish' ORDER BY p.ID ASC LIMIT %d",
            $args
        ), ARRAY_A);

        return $this->toForms($rows);
    }

    protected function toForms($rows)
    {
        $forms = [];

        foreach ((array) $rows as $row) {
            $id = $this->toFormId(isset($row['id']) ? $row['id'] : null);

            if ($id === null || isset($forms[$id])) {
                continue;
            }

            $forms[$id] = [
                'id' => $id,
                'title' => mb_substr((string) $row['title'], 0, self::MAX_TITLE_LENGTH),
                'alias' => isset($row['alias']) ? (string) $row['alias'] : '',
            ];
        }

        return array_values($forms);
    }

    protected function readRows(array $inventory)
    {
        if ($inventory['source'] === 'elementor') {
            return $this->getElementor()->scan($inventory);
        }

        return $inventory['source'] === 'table' ? $this->readTable($inventory) : $this->readPostTypes($inventory);
    }

    /**
     * The details the scan already holds: no second read of `_elementor_data`.
     *
     * @return array [formId => ['activeNotifications' => int]]
     */
    protected function readScanDetails(array $rows)
    {
        $details = [];

        foreach ($rows as $row) {
            if (isset($row['notifications'])) {
                $details[$row['id']]['activeNotifications'] = $row['notifications'];
            }
        }

        return $details;
    }
}
