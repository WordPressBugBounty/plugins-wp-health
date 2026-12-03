<?php
namespace WPUmbrella\Services\Provider;

class DatabaseTables
{
    const NAME_SERVICE = 'DatabaseTablesProvider';

    // CHECKSUM TABLE reads every row. Past these, the request outlives the host's proxy (180 s on Kinsta).
    const CHECKSUM_MAX_TABLE_SIZE = 1073741824;

    const CHECKSUM_TIME_BUDGET_IN_SECONDS = 60;

    protected function now()
    {
        return microtime(true);
    }

    /**
     * Checksums the tables one by one, smallest first, until one is too large or the budget is spent.
     * The worker dumps a table without a checksum on every backup.
     *
     * @param array $tables [['name' => string, 'size' => int], ...]
     *
     * @return array table name => checksum
     */
    public function getTablesChecksumWithinBudget(array $tables)
    {
        usort($tables, function ($a, $b) {
            return (int) $a['size'] <=> (int) $b['size'];
        });

        $start = $this->now();
        $checksum = [];

        foreach ($tables as $table) {
            if ((int) $table['size'] > self::CHECKSUM_MAX_TABLE_SIZE || $this->now() - $start > self::CHECKSUM_TIME_BUDGET_IN_SECONDS) {
                break;
            }

            $checksum += $this->getTablesChecksum(['tables' => [$table['name']]]);
        }

        return $checksum;
    }

    /**
     * @param string $name
     *
     * @return string|null
     */
    protected function quoteIdentifier($name)
    {
        if (!is_string($name) || preg_match('/[\x00-\x1F\x7F]/', $name)) {
            return null;
        }

        return '`' . str_replace('`', '``', $name) . '`';
    }

    /**
     * @param string $tableName
     */
    public function getTableStatus($tableName)
    {
        global $wpdb;

        $db = $this->quoteIdentifier(wp_umbrella_get_service('WordPressContext')->getConstant('DB_NAME'));

        if ($db === null || $this->quoteIdentifier($tableName) === null) {
            return null;
        }

        $result = $wpdb->get_results(
            sprintf('SHOW TABLE STATUS FROM %s WHERE Name = "%s"', $db, esc_sql($tableName)),
            ARRAY_A
        );

        return $result[0];
    }

    public function getTableColumns($tableName)
    {
        global $wpdb;

        $table = $this->quoteIdentifier($tableName);

        if ($table === null) {
            return [];
        }

        $result = $wpdb->get_results(
            sprintf('SHOW COLUMNS FROM %s', $table),
            ARRAY_A
        );

        return $result;
    }

    public function getTablesChecksum(array $params = [])
    {
        global $wpdb;

        if (!isset($params['tables'])) {
            return [];
        }

        $tables = array_filter(array_map([$this, 'quoteIdentifier'], $params['tables']));

        if (empty($tables)) {
            return [];
        }

        $query = implode(',', $tables);

        $results = $wpdb->get_results('CHECKSUM TABLE ' . $query, ARRAY_A);
        $checksum = [];

        foreach ($results as $row) {
            $tableName = str_replace(sprintf('%s.', $wpdb->dbname), '', $row['Table']);
            $checksum[$tableName] = $row['Checksum'];
        }

        return $checksum;
    }

    public function getTables()
    {
        global $wpdb;
        try {
            $tables = $wpdb->get_results("SHOW FULL TABLES FROM `{$wpdb->dbname}` WHERE Table_type = 'BASE TABLE'", ARRAY_N);
            $prefix = $wpdb->prefix;
            return array_reduce($tables, function ($current, $item) use ($prefix) {
                if (strpos($item[0], $prefix) === 0) {
                    array_push($current, $item[0]);
                }
                return $current;
            }, []);
        } catch (\Exception $e) {
            $tables = $wpdb->get_results("SHOW TABLES LIKE '{$wpdb->prefix}%'", ARRAY_N);
            return array_reduce($tables, function ($current, $item) {
                array_push($current, $item[0]);
                return $current;
            }, []);
        }
    }

