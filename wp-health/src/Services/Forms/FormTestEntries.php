<?php
namespace WPUmbrella\Services\Forms;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Records the entries a test submission created in the tables its definition
 * declares in `testMode.entryTables` (ADR-004, section 2). Nothing is deleted:
 * the entries stay visible to the site owner, and the inventory leaves them
 * out of the entry counts of the form.
 *
 * The `query` filter notes each `INSERT INTO {prefix}{table}` of a declared
 * table, with the prefix in use at that moment; on the next query, or at the
 * end, the insert id of that statement is read, as long as it inserted
 * exactly one row without an error. The id is kept when it is the value of
 * the one auto-increment primary key column of that table.
 *
 * The ids are kept in a non-autoloaded option, by table then by form, the
 * last MAX_KEPT_PER_FORM of each form.
 */
class FormTestEntries
{
    const OPTION = 'wp_umbrella_form_journey_entries';

    const MAX_ROWS = 50;

    const MAX_TABLES = 2;

    const MAX_KEPT_TABLES = 4;

    const MAX_KEPT_FORMS = 20;

    const MAX_KEPT_PER_FORM = 100;

    const KEY_PATTERN = '/^[A-Za-z0-9_]{1,64}$/D';

    /** A form id, or `post_id:form_id` for the integrations keyed by the document and the element. */
    const FORM_PATTERN = '/^(?=.{1,120}$)(?:\d{1,10}:)?[A-Za-z0-9_-]+$/D';

    const INSERT_PATTERN = '/^\s*INSERT\s+(?:IGNORE\s+)?INTO\s+`?([A-Za-z0-9_]+)`?[\s(]/i';

    /** [table => true] */
    protected $tables = [];

    protected $formId = '';

    protected $pending = null;

    /** [prefixed table => ['table' => string, 'ids' => int[]]] */
    protected $ids = [];

    protected $count = 0;

    protected $active = false;

    /**
     * @param mixed      $entryTables The `testMode.entryTables` of the definition
     * @param int|string $formId      The form the entries belong to
     */
    public function start($entryTables, $formId)
    {
        $this->tables = [];
        $this->ids = [];
        $this->count = 0;
        $this->pending = null;
        $this->formId = is_scalar($formId) && preg_match(self::FORM_PATTERN, (string) $formId) ? (string) $formId : '';

        $operations = wp_umbrella_get_service('FormTestOperations');

        foreach (is_array($entryTables) ? array_slice(array_values($entryTables), 0, self::MAX_TABLES) : [] as $table) {
            if (is_string($table) && $operations->isEntryTable($table)) {
                $this->tables[$table] = true;
            }
        }

        if (!empty($this->tables) && !$this->active) {
            add_filter('query', [$this, 'onQuery'], PHP_INT_MAX, 1);
            $this->active = true;
        }
    }

    public function onQuery($query)
    {
        $this->collect();

        if (!is_string($query) || $this->count >= self::MAX_ROWS) {
            return $query;
        }

        $found = $this->findInsertedTable($query);

        if ($found !== null) {
            $found['query'] = $query;
            $this->pending = $found;
        }

        return $query;
    }

    /**
     * Stops watching, keeps the ids collected and returns them.
     *
     * @return array [['table' => string, 'id' => int]], at most MAX_ROWS
     */
    public function finish()
    {
        $this->collect();

        if ($this->active) {
            remove_filter('query', [$this, 'onQuery'], PHP_INT_MAX);
            $this->active = false;
        }

        $entries = [];
        $kept = [];

        foreach ($this->ids as $fullTable => $inserted) {
            if ($this->findAutoIncrementKey($fullTable) === null) {
                continue;
            }

            $kept[$fullTable] = $inserted['ids'];

            foreach ($inserted['ids'] as $id) {
                $entries[] = ['table' => $inserted['table'], 'id' => $id];
            }
        }

        if (!empty($kept) && $this->formId !== '') {
            $this->keep($kept);
        }

        $this->ids = [];
        $this->count = 0;

        return $entries;
    }

