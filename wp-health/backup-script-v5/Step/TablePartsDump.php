<?php

if (!class_exists('UmbrellaTablePartsDump', false)):
    class UmbrellaTablePartsDump
    {
        const PART_BYTES = 16777216;

        const DEFAULT_BATCH_ROWS = 2000;

        const VALUES_PER_INSERT = 300;

        const INTEGER_TYPES = ['tinyint', 'smallint', 'mediumint', 'int', 'bigint'];

        /**
         * First line of every file of a v5 table dump. A comment, so the restore
         * scanner skips it ("-- " lines) and it never matches the end markers the
         * restore and the mirror look for in the last bytes of a file.
         */
        const FORMAT_HEADER = "-- Umbrella dump format 2\n";

        /** Last line of the last file of a table */
        const TABLE_END = "-- Umbrella table end\n";

        /** Last line of a file the table goes on from, followed by the name of the next file */
        const TABLE_CONTINUES_IN = '-- Umbrella table continues in ';

        /** @var int */
        protected $partBytes = self::PART_BYTES;

        /** @var int|null Size cap of every file when the project dumps its tables in partitioned files */
        protected $fileBytes = null;

        /** @var UmbrellaConnectionInterface */
        protected $connection;

        /** @var UmbrellaStepSocket */
        protected $socket;

        /** @var array name, noData, columns */
        protected $table;

        /** @var string */
        protected $tablePath;

        /** @var resource|false|null */
        protected $handle = null;

        /** @var string */
        protected $partPath = '';

        /** @var int */
        protected $partSize = 0;

        /** @var int */
        protected $written = 0;

        /** @var int */
        protected $partsSent = 0;

        public function __construct($connection, $socket, $table, $tablePath)
        {
            $this->connection = $connection;
            $this->socket = $socket;
            $this->table = $table;
            $this->tablePath = $tablePath;
        }

        /**
         * @param int $bytes
         */
        public function partitionFilesAt($bytes)
        {
            if ((int) $bytes > 0) {
                $this->fileBytes = (int) $bytes;
                $this->partBytes = min($this->partBytes, $this->fileBytes);
            }
        }

        /**
         * @param array|null $resume ['part' => int, 'key' => string]
         * @param int $batchSize Rows per SELECT, 0 for the default
         * @param float $intervalBetweenBatch
         * @param callable $onPartSent function (array $next)
         * @return int|false Bytes written, false when the first file cannot be opened
         * @throws UmbrellaDatabasePreventMaxExecutionTime
         * @throws UmbrellaException
         */
        public function dump($resume, $batchSize, $intervalBetweenBatch, $onPartSent)
        {
            $keyColumn = $this->keyColumn($this->primaryKey());

            if ($keyColumn === null) {
                return $this->dumpWhole($batchSize, $intervalBetweenBatch);
            }

            $name = $this->table['name'];
            $position = $this->startingPosition($resume);
            $batchSize = (int) $batchSize > 0 ? (int) $batchSize : self::DEFAULT_BATCH_ROWS;

            if (!$this->open($position['part'])) {
                return false;
            }

            $this->write($position['part'] === 1 ? $this->tableHeader() : $this->sessionHeader() . ($this->table['noData'] ? '' : $this->lockHeader()));

            if (!$this->table['noData']) {
                $maxInsertBytes = $this->maxInsertBytes();
                $select = rtrim(UmbrellaSqlInstruction::createSelectQuery($name, $this->table['columns']), ';');
                $values = [];
                $valuesBytes = 0;
                $more = true;

                while ($more) {
                    $rows = $this->connection->query($this->batchQuery($select, $keyColumn, $position['key'], $batchSize), [], true);
                    $read = 0;
                    $timeUp = false;
                    $cut = false;

                    while (!$cut && ($row = $rows->fetch())) {
                        $read++;
                        $tuple = UmbrellaSqlInstruction::createValuesTuple($this->connection, $this->table['columns'], $row);
                        $values[] = $tuple;
                        $valuesBytes += strlen($tuple) + 1;
                        $position['key'] = (string) $row[$keyColumn];

                        if (count($values) >= self::VALUES_PER_INSERT || $valuesBytes >= $maxInsertBytes) {
                            $this->write($this->insert($values));
                            $values = [];
                            $valuesBytes = 0;
                        }

                        $timeUp = self::isTimeUp();
                        $cut = $timeUp || $this->partSize + $valuesBytes >= $this->partBytes;
                    }

                    $rows->free();
                    $more = $cut || $read === $batchSize;

                    if ($cut) {
                        if (!empty($values)) {
                            $this->write($this->insert($values));
                            $values = [];
                            $valuesBytes = 0;
                        }

                        $position['part']++;
                        $this->close($this->footer(basename($this->partPathOf($position['part']))));
                        $this->send($this->partPath);
                        call_user_func($onPartSent, $position);

                        if ($timeUp) {
                            $this->socket->sendLog(sprintf('Time budget spent in table %s, resuming at part %d', $name, $position['part']));
                            throw new UmbrellaDatabasePreventMaxExecutionTime(0);
                        }

                        if (!$this->open($position['part'])) {
                            throw new UmbrellaException('File handle in error: ' . basename($this->partPath), 'dump_open_failed');
                        }
                        $this->write($this->sessionHeader() . $this->lockHeader());
                    }

                    if ($more && $intervalBetweenBatch > 0) {
                        time_nanosleep(0, 10000000);
                    }
                }

                if (!empty($values)) {
                    $this->write($this->insert($values));
                }
            }

            $this->close($this->footer(null));
            $this->send($this->partPath);

            return $this->written;
        }

        /**
         * @return int|false
         * @throws UmbrellaException
         */
        protected function dumpWhole($batchSize, $intervalBetweenBatch)
        {
            if ($this->fileBytes !== null) {
                return $this->dumpWholeInFiles($batchSize, $intervalBetweenBatch);
            }

            $handle = new UmbrellaFileHandle($this->tablePath, 'wb');

            if ($handle->isInError()) {
                return false;
            }

            $handle->write(self::FORMAT_HEADER);
            $size = UmbrellaSqlInstruction::dumpTupleTable($this->connection, $this->table, $handle, $this->socket, (int) $batchSize, $intervalBetweenBatch);
            $handle->write(self::TABLE_END);
            $handle->close();
            $this->send($this->tablePath);

            return $size + strlen(self::FORMAT_HEADER) + strlen(self::TABLE_END);
        }

        /**
         * @return int|false
         * @throws UmbrellaException
         */
        protected function dumpWholeInFiles($batchSize, $intervalBetweenBatch)
        {
            $handle = new UmbrellaMarkedRotatingFileHandle($this->tablePath, $this->fileBytes, function ($path) {
                $this->send($path);
            }, $this->table['name']);

            if ($handle->isInError()) {
                return false;
            }

            $size = UmbrellaSqlInstruction::dumpTupleTable($this->connection, $this->table, $handle, $this->socket, (int) $batchSize, $intervalBetweenBatch);
            $handle->close();

            $directory = dirname($this->tablePath) . DIRECTORY_SEPARATOR . $this->table['name'];
            if (is_dir($directory)) {
                @rmdir($directory);
            }

            return $size;
        }

        /**
         * @return string[]
         */
        protected function primaryKey()
        {
            try {
                $keys = $this->connection->query("SHOW KEYS IN `{$this->table['name']}` WHERE Key_name = 'PRIMARY'")->fetchAll();
            } catch (Exception $e) {
                return [];
            }

            $columns = [];

            foreach (is_array($keys) ? $keys : [] as $key) {
                if (isset($key['Column_name'])) {
                    $columns[isset($key['Seq_in_index']) ? (int) $key['Seq_in_index'] : count($columns) + 1] = $key['Column_name'];
                }
            }
            ksort($columns);

            return array_values($columns);
        }

        /**
         * @param string[] $primaryKey
         * @return string|null
         */
        protected function keyColumn($primaryKey)
        {
            if (count($primaryKey) !== 1) {
                return null;
            }

            foreach ($this->table['columns'] as $column) {
                if ($column->name === $primaryKey[0]
                    && preg_match('/^[a-z]+/', strtolower((string) $column->type), $type) === 1
                    && in_array($type[0], self::INTEGER_TYPES, true)) {
                    return $column->name;
                }
            }

            return null;
        }

        protected function startingPosition($resume)
        {
            if (isset($resume['part'], $resume['key'])
                && is_int($resume['part']) && $resume['part'] >= 2
                && is_string($resume['key']) && preg_match('/^-?\d+$/', $resume['key']) === 1) {
                return ['part' => $resume['part'], 'key' => $resume['key']];
            }

            return ['part' => 1, 'key' => null];
        }

        protected function batchQuery($select, $keyColumn, $key, $batchSize)
        {
            $where = $key === null ? '' : " WHERE `$keyColumn` > " . $key;

            return $select . $where . " ORDER BY `$keyColumn` ASC LIMIT " . $batchSize . ';';
        }

        protected function maxInsertBytes()
        {
            $maxInsertBytes = 8 << 20;
            $packetRow = $this->connection->query("SHOW VARIABLES LIKE 'max_allowed_packet'")->fetch();

            if (is_array($packetRow) && (int) end($packetRow) > 0) {
                $maxInsertBytes = min((int) (end($packetRow) / 2), $maxInsertBytes);
            }

            return $maxInsertBytes;
        }

        /**
         * @param array $columns
         * @return string
         */
        public static function columnsSignature($columns)
        {
            $signature = [];

            foreach ($columns as $column) {
                $signature[] = $column->name . ' ' . $column->type;
            }

            return md5(implode("\n", $signature));
        }

        protected function insert($values)
        {
            $columns = [];

            foreach ($this->table['columns'] as $column) {
                $columns[] = '`' . str_replace('`', '``', $column->name) . '`';
            }

            return "INSERT INTO `{$this->table['name']}` (" . implode(',', $columns) . ') VALUES ' . implode(',', $values) . ";\n";
        }

        protected function partPathOf($part)
        {
            return $part === 1 ? $this->tablePath : sprintf('%s.part%04d.sql', $this->tablePath, $part);
        }

        /**
         * @return bool
         */
        protected function open($part)
        {
            $this->partPath = $this->partPathOf($part);
            $this->handle = @fopen($this->partPath, 'wb');
            $this->partSize = 0;

            return $this->handle !== false;
        }

        /**
         * @throws UmbrellaException
         */
        protected function write($data)
        {
            if (@fwrite($this->handle, $data) !== strlen($data)) {
                throw new UmbrellaException('Cannot write ' . basename($this->partPath), 'dump_write_failed');
            }

            $this->partSize += strlen($data);
            $this->written += strlen($data);
        }

        /**
         * @throws UmbrellaException
         */
        protected function close($footer)
        {
            $this->write($footer);
            $closed = @fclose($this->handle);
            $this->handle = null;

            if (!$closed) {
                throw new UmbrellaException('Cannot write ' . basename($this->partPath), 'dump_write_failed');
            }
        }

        /**
         * @throws UmbrellaException
         */
        protected function send($path)
        {
            $sent = $this->socket->send($path);
            @unlink($path);

            if ($sent === false) {
                throw new UmbrellaException('Cannot send ' . basename($path), 'table_part_send_failed');
            }

            $this->partsSent++;
        }

        /**
         * @return int
         */
        public function partsSent()
        {
            return $this->partsSent;
        }

        protected function sessionHeader()
        {
            return self::FORMAT_HEADER
                . "-- <?php die(); ?>\n"
                . "-- Umbrella backup format\n"
                . '-- Generated at: ' . date('c') . "\n\n"
                . "/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;\n"
                . "/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;\n"
                . "/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;\n"
                . "/*!40101 SET NAMES utf8 */;\n"
                . "/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;\n"
                . "/*!40103 SET TIME_ZONE='+00:00' */;\n"
                . "/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;\n"
                . "/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;\n"
                . "/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;\n"
                . "/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;\n\n";
        }

        protected function tableHeader()
        {
            $name = $this->table['name'];
            $result = $this->connection->query("SHOW CREATE TABLE `$name`")->fetch();
            $createTable = isset($result['Create Table']) ? $result['Create Table'] : '';

            if (empty($createTable)) {
                throw new UmbrellaException(sprintf('SHOW CREATE TABLE did not return expected result for table %s', $name), 'no_create_table');
            }

            return $this->sessionHeader()
                . "DROP TABLE IF EXISTS `$name`;\n\n"
                . "/*!40101 SET @saved_cs_client     = @@character_set_client */;\n"
                . "/*!40101 SET character_set_client = utf8 */;\n\n"
                . "$createTable;\n\n"
                . "/*!40101 SET character_set_client = @saved_cs_client */;\n\n"
                . ($this->table['noData'] ? '' : $this->lockHeader());
        }

        protected function lockHeader()
        {
            return "LOCK TABLES `{$this->table['name']}` WRITE;\n"
                . "/*!40000 ALTER TABLE `{$this->table['name']}` DISABLE KEYS */;\n\n";
        }

        /**
         * @param string|null $nextPart File name of the next part, null on the last one
         */
        protected function footer($nextPart)
        {
            $footer = '';

            if (!$this->table['noData']) {
                $footer .= $nextPart === null ? "\n/*!40000 ALTER TABLE `{$this->table['name']}` ENABLE KEYS */;" : '';
                $footer .= "\nUNLOCK TABLES;\n";
            }

            return $footer
                . "\n/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;\n"
                . "/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;\n"
                . "/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;\n"
                . "/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;\n"
                . "/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;\n"
                . "/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;\n"
                . "/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;\n"
                . "/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;\n"
                . ($nextPart === null ? self::TABLE_END : self::TABLE_CONTINUES_IN . $nextPart . "\n");
        }

        protected static function isTimeUp()
        {
            global $startTimer, $safeTimeLimit;

            return time() - $startTimer >= $safeTimeLimit;
        }
    }
endif;