    public function getTablesWithSize()
    {
        global $wpdb;

        $db = wp_umbrella_get_service('WordPressContext')->getConstant('DB_NAME');
        $likePrefix = sprintf('%s%%', $wpdb->prefix);

        try {
            $tables = $wpdb->get_results(
                $wpdb->prepare('SELECT table_name AS "name", data_length as size FROM information_schema.TABLES WHERE table_schema = %s AND table_name LIKE %s AND table_type = %s', $db, $likePrefix, 'BASE TABLE'),
                ARRAY_A
            );
        } catch (\Exception $e) {
            $tables = $wpdb->get_results(
                $wpdb->prepare('SELECT table_name AS "name", data_length as size FROM information_schema.TABLES WHERE table_schema = %s AND table_name LIKE %s', $db, $likePrefix),
                ARRAY_A
            );
        }

        $checksum = $this->getTablesChecksumWithinBudget($tables);

        foreach ($tables as $key => $table) {
            $columns = $this->getTableColumns($table['name']);
            $status = $this->getTableStatus($table['name']);
            $tables[$key]['columns'] = array_map(function ($column) {
                return $column['Field'];
            }, $columns);

            $tables[$key]['rows'] = isset($status['Rows']) ? (int) $status['Rows'] : 0;

            $tables[$key]['size'] = (int) $table['size'];
            $tables[$key]['checksum'] = isset($checksum[$table['name']]) ? $checksum[$table['name']] : null;
        }

        return $tables;
    }

    /**
     * @return array
     * [
     * 		[
     * 			'table' => 'wp_posts',
     * 			'size_mb' => 10
     * 		]
     * 		...
     * 	]
     */
    public function getTablesSize()
    {
        global $wpdb;
        try {
            $tables = $wpdb->get_results("
				SELECT
					TABLE_NAME AS 'table',
					ROUND((DATA_LENGTH + INDEX_LENGTH) / 1024 / 1024) AS 'size_mb'
				FROM
					information_schema.TABLES
				WHERE
					TABLE_SCHEMA = '{$wpdb->dbname}'
				AND
					TABLE_NAME LIKE '{$wpdb->prefix}%'
				AND
					TABLE_TYPE = 'BASE TABLE'
				ORDER BY
					(DATA_LENGTH + INDEX_LENGTH)
				DESC
			", ARRAY_A);
        } catch (\Exception $th) {
            $tables = $wpdb->get_results("
				SELECT
					TABLE_NAME AS 'table',
					ROUND((DATA_LENGTH + INDEX_LENGTH) / 1024 / 1024) AS 'size_mb'
				FROM
					information_schema.TABLES
				WHERE
					TABLE_SCHEMA = '{$wpdb->dbname}'
				AND
					TABLE_NAME LIKE '{$wpdb->prefix}%'
				ORDER BY
					(DATA_LENGTH + INDEX_LENGTH)
				DESC
			", ARRAY_A);
        }

        return array_map(function ($item) {
            return [
                'table' => $item['table'],
                'size_mb' => (int) $item['size_mb'],
            ];
        }, $tables);
    }

    public function getColumnCharLengthCheckByTable($table)
    {
        global $wpdb;

        switch ($table) {
            case "{$wpdb->prefix}postmeta":
                return [
                    'column' => 'meta_value',
                    'id' => 'meta_id'
                ];
            case "{$wpdb->prefix}posts":
                return [
                    'column' => 'post_content',
                    'id' => 'ID'
                ];
            default:
                return apply_filters('wp_umbrella_get_column_char_length', [
                    'column' => '',
                    'id' => ''
                ], $table);
        }
    }

    public function getTableSizeDetailWithHighValue($table)
    {
        try {
            global $wpdb;

            $data = $this->getColumnCharLengthCheckByTable($table);
            $column = $data['column'];
            $id = $data['id'];

            // Multiple by 3 for prevent unicode
            $tables = $wpdb->get_results("
				SELECT (CHAR_LENGTH({$column})*3) as bytes, `{$id}` as id
				FROM {$table}
				HAVING bytes IS NOT NULL
			", ARRAY_A);

            return $tables;
        } catch (\Exception $th) {
            return [];
        }
    }

    public function getTableSizeDetailWithNoHighValue($table)
    {
        try {
            global $wpdb;

            $data = $this->getColumnCharLengthCheckByTable($table);
            $column = $data['column'];
            $id = $data['id'];

            // Multiple by 3 for prevent unicode
            $tables = $wpdb->get_results("
				SELECT (CHAR_LENGTH({$column})*3) as bytes, `{$id}` as id
				FROM {$table}
				HAVING bytes IS NULL
			", ARRAY_A);

            return $tables;
        } catch (\Exception $th) {
            return [];
        }
    }

    public function getCountRows($table)
    {
        global $wpdb;
        $result = $wpdb->get_row("SELECT COUNT(*) as 'count' FROM {$table}", ARRAY_A);
        return (int) $result['count'];
    }
}