    /**
     * The ids of the test entries kept for these forms in a table.
     *
     * @param string   $fullTable The table with its prefix
     * @param string[] $formIds
     *
     * @return int[]
     */
    public function findKept($fullTable, array $formIds)
    {
        $stored = $this->read();

        if (!is_string($fullTable) || !isset($stored[$fullTable]) || !is_array($stored[$fullTable])) {
            return [];
        }

        $ids = [];

        foreach ($formIds as $formId) {
            $formId = (string) $formId;

            if (isset($stored[$fullTable][$formId]) && is_array($stored[$fullTable][$formId])) {
                $ids = array_merge($ids, array_slice($stored[$fullTable][$formId], -self::MAX_KEPT_PER_FORM));
            }
        }

        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), function ($id) {
            return $id > 0;
        })));

        return array_slice($ids, 0, self::MAX_KEPT_FORMS * self::MAX_KEPT_PER_FORM);
    }

    /**
     * @return string|null The one column of the primary key when it is the auto-increment column, null otherwise
     */
    public function findAutoIncrementKey($fullTable)
    {
        global $wpdb;

        if (!is_string($fullTable) || !preg_match(self::KEY_PATTERN, $fullTable)) {
            return null;
        }

        $columns = $wpdb->get_results("SHOW COLUMNS FROM `{$fullTable}`", ARRAY_A);
        $primary = [];

        foreach (is_array($columns) ? $columns : [] as $column) {
            if (is_array($column) && isset($column['Key']) && $column['Key'] === 'PRI') {
                $primary[] = $column;
            }
        }

        if (count($primary) !== 1 || !isset($primary[0]['Field'], $primary[0]['Extra'])
            || !preg_match(self::KEY_PATTERN, (string) $primary[0]['Field'])
            || stripos((string) $primary[0]['Extra'], 'auto_increment') === false
        ) {
            return null;
        }

        return (string) $primary[0]['Field'];
    }

    /**
     * @return array|null ['table' => string, 'full' => string]
     */
    protected function findInsertedTable($query)
    {
        global $wpdb;

        if (!preg_match(self::INSERT_PATTERN, $query, $matches) || stripos($query, 'ON DUPLICATE KEY') !== false) {
            return null;
        }

        $prefix = (string) $wpdb->prefix;

        if ($prefix === '' || strpos($matches[1], $prefix) !== 0) {
            return null;
        }

        $table = substr($matches[1], strlen($prefix));

        return isset($this->tables[$table]) ? ['table' => $table, 'full' => $matches[1]] : null;
    }

    /**
     * Reads the insert id of the statement noted last, once it has run.
     *
     * It runs from the `query` filter of the next statement, before that
     * statement runs: `last_query`, `rows_affected` and `last_error` still
     * describe the noted one, but `$wpdb->insert_id` may not. wpdb::insert()
     * and wpdb::replace() set it to 0 before their statement reaches the
     * filter (wpdb::_insert_replace_helper()), so an entry inserted right
     * before another insert() (Elementor Pro's submission then its values,
     * WPForms Pro's entry then its fields) would lose its id. The connection
     * has run nothing since the noted statement, so its id is read there
     * when wpdb's copy was cleared.
     */
    protected function collect()
    {
        global $wpdb;

        if ($this->pending === null) {
            return;
        }

        $pending = $this->pending;
        $this->pending = null;

        if (!isset($wpdb->last_query) || $wpdb->last_query !== $pending['query']
            || !empty($wpdb->last_error)
            || (int) $wpdb->rows_affected !== 1
            || $this->count >= self::MAX_ROWS
        ) {
            return;
        }

        $id = (int) $wpdb->insert_id;

        if ($id < 1) {
            $id = $this->connectionInsertId();
        }

        if ($id < 1) {
            return;
        }

        if (!isset($this->ids[$pending['full']])) {
            $this->ids[$pending['full']] = ['table' => $pending['table'], 'ids' => []];
        }

        $this->ids[$pending['full']]['ids'][] = $id;
        $this->count++;
    }

    /**
     * The id the database connection gives for the statement it ran last, 0
     * when it is not a mysqli link (a db.php drop-in) or cannot answer.
     */
    protected function connectionInsertId()
    {
        global $wpdb;

        $connection = isset($wpdb->dbh) ? $wpdb->dbh : null;

        if (!$connection instanceof \mysqli) {
            return 0;
        }

        try {
            return (int) mysqli_insert_id($connection);
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /**
     * Adds the ids to those of the form, most recent last. The forms and the
     * tables written last are the ones kept.
     *
     * @param array $kept [prefixed table => int[]]
     */
    protected function keep(array $kept)
    {
        $stored = $this->read();

        foreach ($kept as $fullTable => $ids) {
            $forms = isset($stored[$fullTable]) && is_array($stored[$fullTable]) ? $stored[$fullTable] : [];
            $before = isset($forms[$this->formId]) && is_array($forms[$this->formId]) ? array_map('intval', $forms[$this->formId]) : [];
            $merged = array_values(array_unique(array_merge($before, $ids)));

            unset($forms[$this->formId], $stored[$fullTable]);
            $forms[$this->formId] = array_slice($merged, -self::MAX_KEPT_PER_FORM);
            $stored[$fullTable] = array_slice($forms, -self::MAX_KEPT_FORMS, null, true);
        }

        update_option(self::OPTION, array_slice($stored, -self::MAX_KEPT_TABLES, null, true), false);
    }

    protected function read()
    {
        $stored = get_option(self::OPTION, []);

        return is_array($stored) ? $stored : [];
    }
}
