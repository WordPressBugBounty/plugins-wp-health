<?php

if (!class_exists('UmbrellaStepRequestContext', false)):
    class UmbrellaStepRequestContext
    {
        /**
         * @param mixed $requestId
         * @return bool
         */
        public static function isValidRequestId($requestId)
        {
            return is_string($requestId) && preg_match('/^[A-Za-z0-9_-]{1,128}$/D', $requestId) === 1;
        }

        /**
         * @param mixed $value
         * @return bool
         */
        public static function isValidStepValue($value)
        {
            return is_string($value) && preg_match('/^[A-Za-z0-9_-]{1,64}$/D', $value) === 1;
        }

        /**
         * @param mixed $encoded
         * @param string $moduleDirectory
         * @return string[]
         */
        public static function allowedRoots($encoded, $moduleDirectory)
        {
            $decoded = is_string($encoded) ? json_decode((string) base64_decode($encoded, true), true) : null;
            $roots = is_array($decoded) ? array_values(array_filter($decoded, 'is_string')) : [];

            return $roots === [] ? [$moduleDirectory] : $roots;
        }

        /**
         * @param array $request
         * @param string[] $allowedRoots
         * @return bool
         */
        public static function isAllowedBaseDirectory($request, $allowedRoots)
        {
            if (!array_key_exists('base_directory', $request)) {
                return true;
            }

            $requested = is_string($request['base_directory']) ? realpath($request['base_directory']) : false;

            if ($requested === false || !is_dir($requested)) {
                return false;
            }

            foreach ($allowedRoots as $root) {
                $resolved = realpath($root);

                if ($resolved !== false && rtrim($resolved, DIRECTORY_SEPARATOR) === rtrim($requested, DIRECTORY_SEPARATOR)) {
                    return true;
                }
            }

            return false;
        }

        /**
         * @param mixed $limits
         * @return array
         */
        public static function lineLimits($limits)
        {
            if (!is_array($limits)) {
                return [];
            }

            $sanitized = [];

            foreach ($limits as $table => $limit) {
                if (is_int($limit) || (is_string($limit) && ctype_digit($limit))) {
                    $sanitized[$table] = max(0, (int) $limit);
                }
            }

            return $sanitized;
        }

        /**
         * @param array $request
         * @param array $positions
         * @param array $settings
         * @return UmbrellaContext
         */
        public static function build($request, $positions = [], $settings = [])
        {
            $request = array_merge($request, $settings);

            if (!isset($request['request_id']) || !self::isValidRequestId($request['request_id'])) {
                throw new InvalidArgumentException('Invalid request id');
            }

            return new UmbrellaContext([
                'action' => 'step',
                'requestId' => $request['request_id'],
                'baseDirectory' => isset($request['base_directory']) ? $request['base_directory'] : dirname(__FILE__),
                'tables' => isset($request['tables']) ? $request['tables'] : [],
                'database_prefix' => $request['database_prefix'],
                'incremental_date' => isset($request['incremental_date']) ? $request['incremental_date'] : null,
                'fileCursor' => isset($positions['fileCursor']) ? $positions['fileCursor'] : 1,
                'databaseDumpCursor' => isset($positions['databaseDumpCursor']) ? $positions['databaseDumpCursor'] : 0,
                'databaseCursor' => 0,
                'scanCursor' => 0,
                'scanDirectoryCursor' => isset($positions['scanDirectoryCursor']) ? $positions['scanDirectoryCursor'] : 0,
                'checkupDirectoriesCursor' => isset($positions['checkupDirectoriesCursor']) ? $positions['checkupDirectoriesCursor'] : 0,
                'last_processed_filename' => isset($positions['last_processed_filename']) ? $positions['last_processed_filename'] : '',
                'checkupDirectories' => isset($request['checkupDirectories']) ? $request['checkupDirectories'] : [],
                // Read at the top level by the context once the option below is
                // not empty; without it the merge fails on PHP 8.
                'excluded_extension' => isset($request['excluded_extension']) ? $request['excluded_extension'] : [],
                'options' => [
                    'file_size_limit' => isset($request['file_size_limit']) ? $request['file_size_limit'] : null,
                    'excluded_files' => isset($request['excluded_files']) ? $request['excluded_files'] : [],
                    'excluded_directories' => isset($request['excluded_directories']) ? $request['excluded_directories'] : [],
                    'excluded_extension' => isset($request['excluded_extension']) ? $request['excluded_extension'] : [],
                    'max_mo_per_file' => isset($request['max_mo_per_file']) ? $request['max_mo_per_file'] : 50,
                    'is_sql_partitioned' => isset($request['is_sql_partitioned']) ? $request['is_sql_partitioned'] : false,
                ],
                'fileSizeLimits' => isset($request['file_size_limits']) ? $request['file_size_limits'] : ['*' => UmbrellaContext::DEFAULT_FILE_SIZE_LIMIT],
                'ack' => isset($request['ack']) ? $request['ack'] : '',
                'interval_between_batch' => isset($request['interval_between_batch']) ? $request['interval_between_batch'] : 0,
                'maximum_lines_by_table_by_batch' => isset($request['maximum_lines_by_table_by_batch']) ? self::lineLimits($request['maximum_lines_by_table_by_batch']) : [],
            ]);
        }
    }
endif;
