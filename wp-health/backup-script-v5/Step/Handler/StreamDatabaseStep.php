<?php

if (!class_exists('UmbrellaStreamDatabaseStep', false)):
    class UmbrellaStreamDatabaseStep extends UmbrellaAbstractStepHandler
    {
        /** @var UmbrellaConnectionInterface|null */
        protected $connection;

        /** @var array */
        protected $tables = [];

        /** @var int */
        protected $offset = 0;

        /** @var int */
        protected $nextTable = 0;

        /** @var int */
        protected $tablesDumped = 0;

        /** @var UmbrellaCleanup|null */
        protected static $pendingCleanup = null;

        public static function runPendingCleanup()
        {
            if (self::$pendingCleanup === null) {
                return;
            }

            $cleanup = self::$pendingCleanup;
            self::$pendingCleanup = null;
            $cleanup->handleDatabase();
        }

        public function __construct($params)
        {
            parent::__construct($params);

            $this->connection = isset($params['connection']) ? $params['connection'] : null;
        }

        protected function execute($stepContext)
        {
            if (isset($this->request['request_database_backup']) && $this->request['request_database_backup'] === false) {
                return UmbrellaStepOutcome::done();
            }

            $context = $this->contextAt([], $this->batchSettings($stepContext));
            self::$pendingCleanup = new UmbrellaCleanup(['context' => $context]);

            try {
                $context->createBackupDirectoryIfNotExists();

                if ($this->connection === null) {
                    $this->connection = $this->openConnection();
                }

                try {
                    $this->tables = $this->sortedTables($this->withoutUnsafeNames(
                        UmbrellaSchemaOnlyTables::apply(
                            UmbrellaDatabaseFunction::getListTables($this->connection, $context),
                            $context->getDatabasePrefix()
                        ),
                        empty($stepContext->getCursor())
                    ));
                    $this->offset = $this->resumeIndex($stepContext->getCursor());
                    $this->nextTable = $this->offset;

                    if ($this->offset < count($this->tables)) {
                        $this->dump($context);
                    }
                } finally {
                    $this->connection->close();
                }
            } finally {
                self::runPendingCleanup();
            }

            if ($this->tablesDumped === 0 && $this->socket->getTablesFailed() === 0) {
                return UmbrellaStepOutcome::done();
            }

            return UmbrellaStepOutcome::done([], $this->countersSoFar());
        }

        /**
         * @param UmbrellaContext $context
         */
        protected function dump($context)
        {
            $this->socket->setPositionListener(function ($kind, $value) {
                if ($kind !== 'database_dump') {
                    return;
                }

                $this->nextTable = max($this->nextTable, $this->offset + $value + 1);
                $this->tablesDumped++;
                $this->socket->sendAcknowledgedStepProgress($this->cursorAt($this->nextTable));
            });

            $this->socket->sendStructuredLog(UmbrellaBackupLogCode::BACKUP_SEND_DATABASE_START, [
                'send_to' => 'websocket',
            ]);

            $databaseBackup = new UmbrellaDatabaseBackup([
                'context' => $context,
                'connection' => $this->connection,
                'socket' => $this->socket,
            ]);
            $databaseBackup->backup(array_slice($this->tables, $this->offset));

            $this->socket->sendStructuredLog(UmbrellaBackupLogCode::BACKUP_SEND_DATABASE_END, [
                'from' => 'websocket',
            ]);
        }

        /**
         * @return UmbrellaConnectionInterface
         */
        protected function openConnection()
        {
            return UmbrellaDatabaseFunction::getConnection(UmbrellaDatabaseConfiguration::fromArray($this->credentials()));
        }

        /**
         * @param UmbrellaStepContext $stepContext
         * @return array
         */
        protected function batchSettings($stepContext)
        {
            $settings = [];
            $maxLines = $stepContext->getMaxLinesPerTable();

            if ($maxLines > 0) {
                $limits = UmbrellaStepRequestContext::lineLimits(
                    isset($this->request['maximum_lines_by_table_by_batch']) ? $this->request['maximum_lines_by_table_by_batch'] : []
                );
                $tables = isset($this->request['tables']) ? (array) $this->request['tables'] : [];

                foreach ($tables as $table) {
                    $limits[$table] = isset($limits[$table]) && $limits[$table] > 0 ? min($limits[$table], $maxLines) : $maxLines;
                }

                $settings['maximum_lines_by_table_by_batch'] = $limits;
            }

            if ($stepContext->getIntervalBetweenBatchMs() > 0) {
                $settings['interval_between_batch'] = $stepContext->getIntervalBetweenBatchMs() / 1000;
            }

            return $settings;
        }

        /**
         * @return array
         */
        protected function credentials()
        {
            $database = isset($this->request['database']) && is_array($this->request['database']) ? $this->request['database'] : [];
            $constants = [
                'db_user' => 'UMBRELLA_DB_USER',
                'db_password' => 'UMBRELLA_DB_PASSWORD',
                'db_host' => 'UMBRELLA_DB_HOST',
                'db_name' => 'UMBRELLA_DB_NAME',
                'db_ssl' => 'UMBRELLA_DB_SSL',
            ];
            $credentials = [];

            foreach ($constants as $key => $constant) {
                $credentials[$key] = defined($constant) && constant($constant) !== '[[' . $constant . ']]'
                    ? constant($constant)
                    : htmlspecialchars(isset($database[$key]) ? (string) $database[$key] : '', FILTER_SANITIZE_SPECIAL_CHARS);
            }

            return $credentials;
        }

        /**
         * @param string $name
         * @return bool
         */
        public static function isSafeTableName($name)
        {
            return is_string($name) && $name !== '' && preg_match('/[\x00-\x1F\x7F`\/\\\\]/', $name) !== 1;
        }

        /**
         * @param array $tables
         * @param bool $report
         * @return array
         */
        protected function withoutUnsafeNames($tables, $report)
        {
            $kept = [];

            foreach ($tables as $table) {
                if (self::isSafeTableName($table['name'])) {
                    $kept[] = $table;
                    continue;
                }

                if ($report) {
                    $this->socket->sendDatabaseErrorDump($table['name'], 'unsafe_table_name');
                }
            }

            return $kept;
        }

        /**
         * @param array $tables
         * @return array
         */
        protected function sortedTables($tables)
        {
            usort($tables, function ($a, $b) {
                return strcmp($a['name'], $b['name']);
            });

            return $tables;
        }

        /**
         * @param array $cursor
         * @return int
         */
        protected function resumeIndex($cursor)
        {
            if (isset($cursor['table']) && is_string($cursor['table']) && $cursor['table'] !== '') {
                foreach ($this->tables as $index => $table) {
                    if (strcmp($table['name'], $cursor['table']) >= 0) {
                        return $index;
                    }
                }

                return count($this->tables);
            }

            if (isset($cursor['nextTable']) && is_int($cursor['nextTable'])) {
                return min(max(0, $cursor['nextTable']), count($this->tables));
            }

            return 0;
        }

        /**
         * @param int $index
         * @return array
         */
        protected function cursorAt($index)
        {
            if ($index >= count($this->tables)) {
                return ['nextTable' => $index];
            }

            return ['nextTable' => $index, 'table' => $this->tables[$index]['name']];
        }

        protected function cursorAtSuspension($stepContext, $processorCursor)
        {
            return $this->cursorAt(max($this->nextTable, $this->offset + $processorCursor));
        }

        protected function countersSoFar()
        {
            return [
                'tables' => $this->tablesDumped,
                'tables_failed' => $this->socket->getTablesFailed(),
                'tables_connection_lost' => $this->socket->getTablesConnectionLost(),
            ];
        }

        protected function cursorOnFailure($stepContext)
        {
            if ($this->tablesDumped === 0) {
                return null;
            }

            return $this->cursorAt($this->nextTable);
        }
    }
endif;
