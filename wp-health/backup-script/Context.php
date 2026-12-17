<?php

if (!class_exists('UmbrellaContext', false)):
    class UmbrellaContext
    {
        const SUFFIX = 'umb_database';

        const CHECKSUM_SUFFIX = 'umb_checksum';

        // Only the exact names the restore-v5 runner creates, at any depth so a site in a
        // subdirectory is covered: a customer folder such as uploads/umb_staging-2024 is kept.
        const RESTORE_V5_DIRECTORIES = '#[\\\\/](umb_(runtime|staging|rollback)-[0-9a-f]{32}|(wp-content|app)[\\\\/]wp-umbrella-runner)([\\\\/]|$)#';

        const DEFAULT_EXTENSION_EXCLUDED = [
            'gz',
            'zip',
            'tar',
            'tar.gz',
            'tar.bz2',
            'tar.xz',
            'rar',
            '7z',
            'tgz',
            'tbz2',
            'tbz',
            'wpress',
            'raw',
            'bak',
            'tmp',
            'log',
            'mmdb',
            'mdb',
            'daf',
        ];

        const DEFAULT_DIRECTORY_EXCLUDED = [
            DIRECTORY_SEPARATOR . '.git',
            DIRECTORY_SEPARATOR . '.opcache',
            '^' . DIRECTORY_SEPARATOR . 'logs',
            DIRECTORY_SEPARATOR . 'cgi-bin',
            DIRECTORY_SEPARATOR . '.quarantine',
            DIRECTORY_SEPARATOR . '.duplicacy',
            DIRECTORY_SEPARATOR . '.tmb',
            DIRECTORY_SEPARATOR . '.wp-cli',
            '^' . DIRECTORY_SEPARATOR . 'php_errorlog',
            '^' . DIRECTORY_SEPARATOR . 'cache',
            '^' . DIRECTORY_SEPARATOR . '_cache',
            '^' . DIRECTORY_SEPARATOR . 'lscache',
            '^' . DIRECTORY_SEPARATOR . 'rb-plugins',
            DIRECTORY_SEPARATOR . 'wp-content' . DIRECTORY_SEPARATOR . 'cache',
            DIRECTORY_SEPARATOR . 'wp-content' . DIRECTORY_SEPARATOR . 'litespeed', // Take care of this one
            DIRECTORY_SEPARATOR . 'wp-content' . DIRECTORY_SEPARATOR . 'litespeed-cache', // From website with ~20Go of cache
            DIRECTORY_SEPARATOR . 'wp-content' . DIRECTORY_SEPARATOR . 'upgrade',
            DIRECTORY_SEPARATOR . 'wp-content' . DIRECTORY_SEPARATOR . 'upgrade-temp-backup',
            DIRECTORY_SEPARATOR . 'wp-content' . DIRECTORY_SEPARATOR . 'updraft',
            DIRECTORY_SEPARATOR . 'wp-content' . DIRECTORY_SEPARATOR . 'ai1wm-backups',
            DIRECTORY_SEPARATOR . 'wp-content' . DIRECTORY_SEPARATOR . 'aiowps_backups',
            DIRECTORY_SEPARATOR . 'wp-content' . DIRECTORY_SEPARATOR . 'wpvividbackup',
            DIRECTORY_SEPARATOR . 'wp-content' . DIRECTORY_SEPARATOR . 'error_log',
            DIRECTORY_SEPARATOR . 'wp-content' . DIRECTORY_SEPARATOR . 'et-cache',
            DIRECTORY_SEPARATOR . 'wp-content' . DIRECTORY_SEPARATOR . 'nginx_cache',
            DIRECTORY_SEPARATOR . 'wp-content' . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'wpdm-cache',
            DIRECTORY_SEPARATOR . 'wp-content' . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'nitropack-logs',
            DIRECTORY_SEPARATOR . 'wp-content' . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'ShortpixelBackups',
            DIRECTORY_SEPARATOR . 'wp-content' . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'et_temp',
            DIRECTORY_SEPARATOR . 'wp-content' . DIRECTORY_SEPARATOR . 'instawpbackups',
            DIRECTORY_SEPARATOR . 'wp-content' . DIRECTORY_SEPARATOR . 'wphb-cache',
            DIRECTORY_SEPARATOR . 'wp-content' . DIRECTORY_SEPARATOR . 'backups',
            DIRECTORY_SEPARATOR . 'wp-content' . DIRECTORY_SEPARATOR . 'backup',
            DIRECTORY_SEPARATOR . 'wp-content' . DIRECTORY_SEPARATOR . 'nfwlog',
            DIRECTORY_SEPARATOR . 'wp-content' . DIRECTORY_SEPARATOR . 'cache' . DIRECTORY_SEPARATOR . 'flying-press',
            DIRECTORY_SEPARATOR . 'wp-content' . DIRECTORY_SEPARATOR . 'wflogs',
            DIRECTORY_SEPARATOR . 'wp-content' . DIRECTORY_SEPARATOR . 'webtoffee_iew_log',
            DIRECTORY_SEPARATOR . 'wp-content' . DIRECTORY_SEPARATOR . 'umbrella-upgrade-temp-backup',
            DIRECTORY_SEPARATOR . 'wp-content' . DIRECTORY_SEPARATOR . 'boost-cache' . DIRECTORY_SEPARATOR . 'cache',
            DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'cache' . DIRECTORY_SEPARATOR . 'supercache',
            DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'cache',
            DIRECTORY_SEPARATOR . 'umb_checksum',
            DIRECTORY_SEPARATOR . 'umb_database',
            DIRECTORY_SEPARATOR . 'umb_runtime-*',
            DIRECTORY_SEPARATOR . 'umb_staging-*',
            DIRECTORY_SEPARATOR . 'umb_rollback-*',
            DIRECTORY_SEPARATOR . 'wp-umbrella-runner',
            DIRECTORY_SEPARATOR . '.well-known',
            DIRECTORY_SEPARATOR . 'wp-snapshots',
            DIRECTORY_SEPARATOR . 'wp-content' . DIRECTORY_SEPARATOR . 'wpvivid_uploads',
            DIRECTORY_SEPARATOR . 'wp-content' . DIRECTORY_SEPARATOR . 'wpvivid_staging',
            DIRECTORY_SEPARATOR . 'wp-content' . DIRECTORY_SEPARATOR . 'wpvivid_dashboard_cache',
            DIRECTORY_SEPARATOR . 'wp-content' . DIRECTORY_SEPARATOR . 'wpvivid_image_optimization',
            DIRECTORY_SEPARATOR . 'wp-content' . DIRECTORY_SEPARATOR . 'backups-dup-pro',
            DIRECTORY_SEPARATOR . 'wp-content' . DIRECTORY_SEPARATOR . 'backups-dup-lite',
            DIRECTORY_SEPARATOR . 'wp-content' . DIRECTORY_SEPARATOR . 'infinitewp',
            DIRECTORY_SEPARATOR . 'wp-content' . DIRECTORY_SEPARATOR . 'ewww',
            DIRECTORY_SEPARATOR . 'wp-content' . DIRECTORY_SEPARATOR . 'smush-webp',
            DIRECTORY_SEPARATOR . 'wp-content' . DIRECTORY_SEPARATOR . 'maintenance',
            DIRECTORY_SEPARATOR . 'wp-content' . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'backupbuddy_backups',
            DIRECTORY_SEPARATOR . 'wp-content' . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'pb_backupbuddy',
            DIRECTORY_SEPARATOR . 'wp-content' . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'backwpup',
            DIRECTORY_SEPARATOR . 'wp-content' . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'mainwp',
            DIRECTORY_SEPARATOR . 'wp-content' . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'wc-logs',
            DIRECTORY_SEPARATOR . 'wp-content' . DIRECTORY_SEPARATOR . 'plugins' . DIRECTORY_SEPARATOR . 'akeebabackupwp' . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'backups',
        ];

        const DEFAULT_EXCLUDE_FILES = [
            '.',
            '..',
            '.DS_Store',
            'cloner.php',
            'cloner_error_log',
            'cloner_error_log.php',
            'restore_error_log',
            'restore_error_log.php',
            'error_log',
            // Root-anchored: the restore script holds the destination's database
            // password in clear, and a backup running while a restoration is
            // deployed would carry it into the archive. The anchor keeps a
            // customer's own restore.php, wherever it lives, in their backup.
            '^restore.php',
            '^restore_attempts',
            '^restore_failed',
            '^cloner_attempts',
        ];

        const DEFAULT_FILE_SIZE_LIMIT = 500 * 1024 * 1024; // 500 Mo

        protected $baseDirectory;

        protected $tables;

        protected $databasePrefix;

        protected $incrementalDate;

        protected $options;

        protected $requestId;

        protected $fileCursor;

        protected $checkupDirectoriesCursor;

        protected $databaseDumpCursor;

        protected $databaseCursor;

        protected $scanCursor;

        protected $scanDirectoryCursor;

        protected $internalRequest;

        protected $retryFromWebsocketServer;

        protected $rootDirectory;

        protected $checksumDirectory;

        protected $scratchToken;

        protected $checkupDirectories;

        protected $signedUrl;

        protected $fileSizeLimits;

        protected $ack;

        protected $action;

        protected $lastProcessedFilename;

        protected $intervalBetweenBatch;

        protected $maximumLinesByTableByBatch;

        public function __construct($params)
        {
            $this->action = $params['action'] ?? '';
            $this->baseDirectory = rtrim($params['baseDirectory'], DIRECTORY_SEPARATOR);
            $this->tables = $params['tables'] ?? [];
            $this->databasePrefix = $params['database_prefix'] ?? '';
            $this->incrementalDate = isset($params['incremental_date']) ? strtotime($params['incremental_date']) : null;
            $this->options = [
                'file_size_limit' => $params['options']['file_size_limit'] ?? self::DEFAULT_FILE_SIZE_LIMIT,
                'excluded_extension' => $params['options']['excluded_extension'] ? array_merge(self::DEFAULT_EXTENSION_EXCLUDED, $params['excluded_extension']) : self::DEFAULT_EXTENSION_EXCLUDED,
                'excluded_directories' => [],
                'excluded_files' => [],
                'max_mo_per_file' => $params['options']['max_mo_per_file'] ?? 50,
                'is_sql_partitioned' => $params['options']['is_sql_partitioned'] ?? false,
            ];
            $this->requestId = $params['requestId'];
            $this->fileCursor = $params['fileCursor'];
            $this->checkupDirectoriesCursor = $params['checkupDirectoriesCursor'];
            $this->databaseDumpCursor = $params['databaseDumpCursor'];
            $this->databaseCursor = $params['databaseCursor'];
            $this->scanCursor = $params['scanCursor'];
            $this->scanDirectoryCursor = $params['scanDirectoryCursor'];
            $this->internalRequest = false; //legacy
            $this->retryFromWebsocketServer = $params['retryFromWebsocketServer'] ?? false;
            $this->checkupDirectories = $params['checkupDirectories'] ?? [];
            $this->fileSizeLimits = $params['fileSizeLimits'] ?? ['*' => self::DEFAULT_FILE_SIZE_LIMIT];
            $this->ack = $params['ack'] ?? '';
            $this->lastProcessedFilename = isset($params['last_processed_filename']) ? $params['last_processed_filename'] : '';
            $this->intervalBetweenBatch = $params['interval_between_batch'] ?? 0;
            $this->maximumLinesByTableByBatch = $params['maximum_lines_by_table_by_batch'] ?? [];

            $this->scratchToken = $this->buildScratchToken();

            $this->setExcludedFiles($params);
            $this->setExcludedDirectories($params);
            $this->setupRootDirectory();
            $this->setupChecksumDirectory();
            $this->excludeScratchDirectories();
        }

        protected function buildScratchToken()
        {
            $seed = defined('UMBRELLA_BACKUP_KEY') ? UMBRELLA_BACKUP_KEY : '';
            $token = substr(hash('sha256', $seed . '|' . $this->requestId), 0, 16);

            if (class_exists('UmbrellaErrorHandler', false)) {
                UmbrellaErrorHandler::redact((string) $this->requestId);
                UmbrellaErrorHandler::redact($token);
            }

            return $token;
        }

        protected function scratchDirectoryName($suffix)
        {
            return $suffix . '-' . $this->scratchToken;
        }

        protected function excludeScratchDirectories()
        {
            $this->addExcludedDirectory(DIRECTORY_SEPARATOR . $this->scratchDirectoryName(self::SUFFIX));
            $this->addExcludedDirectory(DIRECTORY_SEPARATOR . $this->scratchDirectoryName(self::CHECKSUM_SUFFIX));

            // Any suffixed working directory, not only this run's: a restore or a
            // previous backup that died before cleanup leaves one behind, and its
            // dumps must never travel into the next backup.
            $this->addExcludedDirectory(DIRECTORY_SEPARATOR . self::SUFFIX . '-*');
            $this->addExcludedDirectory(DIRECTORY_SEPARATOR . self::CHECKSUM_SUFFIX . '-*');
            $this->addExcludedDirectory(self::RESTORE_V5_DIRECTORIES);
        }

        public function getAction()
        {
            return $this->action;
        }

        public function getLastProcessedFilename()
        {
            return $this->lastProcessedFilename;
        }

        public function setLastProcessedFilename($filename)
        {
            $this->lastProcessedFilename = $filename;
            return $this;
        }

        public function setExcludedFiles($params)
        {
            $excludedFiles = $params['options']['excluded_files'] ? array_merge(self::DEFAULT_EXCLUDE_FILES, $params['options']['excluded_files']) : self::DEFAULT_EXCLUDE_FILES;

            $excludedFiles[] = sprintf('%s-dictionary.php', $this->requestId);
            $excludedFiles[] = sprintf('%s-directory-dictionary.php', $this->requestId);
            $this->options['excluded_files'] = $excludedFiles;
            return $this;
        }

        public function setExcludedDirectories($params)
        {
            $excludedDirectories = $params['options']['excluded_directories'] ? array_merge(self::DEFAULT_DIRECTORY_EXCLUDED, $params['options']['excluded_directories']) : self::DEFAULT_DIRECTORY_EXCLUDED;

            // Add the same directories with a leading slash
            $excludedDirectories = array_reduce($excludedDirectories, function ($carry, $item) {
                if ($item[0] !== DIRECTORY_SEPARATOR) {
                    $carry[] = DIRECTORY_SEPARATOR . $item;
                } else {
                    $carry[] = substr($item, 1);
                }
                $carry[] = $item;

                return $carry;
            }, []);

            $this->options['excluded_directories'] = $excludedDirectories;
            return $this;
        }

        public function addExcludedDirectory($directory)
        {
            $this->options['excluded_directories'][] = $directory;
            return $this;
        }

        public function getFileSizeLimits()
        {
            return $this->fileSizeLimits;
        }

        public function getInternalRequest()
        {
            return $this->internalRequest;
        }

        public function getFileCursor()
        {
            return $this->fileCursor;
        }

        public function getCheckupDirectoriesCursor()
        {
            return $this->checkupDirectoriesCursor;
        }

        public function getCheckupDirectories()
        {
            return $this->checkupDirectories;
        }

        /**
         * Used for files
         */
        public function getScanCursor()
        {
            return $this->scanCursor;
        }

        /**
         * Used for directories
         */
        public function getScanDirectoryCursor()
        {
            return $this->scanDirectoryCursor;
        }

        public function hasFileBatchNotStarted()
        {
            return $this->hasFileSendFileNotStarted() && $this->scanCursor === 0;
        }

        public function hasScanDictionaryFilesBatchNotStarted()
        {
            return $this->scanCursor === 0;
        }

        public function hasFileSendFileNotStarted()
        {
            return $this->fileCursor === 1;
        }

        public function getDatabaseCursor()
        {
            return $this->databaseCursor;
        }

        public function getDatabaseDumpCursor()
        {
            return $this->databaseDumpCursor;
        }

        public function getBaseDirectory()
        {
            if (empty($this->baseDirectory)) {
                return DIRECTORY_SEPARATOR;
            }

            return $this->baseDirectory;
        }

        public function getTables()
        {
            return $this->tables;
        }

        public function getRequestId()
        {
            return $this->requestId;
        }

        public function getRetryFromWebsocketServer()
        {
            return $this->retryFromWebsocketServer ? 1 : 0;
        }

        public function getFilesExcluded()
        {
            return $this->options['excluded_files'];
        }

        public function getDirectoriesExcluded()
        {
            return $this->options['excluded_directories'];
        }

        public function getExtensionExcluded()
        {
            return $this->options['excluded_extension'];
        }

        public function getFileSizeLimit()
        {
            return $this->options['file_size_limit'];
        }

        /**
         * Resolve the size limit for a given file path, using the per-extension map first
         * then falling back to "*" and finally to the singular file_size_limit option.
         *
         * @param string $filePath
         * @return int
         */
        public function getFileSizeLimitForPath($filePath)
        {
            $extension = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
            $limits = $this->fileSizeLimits;

            if (is_array($limits)) {
                if ($extension !== '' && array_key_exists($extension, $limits)) {
                    return (int) $limits[$extension];
                }
                if (array_key_exists('*', $limits)) {
                    return (int) $limits['*'];
                }
            }

            return (int) $this->getFileSizeLimit();
        }

        public function getMaxMoPerFile()
        {
            return $this->options['max_mo_per_file'];
        }

        public function getIsSqlPartitioned()
        {
            return $this->options['is_sql_partitioned'];
        }

        public function getDatabasePrefix()
        {
            return $this->databasePrefix;
        }

        public function getRootDatabaseBackupDirectory()
        {
            return $this->rootDirectory;
        }

        public function getChecksumDirectory()
        {
            return $this->checksumDirectory;
        }

        protected function testDirectoryCreation($directory, $filename)
        {
            if (!file_exists($directory) && !@mkdir($directory, 0777, true)) {
                return [
                    'code' => 'directory_creation_error',
                    'directory' => $directory
                ];
            }

            $filePath = $directory . DIRECTORY_SEPARATOR . $filename;
            if (!file_exists($filePath)) {
                $result = @file_put_contents($filePath, 'X');
                if ($result === false) {
                    return [
                        'code' => 'file_creation_error',
                        'directory' => $filePath
                    ];
                }
            }

            @unlink($filePath);

            return [
                'code' => 'success',
                'directory' => $directory
            ];
        }

        public function setupChecksumDirectory()
        {
            $this->checksumDirectory = $this->setupScratchDirectory(self::CHECKSUM_SUFFIX);
        }

        public function setupRootDirectory()
        {
            $this->rootDirectory = $this->setupScratchDirectory(self::SUFFIX);
        }

        protected function setupScratchDirectory($suffix)
        {
            $name = $this->scratchDirectoryName($suffix);
            $directory = $this->baseDirectory . DIRECTORY_SEPARATOR . $name;
            $filenameTest = 'test.txt';

            try {
                $response = $this->testDirectoryCreation($directory, $filenameTest);
                if ($response['code'] === 'success') {
                    return $directory;
                }
            } catch (Exception $e) {
                if (file_exists($directory . DIRECTORY_SEPARATOR . $filenameTest)) {
                    @unlink($directory . DIRECTORY_SEPARATOR . $filenameTest);
                }
            }

            // The base directory is not writable (e.g. Pantheon read-only codebase):
            // fall back next to the module, which lives in a writable path.
            return __DIR__ . DIRECTORY_SEPARATOR . $name;
        }

        /**
         * Relative path a streamed file is reported under to the mirror.
         * Scratch directories live under their own local name; their files keep
         * their logical root-level path so the mirror layout stays unchanged.
         */
        public function getStreamRelativePath($filePath)
        {
            $scratchDirectories = [
                self::SUFFIX => $this->rootDirectory,
                self::CHECKSUM_SUFFIX => $this->checksumDirectory,
            ];

            foreach ($scratchDirectories as $suffix => $directory) {
                if (!$directory) {
                    continue;
                }

                if (strpos($filePath, $directory . DIRECTORY_SEPARATOR) === 0) {
                    return $suffix . DIRECTORY_SEPARATOR . substr($filePath, strlen($directory) + 1);
                }
            }

            return ltrim(substr($filePath, strlen($this->baseDirectory)), DIRECTORY_SEPARATOR);
        }

        public function createBackupDirectoryIfNotExists()
        {
            $this->createDirectoryIfNotExists($this->getRootDatabaseBackupDirectory());
        }

        public function createChecksumDirectoryIfNotExists()
        {
            $this->createDirectoryIfNotExists($this->getChecksumDirectory());
        }

        protected function createDirectoryIfNotExists($directory)
        {
            if (!file_exists($directory)) {
                if (!@mkdir($directory, 0755, true)) {
                    $error = error_get_last();
                    throw new \UmbrellaException(
                        sprintf('Cannot create directory: %s (php error: %s)', $directory, $error['message'] ?? 'none'),
                        'cannot_create_directory'
                    );
                }
            }

            // Write .htaccess with deny all
            $htaccess = $directory . DIRECTORY_SEPARATOR . '.htaccess';
            if (!file_exists($htaccess)) {
                @file_put_contents($htaccess, $this->getDenyAllRules());
            }

            // Write index.php
            $index = $directory . DIRECTORY_SEPARATOR . 'index.php';
            if (!file_exists($index)) {
                @file_put_contents($index, '<?php // Silence is golden');
            }

            // Write web.config for IIS
            $webConfig = $directory . DIRECTORY_SEPARATOR . 'web.config';
            if (!file_exists($webConfig)) {
                @file_put_contents(
                    $webConfig,
                    '<configuration><system.webServer><authorization><deny users="*" /></authorization></system.webServer></configuration>'
                );
            }
        }

        protected function getDenyAllRules()
        {
            return implode("\n", [
                '<IfModule mod_authz_core.c>',
                'Require all denied',
                '</IfModule>',
                '<IfModule !mod_authz_core.c>',
                'Order allow,deny',
                'Deny from all',
                '</IfModule>',
                '<IfModule mod_rewrite.c>',
                'RewriteEngine On',
                'RewriteRule .* - [F,L]',
                '</IfModule>',
            ]) . "\n";
        }

        public function getDictionaryPath()
        {
            return  sprintf('%s' . DIRECTORY_SEPARATOR . '%s-dictionary.php', $this->getBaseDirectory(), $this->getRequestId());
        }

        public function getDirectoryDictionaryPath()
        {
            return  sprintf('%s' . DIRECTORY_SEPARATOR . '%s-directories-checksum-dictionary.php', $this->getChecksumDirectory(), $this->getRequestId());
        }

        public function getIncrementalDate()
        {
            return $this->incrementalDate;
        }

        public function getAck()
        {
            return $this->ack;
        }

        public function getIntervalBetweenBatch()
        {
            return $this->intervalBetweenBatch;
        }

        public function getMaximumLinesByTableByBatch()
        {
            return $this->maximumLinesByTableByBatch;
        }
    }
endif;
