<?php 

if (!class_exists('UmbrellaRestoreV5RunnerFailure', false)):
    class UmbrellaRestoreV5RunnerFailure extends Exception
    {
        protected $failureCode;
        protected $failureData;

        /**
         * @param string $failureCode
         * @param array $data
         */
        public function __construct($failureCode, array $data = [])
        {
            parent::__construct('');

            $this->failureCode = $failureCode;
            $this->failureData = $data;
        }

        /**
         * @return string
         */
        public function failureCode()
        {
            return $this->failureCode;
        }

        /**
         * @return array
         */
        public function failureData()
        {
            return $this->failureData;
        }
    }
endif;

if (!class_exists('UmbrellaRestoreV5ActionResult', false)):
    final class UmbrellaRestoreV5ActionResult
    {
        protected $ok;
        protected $done;
        protected $code;
        protected $data;
        protected $cursor;

        /**
         * @param bool $ok
         * @param bool $done
         * @param string|null $code
         * @param array $data
         * @param array|null $cursor
         */
        private function __construct($ok, $done, $code, array $data, ?array $cursor = null)
        {
            $this->ok = $ok;
            $this->done = $done;
            $this->code = $code;
            $this->data = $data;
            $this->cursor = $cursor;
        }

        /**
         * @param array $data
         * @param bool $done
         * @param array|null $cursor
         * @return UmbrellaRestoreV5ActionResult
         */
        public static function ok(array $data = [], $done = true, ?array $cursor = null)
        {
            return new self(true, (bool) $done, null, $data, $cursor);
        }

        /**
         * @param string $code
         * @param array $data Only for FILES_MISMATCH and DB_ROWS_MISMATCH
         * @return UmbrellaRestoreV5ActionResult
         */
        public static function fail($code, array $data = [])
        {
            return new self(false, true, $code, $data);
        }

        /**
         * @return bool
         */
        public function isOk()
        {
            return $this->ok;
        }

        /**
         * @return bool
         */
        public function isDone()
        {
            return $this->done;
        }

        /**
         * @return string|null
         */
        public function code()
        {
            return $this->code;
        }

        /**
         * @return array
         */
        public function data()
        {
            return $this->data;
        }

        /**
         * @return array|null
         */
        public function cursor()
        {
            return $this->cursor;
        }
    }
endif;

if (!interface_exists('UmbrellaRestoreV5Journal', false)):
    interface UmbrellaRestoreV5Journal
    {
        /**
         * @param string $key Dotted key, such as "files.cursor" or "files.entries.12"
         * @param mixed $default
         * @return mixed
         */
        public function get($key, $default = null);

        /**
         * @param string $key
         * @param mixed $value
         */
        public function set($key, $value);

        /**
         * @param string $key
         */
        public function remove($key);

        /**
         * Writes the modified pages, then state.json, each through a temporary file and a rename.
         */
        public function save();
    }
endif;

if (!interface_exists('UmbrellaRestoreV5RunContext', false)):
    interface UmbrellaRestoreV5RunContext
    {
        /**
         * @return string
         */
        public function siteRoot();

        /**
         * @return string
         */
        public function runtimeDir();

        /**
         * @return string
         */
        public function stagingDir();

        /**
         * @return string
         */
        public function rollbackDir();

        /**
         * @return string
         */
        public function token();

        /**
         * @return string|null
         */
        public function runId();

        /**
         * @return string|null
         */
        public function mode();

        /**
         * @return array
         */
        public function scope();

        /**
         * @return UmbrellaRestoreV5Journal
         */
        public function journal();

        /**
         * @param array|null $bodyDatabase
         * @return mysqli
         */
        public function database(?array $bodyDatabase = null);

        /**
         * @param string|null $bodyPrefix
         * @return string
         */
        public function tablePrefix($bodyPrefix = null);

        /**
         * @return float
         */
        public function deadline();

        /**
         * @return int
         */
        public function now();

        /**
         * @return string
         */
        public function entryPoint();

        /**
         * @return array
         */
        public function allowedMirrors();
    }
endif;

if (!interface_exists('UmbrellaRestoreV5RunnerAction', false)):
    interface UmbrellaRestoreV5RunnerAction
    {
        /**
         * @param UmbrellaRestoreV5RunContext $context
         * @param array $body
         * @return UmbrellaRestoreV5ActionResult
         */
        public function handle(UmbrellaRestoreV5RunContext $context, array $body);
    }
endif;

if (!interface_exists('UmbrellaRestoreV5PathGuard', false)):
    interface UmbrellaRestoreV5PathGuard
    {
        /**
         * @param string $relativePath
         * @return string Absolute path under the site root
         * @throws UmbrellaRestoreV5RunnerFailure When the path leaves the site root
         */
        public function resolveTarget($relativePath);

        /**
         * @param string $root
         * @param string $absolutePath
         * @throws UmbrellaRestoreV5RunnerFailure When a component after $root is a link
         */
        public function assertNoSymlinkBetween($root, $absolutePath);
    }
endif;

if (!interface_exists('UmbrellaRestoreV5DatabaseCommitter', false)):
    interface UmbrellaRestoreV5DatabaseCommitter
    {
        /**
         * @param UmbrellaRestoreV5RunContext $context
         * @return int Tables switched so far
         * @throws UmbrellaRestoreV5RunnerFailure
         */
        public function commit(UmbrellaRestoreV5RunContext $context);

        /**
         * @param UmbrellaRestoreV5RunContext $context
         * @return int Tables put back by this call, 0 without a switch
         * @throws UmbrellaRestoreV5RunnerFailure
         */
        public function rollback(UmbrellaRestoreV5RunContext $context);

        /**
         * @param UmbrellaRestoreV5RunContext $context
         * @return array {removedTables: int, freedBytes: int}
         */
        public function discard(UmbrellaRestoreV5RunContext $context);
    }
endif;

if (!class_exists('UmbrellaStepTlsProbe', false)):
    class UmbrellaStepTlsProbe
    {
        const TIMEOUT_SECONDS = 5;
        const CA_BUNDLE_PATH = 'wp-content/plugins/wp-health/certificates/cacert.pem';
        const MAX_ERROR_LENGTH = 300;

        protected $host;
        protected $port;
        protected $caBundle;
        protected $timeout;

        public function __construct($params)
        {
            $this->host = $params['host'];
            $this->port = $params['port'];
            $this->caBundle = isset($params['ca_bundle']) ? $params['ca_bundle'] : null;
            $this->timeout = isset($params['timeout']) ? $params['timeout'] : self::TIMEOUT_SECONDS;
        }

        /**
         * @return array
         */
        public function run()
        {
            $startedAt = microtime(true);
            $result = $this->measure();

            $result['duration_ms'] = (int) round((microtime(true) - $startedAt) * 1000);
            $result['ssl_backend'] = defined('OPENSSL_VERSION_TEXT') ? OPENSSL_VERSION_TEXT : null;

            return $result;
        }

        /**
         * @return array
         */
        protected function measure()
        {
            $error = null;
            $kind = 'bundle_missing';

            if ($this->bundleIsReadable()) {
                $error = $this->handshake($this->caBundle);

                if ($error === null) {
                    return $this->result('verified', 'bundle', null, null);
                }

                $kind = $this->classify($error);
            }

            if ($kind === 'timeout') {
                return $this->result('inconclusive', null, $kind, $error);
            }

            $directError = $this->handshake(null);

            if ($directError === null) {
                return $this->result('verified', 'direct', $kind, $error);
            }

            if ($error === null) {
                $error = $directError;
                $kind = $this->classify($directError);
            }

            if ($kind === 'untrusted_chain' && $this->certificateIsOutOfDate()) {
                $kind = 'expired_certificate';
            }

            return $this->result($kind === 'timeout' ? 'inconclusive' : 'tls_failure', null, $kind, $error);
        }

        /**
         * @return bool
         */
        protected function bundleIsReadable()
        {
            return is_string($this->caBundle) && $this->caBundle !== '' && @is_readable($this->caBundle);
        }

        /**
         * @param string|null $cafile
         * @return string|null The error, null once verified
         */
        protected function handshake($cafile)
        {
            list($stream, $error) = $this->open($this->verifiedOptions($cafile));

            if ($stream !== null) {
                @fclose($stream);
            }

            return $error;
        }

        /**
         * @param string|null $cafile
         * @return array
         */
        public function verifiedOptions($cafile)
        {
            $ssl = [
                'verify_peer' => true,
                'verify_peer_name' => true,
                'allow_self_signed' => false,
                'peer_name' => $this->host,
                'SNI_enabled' => true,
            ];

            if ($cafile !== null) {
                $ssl['cafile'] = $cafile;
            }

            return $ssl;
        }

        /**
         * A verified stream that stays open, null with the error otherwise.
         *
         * @param string|null $cafile
         * @param array $socket
         * @return array [resource|null, string|null]
         */
        public function openVerified($cafile, $socket = [])
        {
            return $this->open($this->verifiedOptions($cafile), $socket);
        }

        /**
         * @param string|null $error
         * @return string
         */
        public function errorKind($error)
        {
            return is_string($error) && $error !== '' ? $this->classify($error) : 'other';
        }

        /**
         * @return string|null
         */
        public function getBundle()
        {
            return $this->bundleIsReadable() ? $this->caBundle : null;
        }

        /**
         * @return bool
         */
        protected function certificateIsOutOfDate()
        {
            if (!function_exists('openssl_x509_parse')) {
                return false;
            }

            list($stream) = $this->open([
                'verify_peer' => false,
                'verify_peer_name' => false,
                'allow_self_signed' => true,
                'peer_name' => $this->host,
                'SNI_enabled' => true,
                'capture_peer_cert' => true,
            ]);

            if ($stream === null) {
                return false;
            }

            $params = stream_context_get_params($stream);
            @fclose($stream);

            if (!isset($params['options']['ssl']['peer_certificate'])) {
                return false;
            }

            $certificate = @openssl_x509_parse($params['options']['ssl']['peer_certificate']);

            if (!is_array($certificate) || !isset($certificate['validFrom_time_t'], $certificate['validTo_time_t'])) {
                return false;
            }

            return time() < $certificate['validFrom_time_t'] || time() > $certificate['validTo_time_t'];
        }

        /**
         * @param array $ssl
         * @param array $socket
         * @return array [resource|null, string|null]
         */
        protected function open($ssl, $socket = [])
        {
            $messages = [];

            set_error_handler(function ($severity, $message) use (&$messages) {
                $messages[] = $message;

                return true;
            });

            try {
                $stream = stream_socket_client(
                    'ssl://' . $this->host . ':' . $this->port,
                    $errno,
                    $errstr,
                    $this->timeout,
                    STREAM_CLIENT_CONNECT,
                    stream_context_create([
                        'ssl' => $ssl,
                        'socket' => array_merge(['bindto' => '0.0.0.0:0'], $socket),
                    ])
                );
            } finally {
                restore_error_handler();
            }

            if (is_resource($stream)) {
                return [$stream, null];
            }

            if (is_string($errstr) && $errstr !== '') {
                $messages[] = $errstr;
            }

            $messages = array_values(array_unique($messages));

            return [null, empty($messages) ? 'connection failed' : implode(' | ', $messages)];
        }

        /**
         * @param string $message
         * @return string
         */
        protected function classify($message)
        {
            $message = strtolower($message);

            $kinds = [
                'hostname_mismatch' => ['did not match expected', 'subjectaltname', 'does not match target host', 'no alternative certificate subject name'],
                'expired_certificate' => ['certificate has expired', 'certificate is not yet valid'],
                'untrusted_chain' => ['certificate verify failed', 'unable to get local issuer certificate', 'self signed certificate', 'self-signed certificate'],
                'timeout' => ['timed out', 'timeout'],
                'handshake' => ['wrong version number', 'unsupported protocol', 'handshake', 'alert'],
                'dns' => ['getaddrinfo', 'could not resolve host', 'name or service not known'],
            ];

            foreach ($kinds as $kind => $needles) {
                foreach ($needles as $needle) {
                    if (strpos($message, $needle) !== false) {
                        return $kind;
                    }
                }
            }

            return 'other';
        }

        /**
         * @param string $verdict
         * @param string|null $verifiedWith
         * @param string|null $kind
         * @param string|null $error
         * @return array
         */
        protected function result($verdict, $verifiedWith, $kind, $error)
        {
            return [
                'verdict' => $verdict,
                'verified_with' => $verifiedWith,
                'error_kind' => $kind,
                'error' => $error === null ? null : substr($error, 0, self::MAX_ERROR_LENGTH),
            ];
        }
    }
endif;

if (!class_exists('UmbrellaRestoreV5ActionRegistry', false)):
    class UmbrellaRestoreV5ActionRegistry
    {
        const GATEWAY = 'gateway';
        const ROOT = 'root';

        const RUN_NONE = 'none';
        const RUN_START = 'start';
        const RUN_REQUIRED = 'run';

        const DOMAIN_RESTORE = 'restore';
        const DOMAIN_UPDATE = 'update';

        /**
         * runtime: whether the request opens a umb_runtime-* directory (its journal and run.lock).
         * Without it, the lock file sits next to the key file of the gateway.
         */
        const DOMAINS = [
            self::DOMAIN_RESTORE => ['runtime' => true],
            self::DOMAIN_UPDATE => ['runtime' => false, 'lock' => 'update.lock', 'busy' => 'UPDATE_BUSY'],
        ];

        /**
         * @param string $action
         * @return array|null class, entries, run (RUN_*), modes, locked (false for ping and preflight), domain
         */
        public static function describe($action)
        {
            $both = [self::GATEWAY, self::ROOT];
            $root = [self::ROOT];
            $all = UmbrellaRestoreV5RunMode::ALL;

            switch ($action) {
                case 'ping':
                    return self::row('UmbrellaRestoreV5PingAction', $both, self::RUN_NONE, [], false);
                case 'preflight':
                    return self::row('UmbrellaRestoreV5PreflightAction', $both, self::RUN_NONE, [], false);
                case 'restore.deposit':
                    return self::row('UmbrellaRestoreV5DepositAction', [self::GATEWAY], self::RUN_NONE, []);
                case 'cleanup':
                    return self::row('UmbrellaRestoreV5CleanupAction', $both, self::RUN_NONE, []);
                case 'restore.start':
                    return self::row('UmbrellaRestoreV5StartAction', $root, self::RUN_START, []);
                case 'restore.status':
                    return self::row('UmbrellaRestoreV5StatusAction', $root, self::RUN_REQUIRED, $all);
                case 'restore.report':
                    return self::row('UmbrellaRestoreV5ReportAction', $root, self::RUN_REQUIRED, $all);
                case 'restore.stream':
                    return self::row('UmbrellaRestoreV5StreamAction', $root, self::RUN_REQUIRED, $all);
                case 'restore.verify_files':
                    return self::row('UmbrellaRestoreV5VerifyFilesAction', $root, self::RUN_REQUIRED, $all);
                case 'restore.import_database':
                    return self::row('UmbrellaRestoreV5ImportDatabaseAction', $root, self::RUN_REQUIRED, $all);
                case 'restore.verify_database':
                    return self::row('UmbrellaRestoreV5VerifyDatabaseAction', $root, self::RUN_REQUIRED, $all);
                case 'restore.commit':
                    return self::row('UmbrellaRestoreV5CommitAction', $root, self::RUN_REQUIRED, [UmbrellaRestoreV5RunMode::REAL]);
                case 'restore.post_commit_check':
                    return self::row('UmbrellaRestoreV5PostCommitCheckAction', $root, self::RUN_REQUIRED, [UmbrellaRestoreV5RunMode::REAL]);
                case 'restore.rollback':
                    return self::row('UmbrellaRestoreV5RollbackAction', $root, self::RUN_REQUIRED, [UmbrellaRestoreV5RunMode::REAL]);
                case 'paper.discard':
                    return self::row('UmbrellaRestoreV5DiscardAction', $root, self::RUN_REQUIRED, [UmbrellaRestoreV5RunMode::PAPER]);
                case 'update.status':
                    return self::row('UmbrellaRestoreV5UpdateStatusAction', [self::GATEWAY], self::RUN_NONE, [], false, self::DOMAIN_UPDATE);
                case 'update.restore_temp_backup':
                    return self::row('UmbrellaRestoreV5UpdateRestoreTempBackupAction', [self::GATEWAY], self::RUN_NONE, [], true, self::DOMAIN_UPDATE);
                case 'update.disable':
                    return self::row('UmbrellaRestoreV5UpdateDisableAction', [self::GATEWAY], self::RUN_NONE, [], true, self::DOMAIN_UPDATE);
                case 'update.enable':
                    return self::row('UmbrellaRestoreV5UpdateEnableAction', [self::GATEWAY], self::RUN_NONE, [], true, self::DOMAIN_UPDATE);
                default:
                    return null;
            }
        }

        /**
         * Each class is named literally so that a track adds its action by adding its file only.
         *
         * @param string $action
         * @return UmbrellaRestoreV5RunnerAction|null Null when the action is unknown or its class is not built
         */
        public static function create($action)
        {
            switch ($action) {
                case 'ping':
                    return class_exists('UmbrellaRestoreV5PingAction', false) ? new UmbrellaRestoreV5PingAction() : null;
                case 'preflight':
                    return class_exists('UmbrellaRestoreV5PreflightAction', false) ? new UmbrellaRestoreV5PreflightAction() : null;
                case 'restore.deposit':
                    return class_exists('UmbrellaRestoreV5DepositAction', false) ? new UmbrellaRestoreV5DepositAction() : null;
                case 'cleanup':
                    return class_exists('UmbrellaRestoreV5CleanupAction', false) ? new UmbrellaRestoreV5CleanupAction() : null;
                case 'restore.start':
                    return class_exists('UmbrellaRestoreV5StartAction', false) ? new UmbrellaRestoreV5StartAction() : null;
                case 'restore.status':
                    return class_exists('UmbrellaRestoreV5StatusAction', false) ? new UmbrellaRestoreV5StatusAction() : null;
                case 'restore.report':
                    return class_exists('UmbrellaRestoreV5ReportAction', false) ? new UmbrellaRestoreV5ReportAction() : null;
                case 'restore.stream':
                    return class_exists('UmbrellaRestoreV5StreamAction', false) ? new UmbrellaRestoreV5StreamAction() : null;
                case 'restore.verify_files':
                    return class_exists('UmbrellaRestoreV5VerifyFilesAction', false) ? new UmbrellaRestoreV5VerifyFilesAction() : null;
                case 'restore.import_database':
                    return class_exists('UmbrellaRestoreV5ImportDatabaseAction', false) ? new UmbrellaRestoreV5ImportDatabaseAction() : null;
                case 'restore.verify_database':
                    return class_exists('UmbrellaRestoreV5VerifyDatabaseAction', false) ? new UmbrellaRestoreV5VerifyDatabaseAction() : null;
                case 'restore.commit':
                    return class_exists('UmbrellaRestoreV5CommitAction', false) ? new UmbrellaRestoreV5CommitAction() : null;
                case 'restore.post_commit_check':
                    return class_exists('UmbrellaRestoreV5PostCommitCheckAction', false) ? new UmbrellaRestoreV5PostCommitCheckAction() : null;
                case 'restore.rollback':
                    return class_exists('UmbrellaRestoreV5RollbackAction', false) ? new UmbrellaRestoreV5RollbackAction() : null;
                case 'paper.discard':
                    return class_exists('UmbrellaRestoreV5DiscardAction', false) ? new UmbrellaRestoreV5DiscardAction() : null;
                case 'update.status':
                    return class_exists('UmbrellaRestoreV5UpdateStatusAction', false) ? new UmbrellaRestoreV5UpdateStatusAction() : null;
                case 'update.restore_temp_backup':
                    return class_exists('UmbrellaRestoreV5UpdateRestoreTempBackupAction', false) ? new UmbrellaRestoreV5UpdateRestoreTempBackupAction() : null;
                case 'update.disable':
                    return class_exists('UmbrellaRestoreV5UpdateDisableAction', false) ? new UmbrellaRestoreV5UpdateDisableAction() : null;
                case 'update.enable':
                    return class_exists('UmbrellaRestoreV5UpdateEnableAction', false) ? new UmbrellaRestoreV5UpdateEnableAction() : null;
                default:
                    return null;
            }
        }

        /**
         * The domain of an action, by its row or, for an unknown name, by restore: an unknown action keeps the
         * answer it had before the domains (NOT_IMPLEMENTED, from a runtime).
         *
         * @param string $action
         * @return array The DOMAINS entry, with its name under "name"
         */
        public static function domainOf($action)
        {
            $row = self::describe($action);
            $name = $row === null ? self::DOMAIN_RESTORE : $row['domain'];

            return ['name' => $name] + self::DOMAINS[$name];
        }

        /**
         * @param string $class
         * @param array $entries
         * @param string $run
         * @param array $modes
         * @param bool $locked
         * @param string $domain
         * @return array
         */
        protected static function row($class, array $entries, $run, array $modes, $locked = true, $domain = self::DOMAIN_RESTORE)
        {
            return ['class' => $class, 'entries' => $entries, 'run' => $run, 'modes' => $modes, 'locked' => $locked, 'domain' => $domain];
        }
    }
endif;

if (!class_exists('UmbrellaRestoreV5Alerts', false)):
    class UmbrellaRestoreV5Alerts
    {
        const MAX_ALERTS = 32;

        /**
         * Keeps the first alert of each kind, 32 at most.
         *
         * @param UmbrellaRestoreV5Journal $journal
         * @param string $kind
         * @param array $facts
         */
        public static function add(UmbrellaRestoreV5Journal $journal, $kind, array $facts)
        {
            $alerts = $journal->get('alerts', []);

            if (!is_array($alerts) || count($alerts) >= self::MAX_ALERTS) {
                return;
            }

            foreach ($alerts as $alert) {
                if (isset($alert['kind']) && $alert['kind'] === $kind) {
                    return;
                }
            }

            $alerts[] = ['kind' => $kind, 'facts' => $facts];
            $journal->set('alerts', $alerts);
        }
    }
endif;

if (!class_exists('UmbrellaRestoreV5Base64', false)):
    class UmbrellaRestoreV5Base64
    {
        const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789+/';

        /**
         * Standard alphabet, padded, in its single canonical spelling.
         *
         * @param string $text
         * @return string|null Null when the text is not canonical base64
         */
        public static function decode($text)
        {
            if (!is_string($text) || strlen($text) % 4 !== 0) {
                return null;
            }

            if (!preg_match('/^[A-Za-z0-9+\/]*={0,2}$/D', $text)) {
                return null;
            }

            $padding = strlen($text) - strlen(rtrim($text, '='));
            $digits = substr($text, 0, strlen($text) - $padding);
            $bytes = '';
            $buffer = 0;
            $bits = 0;

            for ($i = 0, $length = strlen($digits); $i < $length; $i++) {
                $buffer = (($buffer << 6) | strpos(self::ALPHABET, $digits[$i])) & 0xFFFFFF;
                $bits += 6;

                if ($bits >= 8) {
                    $bits -= 8;
                    $bytes .= chr(($buffer >> $bits) & 0xFF);
                }
            }

            if (base64_encode($bytes) !== $text) {
                return null;
            }

            return $bytes;
        }
    }
endif;

if (!class_exists('UmbrellaRestoreV5Canonical', false)):
    class UmbrellaRestoreV5Canonical
    {
        const VERSION = 'wpu-req-v2';

        /**
         * @param string $method
         * @param string $path
         * @param string $rawQuery
         * @param string $xAction
         * @param string $body
         * @param string $timestamp
         * @param string $once
         * @return string
         */
        public static function build($method, $path, $rawQuery, $xAction, $body, $timestamp, $once)
        {
            return implode("\n", [
                self::VERSION,
                strtoupper($method),
                $path,
                self::query($rawQuery),
                $xAction,
                hash('sha256', $body),
                $timestamp,
                $once,
            ]);
        }

        /**
         * Same canonical query as the plugin: split on "&", drop empty segments, split on the first "=",
         * urldecode then rawurlencode both sides, sort by byte order, join with "&".
         *
         * @param string|null $rawQuery
         * @return string
         */
        public static function query($rawQuery)
        {
            if (!is_string($rawQuery) || $rawQuery === '') {
                return '';
            }

            $pairs = [];

            foreach (explode('&', $rawQuery) as $segment) {
                if ($segment === '') {
                    continue;
                }

                $parts = explode('=', $segment, 2);
                $key = rawurlencode(urldecode($parts[0]));
                $value = isset($parts[1]) ? rawurlencode(urldecode($parts[1])) : '';

                $pairs[] = $key . '=' . $value;
            }

            sort($pairs, SORT_STRING);

            return implode('&', $pairs);
        }
    }
endif;

if (!class_exists('UmbrellaRestoreV5DatabaseAccess', false)):
    class UmbrellaRestoreV5DatabaseAccess
    {
        const SOURCE_WP_CONFIG = 'wp-config';
        const SOURCE_BODY = 'body';
        const DEFAULT_CHARSET = 'utf8mb4';
        const ACCESS_DENIED = 1045;
        const REQUIRED_STRINGS = ['host', 'user', 'password', 'db_name'];
        const OPTIONAL_STRINGS = ['charset', 'collate'];

        /**
         * A complete set of wp-config.php literals wins; otherwise the whole set comes from the body member.
         *
         * @param string $siteRoot
         * @param array|null $bodyDatabase The database member of the signed body
         * @return array name, user, password, host, port, socket, ssl, charset, source
         * @throws UmbrellaRestoreV5RunnerFailure DB_CREDENTIALS_REQUIRED
         */
        public static function credentials($siteRoot, ?array $bodyDatabase = null)
        {
            $file = UmbrellaRestoreV5WpConfig::credentials(UmbrellaRestoreV5WpConfig::read($siteRoot));

            if ($file !== null) {
                return self::address($file['host'], null) + $file + [
                    'ssl' => false,
                    'charset' => self::DEFAULT_CHARSET,
                    'source' => self::SOURCE_WP_CONFIG,
                ];
            }

            if ($bodyDatabase === null || !self::validFallback($bodyDatabase)) {
                throw new UmbrellaRestoreV5RunnerFailure('DB_CREDENTIALS_REQUIRED');
            }

            return self::address($bodyDatabase['host'], self::member($bodyDatabase, 'port')) + [
                'name' => $bodyDatabase['db_name'],
                'user' => $bodyDatabase['user'],
                'password' => $bodyDatabase['password'],
                'ssl' => self::member($bodyDatabase, 'is_ssl') === true,
                'charset' => self::member($bodyDatabase, 'charset') === null ? self::DEFAULT_CHARSET : $bodyDatabase['charset'],
                'source' => self::SOURCE_BODY,
            ];
        }

        /**
         * A server that denies a plain login gets the same credentials once more over TLS.
         *
         * @param array $credentials
         * @return mysqli
         * @throws UmbrellaRestoreV5RunnerFailure MYSQLI_MISSING or MYSQL_<errno>
         */
        public static function connect(array $credentials)
        {
            if (!function_exists('mysqli_init')) {
                throw new UmbrellaRestoreV5RunnerFailure('MYSQLI_MISSING');
            }

            mysqli_report(MYSQLI_REPORT_OFF);
            $connection = self::open($credentials, $credentials['ssl']);

            if (!$credentials['ssl'] && $connection->connect_errno === self::ACCESS_DENIED) {
                $connection = self::open($credentials, true);
            }

            if ($connection->connect_errno !== 0) {
                throw new UmbrellaRestoreV5RunnerFailure('MYSQL_' . $connection->connect_errno);
            }

            @$connection->set_charset($credentials['charset']);

            return $connection;
        }

        /**
         * @param string $siteRoot
         * @param string|null $bodyPrefix wpdb_prefix of the body member
         * @return string
         * @throws UmbrellaRestoreV5RunnerFailure DB_CREDENTIALS_REQUIRED
         */
        public static function tablePrefix($siteRoot, $bodyPrefix = null)
        {
            $parsed = UmbrellaRestoreV5WpConfig::read($siteRoot);
            $prefix = $parsed['tablePrefix'] !== null ? $parsed['tablePrefix'] : $bodyPrefix;

            if (!is_string($prefix) || preg_match(UmbrellaRestoreV5TableName::LIVE_PATTERN, $prefix) !== 1) {
                throw new UmbrellaRestoreV5RunnerFailure('DB_CREDENTIALS_REQUIRED');
            }

            return $prefix;
        }

        /**
         * @param mixed $database
         * @return bool
         */
        public static function validFallback($database)
        {
            if (!is_array($database)) {
                return false;
            }

            foreach (self::REQUIRED_STRINGS as $name) {
                if (!isset($database[$name]) || !is_string($database[$name])) {
                    return false;
                }
            }

            foreach (self::OPTIONAL_STRINGS as $name) {
                if (self::member($database, $name) !== null && !is_string($database[$name])) {
                    return false;
                }
            }

            $port = self::member($database, 'port');
            $ssl = self::member($database, 'is_ssl');
            $prefix = self::member($database, 'wpdb_prefix');

            return ($port === null || is_int($port) && $port > 0 && $port <= 65535)
                && ($ssl === null || is_bool($ssl))
                && ($prefix === null || is_string($prefix) && preg_match(UmbrellaRestoreV5TableName::LIVE_PATTERN, $prefix) === 1);
        }

        /**
         * @param array $credentials
         * @param bool $ssl
         * @return mysqli
         */
        protected static function open(array $credentials, $ssl)
        {
            $connection = mysqli_init();
            $flags = $ssl ? MYSQLI_CLIENT_SSL | MYSQLI_CLIENT_SSL_DONT_VERIFY_SERVER_CERT : 0;

            @$connection->real_connect(
                $credentials['host'],
                $credentials['user'],
                $credentials['password'],
                $credentials['name'],
                $credentials['port'],
                $credentials['socket'],
                $flags
            );

            return $connection;
        }

        /**
         * A WordPress DB_HOST is host[:port|:socket].
         *
         * @param string $host
         * @param int|null $port
         * @return array host, port, socket
         */
        protected static function address($host, $port)
        {
            $socket = null;

            if ($port === null && preg_match('/^(.*):(\d+)$/', $host, $parts) === 1) {
                list(, $host, $port) = $parts;
                $port = (int) $port;
            } elseif ($port === null && preg_match('/^(.*):(\/.+)$/', $host, $parts) === 1) {
                list(, $host, $socket) = $parts;
            }

            return ['host' => $host, 'port' => $port, 'socket' => $socket];
        }

        /**
         * @param array $database
         * @param string $name
         * @return mixed
         */
        protected static function member(array $database, $name)
        {
            return array_key_exists($name, $database) ? $database[$name] : null;
        }
    }
endif;

if (!class_exists('UmbrellaRestoreV5Dispatcher', false)):
    class UmbrellaRestoreV5Dispatcher
    {
        const LEASE_SECONDS = 86400;
        const MAX_LIFETIME_SECONDS = 172800;
        const LOCK_FILE = 'run.lock';
        const EMPTY_RUN = ['runId' => null, 'mode' => null, 'startedAt' => null, 'lease' => 0, 'key' => null];

        /**
         * Projections of the journal: without a run they answer null values and write neither the step nor a request.
         */
        const PROJECTIONS = ['restore.status', 'restore.report'];

        /**
         * @var array action name => UmbrellaRestoreV5RunnerAction, from the tests
         */
        protected $overrides;

        /**
         * @param array $overrides
         */
        public function __construct(array $overrides = [])
        {
            $this->overrides = $overrides;
        }

        /**
         * Steps 6 to 14 of the request cycle.
         *
         * @param string $action
         * @param array $body
         * @param UmbrellaRestoreV5RequestContext $context
         * @return UmbrellaRestoreV5ActionResult
         */
        public function dispatch($action, array $body, UmbrellaRestoreV5RequestContext $context)
        {
            $row = UmbrellaRestoreV5ActionRegistry::describe($action);

            if ($row === null) {
                return UmbrellaRestoreV5ActionResult::fail('NOT_IMPLEMENTED');
            }

            if (!in_array($context->entryPoint(), $row['entries'], true)) {
                return UmbrellaRestoreV5ActionResult::fail('ACTION_NOT_AT_ENTRY');
            }

            $handler = isset($this->overrides[$action])
                ? $this->overrides[$action]
                : UmbrellaRestoreV5ActionRegistry::create($action);

            if ($handler === null) {
                return UmbrellaRestoreV5ActionResult::fail('NOT_IMPLEMENTED');
            }

            $domain = UmbrellaRestoreV5ActionRegistry::domainOf($action);

            if (!$domain['runtime']) {
                return $this->runInDomain($domain, $row, $handler, $context, $body);
            }

            if (!$row['locked']) {
                $outcome = $this->run($handler, $context, $body);
                $this->refreshLease($context);

                return $outcome['result'];
            }

            $lock = $this->openLock($context->runtimeDir());

            if ($lock === null) {
                return UmbrellaRestoreV5ActionResult::fail('RUNTIME_UNAVAILABLE');
            }

            if (!flock($lock, LOCK_EX | LOCK_NB)) {
                fclose($lock);

                return UmbrellaRestoreV5ActionResult::fail('RUN_BUSY');
            }

            try {
                return $this->runLocked($action, $row, $handler, $context, $body);
            } finally {
                flock($lock, LOCK_UN);
                fclose($lock);
            }
        }

        /**
         * A domain without runtime has no journal and no lease: its locked actions take the lock file of the domain,
         * next to the key file.
         *
         * @param array $domain
         * @param array $row
         * @param UmbrellaRestoreV5RunnerAction $handler
         * @param UmbrellaRestoreV5RequestContext $context
         * @param array $body
         * @return UmbrellaRestoreV5ActionResult
         */
        protected function runInDomain(array $domain, array $row, $handler, UmbrellaRestoreV5RequestContext $context, array $body)
        {
            if (!$row['locked']) {
                return $this->run($handler, $context, $body)['result'];
            }

            $path = dirname($context->value('keyPath')) . '/' . $domain['lock'];
            $lock = is_link($path) ? false : @fopen($path, 'c');

            if ($lock === false) {
                return UmbrellaRestoreV5ActionResult::fail('RUNTIME_UNAVAILABLE');
            }

            @chmod($path, UmbrellaRestoreV5FileMode::RUNNER_FILE);

            if (!flock($lock, LOCK_EX | LOCK_NB)) {
                fclose($lock);

                return UmbrellaRestoreV5ActionResult::fail($domain['busy']);
            }

            try {
                return $this->run($handler, $context, $body)['result'];
            } finally {
                flock($lock, LOCK_UN);
                fclose($lock);
            }
        }

        /**
         * @param string $action
         * @param array $row
         * @param UmbrellaRestoreV5RunnerAction $handler
         * @param UmbrellaRestoreV5RequestContext $context
         * @param array $body
         * @return UmbrellaRestoreV5ActionResult
         */
        protected function runLocked($action, array $row, $handler, UmbrellaRestoreV5RequestContext $context, array $body)
        {
            $journal = $context->journal();
            self::ensureRun($journal);

            $refused = $this->checkRun($action, $row, $journal, $context);

            if ($refused !== null) {
                return $refused;
            }

            $context->remember('previousLease', $journal->get('run.lease'));

            if (self::movesLease($journal, $context)) {
                $journal->set('run.lease', self::nextLease($journal, $context->now()));
            }

            $outcome = $this->run($handler, $context, $body);
            $result = $outcome['result'];

            if (!$outcome['save']) {
                return $result;
            }

            if ($row['run'] === UmbrellaRestoreV5ActionRegistry::RUN_REQUIRED
                && ($journal->get('run.runId') !== null || !in_array($action, self::PROJECTIONS, true))
            ) {
                if ($result->isOk() && $result->isDone()) {
                    $journal->set('step', $action);
                }

                $journal->set('metrics.phpRequests', (int) $journal->get('metrics.phpRequests', 0) + 1);

                if ($result->isOk() && !$result->isDone()) {
                    $journal->set('metrics.timeCutoffs', (int) $journal->get('metrics.timeCutoffs', 0) + 1);
                }
            }

            if (is_dir($context->runtimeDir())) {
                $journal->save();
            }

            return $result;
        }

        /**
         * @param string $action
         * @param array $row
         * @param UmbrellaRestoreV5Journal $journal
         * @param UmbrellaRestoreV5RequestContext $context
         * @return UmbrellaRestoreV5ActionResult|null
         */
        protected function checkRun($action, array $row, UmbrellaRestoreV5Journal $journal, UmbrellaRestoreV5RequestContext $context)
        {
            if ($action === 'cleanup') {
                $leaseRunning = (int) $journal->get('run.lease', 0) >= $context->now();

                return UmbrellaRestoreV5CommitState::unresolved($journal) && $leaseRunning && !self::isOwnRun($journal, $context)
                    ? UmbrellaRestoreV5ActionResult::fail('RUN_COMMIT_STARTED')
                    : null;
            }

            if ($row['run'] !== UmbrellaRestoreV5ActionRegistry::RUN_REQUIRED) {
                return null;
            }

            $scope = $context->scope();
            $runId = $journal->get('run.runId');

            if (in_array($action, self::PROJECTIONS, true)) {
                return $runId === null || $runId === $scope['runId']
                    ? null
                    : UmbrellaRestoreV5ActionResult::fail('RUN_MISMATCH');
            }

            if ($runId === null
                || $runId !== $scope['runId']
                || $journal->get('start.restorationId') !== $scope['restorationId']
            ) {
                return UmbrellaRestoreV5ActionResult::fail('RUN_MISMATCH');
            }

            if (!in_array($journal->get('run.mode'), $row['modes'], true)) {
                return UmbrellaRestoreV5ActionResult::fail('MODE_REFUSED');
            }

            return null;
        }

        /**
         * @param UmbrellaRestoreV5RunnerAction $handler
         * @param UmbrellaRestoreV5RequestContext $context
         * @param array $body
         * @return array {result, save}
         */
        protected function run($handler, UmbrellaRestoreV5RequestContext $context, array $body)
        {
            try {
                return ['result' => $handler->handle($context, $body), 'save' => true];
            } catch (UmbrellaRestoreV5RunnerFailure $failure) {
                return [
                    'result' => UmbrellaRestoreV5ActionResult::fail($failure->failureCode(), $failure->failureData()),
                    'save' => true,
                ];
            } catch (Throwable $error) {
                return ['result' => UmbrellaRestoreV5ActionResult::fail('ACTION_FAILED'), 'save' => false];
            }
        }

        /**
         * ping and preflight run without the lock; the lease moves only when nobody holds it.
         *
         * @param UmbrellaRestoreV5RequestContext $context
         */
        protected function refreshLease(UmbrellaRestoreV5RequestContext $context)
        {
            if (!is_dir($context->runtimeDir())) {
                return;
            }

            $lock = $this->openLock($context->runtimeDir());

            if ($lock === null) {
                return;
            }

            if (flock($lock, LOCK_EX | LOCK_NB)) {
                $journal = new UmbrellaRestoreV5FileJournal($context->runtimeDir(), $context->option('journalHook'));
                self::ensureRun($journal);

                if (self::movesLease($journal, $context)) {
                    $journal->set('run.lease', self::nextLease($journal, $context->now()));
                    $journal->save();
                }

                flock($lock, LOCK_UN);
            }

            fclose($lock);
        }

        /**
         * @param string $runtimeDir
         * @return resource|null
         */
        protected function openLock($runtimeDir)
        {
            $path = $runtimeDir . '/' . self::LOCK_FILE;
            $lock = @fopen($path, 'c');

            if ($lock === false) {
                return null;
            }

            @chmod($path, UmbrellaRestoreV5FileMode::RUNNER_FILE);

            return $lock;
        }

        /**
         * While a commit is unresolved, only the calls of its own run move the lease, so a run that stopped mid-commit
         * frees the site 24 hours after its last call. The expired lease of a run never moves again.
         *
         * @param UmbrellaRestoreV5Journal $journal
         * @param UmbrellaRestoreV5RequestContext $context
         * @return bool
         */
        protected static function movesLease(UmbrellaRestoreV5Journal $journal, UmbrellaRestoreV5RequestContext $context)
        {
            if ($journal->get('run.runId') !== null && (int) $journal->get('run.lease', 0) < $context->now()) {
                return false;
            }

            return !UmbrellaRestoreV5CommitState::unresolved($journal) || self::isOwnRun($journal, $context);
        }

        /**
         * 24 hours after this call, and never later than 48 hours after the start of the run.
         *
         * @param UmbrellaRestoreV5Journal $journal
         * @param int $now
         * @return int
         */
        protected static function nextLease(UmbrellaRestoreV5Journal $journal, $now)
        {
            $startedAt = $journal->get('run.startedAt');

            return is_int($startedAt)
                ? min($now + self::LEASE_SECONDS, $startedAt + self::MAX_LIFETIME_SECONDS)
                : $now + self::LEASE_SECONDS;
        }

        /**
         * @param UmbrellaRestoreV5Journal $journal
         * @param UmbrellaRestoreV5RequestContext $context
         * @return bool
         */
        public static function isOwnRun(UmbrellaRestoreV5Journal $journal, UmbrellaRestoreV5RequestContext $context)
        {
            $scope = $context->scope();
            $runId = $journal->get('run.runId');

            return $runId !== null && isset($scope['runId']) && $scope['runId'] === $runId;
        }

        /**
         * @param UmbrellaRestoreV5Journal $journal
         */
        protected static function ensureRun(UmbrellaRestoreV5Journal $journal)
        {
            if (!is_array($journal->get('run'))) {
                $journal->set('run', self::EMPTY_RUN);
            }
        }
    }
endif;

if (!class_exists('UmbrellaRestoreV5Entry', false)):
    class UmbrellaRestoreV5Entry
    {
        const VERSION = 'v5-7650239e947b';
        const GATEWAY = 'umbrella-gateway.php';
        const ROOT_PREFIX = UmbrellaRestoreV5RootName::PREFIX;
        const ROOT_PATTERN = UmbrellaRestoreV5RootName::PATTERN;
        const ROOT_BYTES = UmbrellaRestoreV5RootName::BYTES;
        const KEY_PATH = '/wp-umbrella-runner/key.json';
        const NONCE_DIRECTORY = UmbrellaRestoreV5NonceStore::NEXT_TO_KEY;
        const RUNTIME_KEY = UmbrellaRestoreV5RootName::RUNTIME_KEY;
        const RUNTIME_KEY_SOURCE = UmbrellaRestoreV5RootName::RUNTIME_KEY_SOURCE;
        const SODIUM_COMPAT = '/wp-includes/sodium_compat/autoload.php';

        /**
         * @var array Test seams: now, randomBytes, allowedMirrors, actions, sodiumExtension, sodiumCompat,
         *            filesystem (an object with freeBytes($path) and device($path)), depositHook, journalHook
         */
        protected $options;

        /**
         * @param array $options
         */
        public function __construct(array $options = [])
        {
            $this->options = $options;
        }

        /**
         * @param array $request method, path, query, headers (lower case names), body
         * @param string $runnerFile
         * @param string|null $siteRoot Given by the plugin when the runner is embedded
         * @return array {status, headers, body}
         */
        public static function handle(array $request, $runnerFile, $siteRoot = null)
        {
            return (new self())->serve($request, $runnerFile, $siteRoot);
        }

        /**
         * Reads the real request, answers and ends the process.
         *
         * @param string $runnerFile
         */
        public static function main($runnerFile)
        {
            $response = self::handle(self::currentRequest(), $runnerFile);

            http_response_code($response['status']);

            foreach ($response['headers'] as $name => $value) {
                header($name . ': ' . $value);
            }

            echo $response['body'];
            exit;
        }

        /**
         * @param array $request
         * @param string $runnerFile
         * @param string|null $siteRoot
         * @return array {status, headers, body}
         */
        public function serve(array $request, $runnerFile, $siteRoot = null)
        {
            try {
                return $this->answer($request, $runnerFile, $siteRoot);
            } catch (Throwable $error) {
                return UmbrellaRestoreV5Response::refusal();
            }
        }

        /**
         * @param array $request
         * @param string $runnerFile
         * @param string|null $siteRoot
         * @return array
         */
        protected function answer(array $request, $runnerFile, $siteRoot)
        {
            $now = $this->now();
            $role = self::roleOf($runnerFile);

            if ($role === null || !UmbrellaRestoreV5HeaderGate::admits($request, $now)) {
                return UmbrellaRestoreV5Response::refusal();
            }

            $runtimeDir = null;
            $runtimeCreated = false;

            if ($role === UmbrellaRestoreV5ActionRegistry::ROOT) {
                $siteRoot = self::realDirectory($siteRoot === null ? dirname($runnerFile) : $siteRoot);
                $runtimeDir = $siteRoot === null ? null : UmbrellaRestoreV5Runtime::discover($siteRoot);

                if ($runtimeDir === null) {
                    return UmbrellaRestoreV5Response::refusal();
                }

                $keyPath = $runtimeDir . '/' . self::RUNTIME_KEY;
            } else {
                $keyPath = dirname($runnerFile, 3) . self::KEY_PATH;
            }

            $key = UmbrellaRestoreV5KeyFile::read($keyPath);

            if ($key === null || !$this->verifier($runnerFile, $role, $siteRoot)->verify($request, $key, $now)) {
                return UmbrellaRestoreV5Response::refusal();
            }

            $action = $request['headers']['x-action'];
            $nonce = $request['headers']['x-umbrella-nonce'];
            $body = is_object(json_decode($request['body'])) ? json_decode($request['body'], true) : null;
            $kind = UmbrellaRestoreV5ActionRegistry::domainOf($action)['name'] === UmbrellaRestoreV5Scope::KIND_UPDATE
                ? UmbrellaRestoreV5Scope::KIND_UPDATE
                : UmbrellaRestoreV5Scope::KIND_RESTORE;
            $scope = $body === null ? null : UmbrellaRestoreV5Scope::check($action, $body, $key, $kind);

            if ($scope === null) {
                return UmbrellaRestoreV5Response::refusal();
            }

            if ($role === UmbrellaRestoreV5ActionRegistry::ROOT) {
                if (!self::matchesFrozenKey($runtimeDir, $key)) {
                    return UmbrellaRestoreV5Response::refusal();
                }
            } else {
                $siteRoot = $siteRoot === null
                    ? UmbrellaRestoreV5SiteRoot::find(dirname($runnerFile))
                    : self::realDirectory($siteRoot);

                if ($siteRoot === null) {
                    return self::failure('SITE_ROOT_NOT_FOUND');
                }

                if (!UmbrellaRestoreV5PluginState::admits($siteRoot, $runnerFile)) {
                    return UmbrellaRestoreV5Response::refusal();
                }
            }

            if (UmbrellaRestoreV5NonceStore::retired($siteRoot, $nonce)) {
                return UmbrellaRestoreV5Response::refusal();
            }

            $timestamp = (int) $request['headers']['x-umbrella-timestamp'];
            $domain = UmbrellaRestoreV5ActionRegistry::domainOf($action);

            if ($role === UmbrellaRestoreV5ActionRegistry::GATEWAY && !$domain['runtime']) {
                if (!UmbrellaRestoreV5NonceStore::consumeNextToKey($keyPath, $nonce, $now, $timestamp)) {
                    return UmbrellaRestoreV5Response::refusal();
                }

                $context = new UmbrellaRestoreV5RequestContext([
                    'siteRoot' => $siteRoot,
                    'runtimeDir' => '',
                    'token' => '',
                    'now' => $now,
                    'entryPoint' => $role,
                    'version' => self::VERSION,
                    'scope' => $scope,
                    'runnerFile' => $runnerFile,
                    'key' => $key,
                    'keyPath' => $keyPath,
                    'timestamp' => $timestamp,
                    'options' => $this->options,
                ]);
                $dispatcher = new UmbrellaRestoreV5Dispatcher($this->option('actions', []));

                return UmbrellaRestoreV5Response::fromResult($dispatcher->dispatch($action, $body, $context));
            }

            if ($runtimeDir === null) {
                $runtimeDir = UmbrellaRestoreV5Runtime::discover($siteRoot);

                if ($runtimeDir === null) {
                    try {
                        $runtimeDir = UmbrellaRestoreV5Runtime::create(
                            $siteRoot,
                            UmbrellaRestoreV5Runtime::newToken($this->option('randomBytes')),
                            $now
                        );
                    } catch (UmbrellaRestoreV5RunnerFailure $failure) {
                        return self::failure($failure->failureCode());
                    }

                    $runtimeCreated = true;
                }
            }

            if (!UmbrellaRestoreV5NonceStore::consume($runtimeDir, $nonce, $now, $timestamp)) {
                return UmbrellaRestoreV5Response::refusal();
            }

            $context = new UmbrellaRestoreV5RequestContext([
                'siteRoot' => $siteRoot,
                'runtimeDir' => $runtimeDir,
                'runtimeCreated' => $runtimeCreated,
                'token' => UmbrellaRestoreV5Runtime::tokenOf($runtimeDir),
                'now' => $now,
                'entryPoint' => $role,
                'allowedMirrors' => $this->allowedMirrors(),
                'scope' => $scope,
                'runnerFile' => $runnerFile,
                'key' => $key,
                'keyPath' => $keyPath,
                'timestamp' => $timestamp,
                'options' => $this->options,
            ]);

            $dispatcher = new UmbrellaRestoreV5Dispatcher($this->option('actions', []));

            return UmbrellaRestoreV5Response::fromResult($dispatcher->dispatch($action, $body, $context));
        }

        /**
         * @param string $runnerFile
         * @return string|null
         */
        public static function roleOf($runnerFile)
        {
            $name = basename($runnerFile);

            if ($name === self::GATEWAY) {
                return UmbrellaRestoreV5ActionRegistry::GATEWAY;
            }

            return self::isRootName($name) ? UmbrellaRestoreV5ActionRegistry::ROOT : null;
        }

        /**
         * @param string $name A base name
         * @return bool
         */
        public static function isRootName($name)
        {
            return UmbrellaRestoreV5RootName::isName($name);
        }

        /**
         * @param string|null $bytes Fixed bytes from the tests, random_bytes otherwise
         * @return string
         */
        public static function newRootName($bytes = null)
        {
            return UmbrellaRestoreV5RootName::newName($bytes);
        }

        /**
         * The run key frozen by restore.start must still be the one of the runtime key file.
         *
         * @param string $runtimeDir
         * @param array $key
         * @return bool
         */
        protected static function matchesFrozenKey($runtimeDir, array $key)
        {
            $frozen = (new UmbrellaRestoreV5FileJournal($runtimeDir))->get('run.key');

            if (!is_array($frozen)) {
                return true;
            }

            return isset($frozen['keyId'], $frozen['publicKey'])
                && $frozen['keyId'] === $key['keyId']
                && $frozen['publicKey'] === $key['publicKey'];
        }

        /**
         * @param string $runnerFile
         * @param string $role
         * @param string|null $siteRoot
         */
        protected function verifier($runnerFile, $role, $siteRoot)
        {
            if ($siteRoot === null) {
                $siteRoot = $role === UmbrellaRestoreV5ActionRegistry::ROOT ? dirname($runnerFile) : dirname($runnerFile, 4);
            }

            return new UmbrellaRestoreV5SignatureVerifier(
                $this->option('sodiumCompat', rtrim($siteRoot, '/') . self::SODIUM_COMPAT),
                $this->option('sodiumExtension', true)
            );
        }

        /**
         * @return array
         */
        protected function allowedMirrors()
        {
            if (array_key_exists('allowedMirrors', $this->options)) {
                return $this->options['allowedMirrors'];
            }

            $mirrors = json_decode('[
{"host":"1.restoration.wp-umbrella.com","port":443,"transport":"ssl"},
{"host":"2.restoration.wp-umbrella.com","port":443,"transport":"ssl"},
{"host":"3.restoration.wp-umbrella.com","port":443,"transport":"ssl"},
{"host":"4.restoration.wp-umbrella.com","port":443,"transport":"ssl"},
{"host":"5.restoration.wp-umbrella.com","port":443,"transport":"ssl"},
{"host":"6.restoration.wp-umbrella.com","port":443,"transport":"ssl"},
{"host":"7.restoration.wp-umbrella.com","port":443,"transport":"ssl"},
{"host":"8.restoration.wp-umbrella.com","port":443,"transport":"ssl"},
{"host":"9.restoration.wp-umbrella.com","port":443,"transport":"ssl"},
{"host":"10.restoration.wp-umbrella.com","port":443,"transport":"ssl"},
{"host":"11.restoration.wp-umbrella.com","port":443,"transport":"ssl"},
{"host":"12.restoration.wp-umbrella.com","port":443,"transport":"ssl"},
{"host":"13.restoration.wp-umbrella.com","port":443,"transport":"ssl"},
{"host":"14.restoration.wp-umbrella.com","port":443,"transport":"ssl"},
{"host":"15.restoration.wp-umbrella.com","port":443,"transport":"ssl"},
{"host":"16.restoration.wp-umbrella.com","port":443,"transport":"ssl"},
{"host":"17.restoration.wp-umbrella.com","port":443,"transport":"ssl"},
{"host":"18.restoration.wp-umbrella.com","port":443,"transport":"ssl"},
{"host":"19.restoration.wp-umbrella.com","port":443,"transport":"ssl"},
{"host":"20.restoration.wp-umbrella.com","port":443,"transport":"ssl"},
{"host":"21.restoration.wp-umbrella.com","port":443,"transport":"ssl"},
{"host":"22.restoration.wp-umbrella.com","port":443,"transport":"ssl"},
{"host":"23.restoration.wp-umbrella.com","port":443,"transport":"ssl"},
{"host":"24.restoration.wp-umbrella.com","port":443,"transport":"ssl"},
{"host":"25.restoration.wp-umbrella.com","port":443,"transport":"ssl"},
{"host":"26.restoration.wp-umbrella.com","port":443,"transport":"ssl"},
{"host":"27.restoration.wp-umbrella.com","port":443,"transport":"ssl"},
{"host":"28.restoration.wp-umbrella.com","port":443,"transport":"ssl"},
{"host":"29.restoration.wp-umbrella.com","port":443,"transport":"ssl"},
{"host":"30.restoration.wp-umbrella.com","port":443,"transport":"ssl"},
{"host":"31.restoration.wp-umbrella.com","port":443,"transport":"ssl"},
{"host":"32.restoration.wp-umbrella.com","port":443,"transport":"ssl"},
{"host":"33.restoration.wp-umbrella.com","port":443,"transport":"ssl"},
{"host":"34.restoration.wp-umbrella.com","port":443,"transport":"ssl"},
{"host":"100.restoration.wp-umbrella.com","port":443,"transport":"ssl"},
{"host":"101.restoration.wp-umbrella.com","port":443,"transport":"ssl"},
{"host":"102.restoration.wp-umbrella.com","port":443,"transport":"ssl"},
{"host":"103.restoration.wp-umbrella.com","port":443,"transport":"ssl"},
{"host":"104.restoration.wp-umbrella.com","port":443,"transport":"ssl"},
{"host":"105.restoration.wp-umbrella.com","port":443,"transport":"ssl"},
{"host":"106.restoration.wp-umbrella.com","port":443,"transport":"ssl"},
{"host":"107.restoration.wp-umbrella.com","port":443,"transport":"ssl"},
{"host":"108.restoration.wp-umbrella.com","port":443,"transport":"ssl"},
{"host":"109.restoration.wp-umbrella.com","port":443,"transport":"ssl"},
{"host":"110.restoration.wp-umbrella.com","port":443,"transport":"ssl"},
{"host":"111.restoration.wp-umbrella.com","port":443,"transport":"ssl"},
{"host":"112.restoration.wp-umbrella.com","port":443,"transport":"ssl"},
{"host":"113.restoration.wp-umbrella.com","port":443,"transport":"ssl"},
{"host":"114.restoration.wp-umbrella.com","port":443,"transport":"ssl"},
{"host":"115.restoration.wp-umbrella.com","port":443,"transport":"ssl"},
{"host":"116.restoration.wp-umbrella.com","port":443,"transport":"ssl"},
{"host":"117.restoration.wp-umbrella.com","port":443,"transport":"ssl"},
{"host":"118.restoration.wp-umbrella.com","port":443,"transport":"ssl"},
{"host":"119.restoration.wp-umbrella.com","port":443,"transport":"ssl"},
{"host":"120.restoration.wp-umbrella.com","port":443,"transport":"ssl"},
{"host":"121.restoration.wp-umbrella.com","port":443,"transport":"ssl"},
{"host":"122.restoration.wp-umbrella.com","port":443,"transport":"ssl"},
{"host":"123.restoration.wp-umbrella.com","port":443,"transport":"ssl"},
{"host":"124.restoration.wp-umbrella.com","port":443,"transport":"ssl"},
{"host":"125.restoration.wp-umbrella.com","port":443,"transport":"ssl"},
{"host":"126.restoration.wp-umbrella.com","port":443,"transport":"ssl"},
{"host":"127.restoration.wp-umbrella.com","port":443,"transport":"ssl"},
{"host":"128.restoration.wp-umbrella.com","port":443,"transport":"ssl"},
{"host":"129.restoration.wp-umbrella.com","port":443,"transport":"ssl"},
{"host":"130.restoration.wp-umbrella.com","port":443,"transport":"ssl"},
{"host":"132.restoration.wp-umbrella.com","port":443,"transport":"ssl"},
{"host":"133.restoration.wp-umbrella.com","port":443,"transport":"ssl"},
{"host":"134.restoration.wp-umbrella.com","port":443,"transport":"ssl"},
{"host":"135.restoration.wp-umbrella.com","port":443,"transport":"ssl"},
{"host":"staging-restore.wp-umbrella.com","port":443,"transport":"ssl"}
]', true);

            return is_array($mirrors) ? $mirrors : [];
        }

        /**
         * @return int
         */
        protected function now()
        {
            return (int) $this->option('now', time());
        }

        /**
         * @param string $name
         * @param mixed $default
         * @return mixed
         */
        protected function option($name, $default = null)
        {
            return array_key_exists($name, $this->options) ? $this->options[$name] : $default;
        }

        /**
         * @param string $code
         * @return array
         */
        protected static function failure($code)
        {
            return UmbrellaRestoreV5Response::fromResult(UmbrellaRestoreV5ActionResult::fail($code));
        }

        /**
         * @param string $directory
         * @return string|null
         */
        protected static function realDirectory($directory)
        {
            $real = realpath($directory);

            return $real === false || !is_dir($real) ? null : rtrim($real, '/');
        }

        /**
         * @return array
         */
        protected static function currentRequest()
        {
            $headers = [];

            foreach ($_SERVER as $name => $value) {
                if (strpos($name, 'HTTP_') === 0) {
                    $headers[strtolower(str_replace('_', '-', substr($name, 5)))] = (string) $value;
                }
            }

            foreach (['CONTENT_TYPE' => 'content-type', 'CONTENT_LENGTH' => 'content-length'] as $name => $header) {
                if (isset($_SERVER[$name]) && $_SERVER[$name] !== '') {
                    $headers[$header] = (string) $_SERVER[$name];
                }
            }

            $uri = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '/';
            $input = @fopen('php://input', 'rb');
            $body = '';

            if ($input !== false) {
                $body = self::readBody($input);
                fclose($input);
            }

            return [
                'method' => isset($_SERVER['REQUEST_METHOD']) ? (string) $_SERVER['REQUEST_METHOD'] : 'GET',
                'path' => (string) parse_url($uri, PHP_URL_PATH),
                'query' => isset($_SERVER['QUERY_STRING']) ? (string) $_SERVER['QUERY_STRING'] : '',
                'headers' => $headers,
                'body' => $body,
            ];
        }

        /**
         * Reads one byte past the limit so that a larger body is seen as too large without being read whole.
         *
         * @param resource $input
         * @return string
         */
        public static function readBody($input)
        {
            return (string) stream_get_contents($input, UmbrellaRestoreV5HeaderGate::MAX_BODY_BYTES + 1);
        }
    }
endif;

if (!class_exists('UmbrellaRestoreV5FileJournal', false)):
    class UmbrellaRestoreV5FileJournal implements UmbrellaRestoreV5Journal
    {
        const STATE_FILE = UmbrellaRestoreV5Runtime::STATE_FILE;
        const PAGED_LISTS = ['files.entries' => 'entries'];
        const PAGE_SIZE = 256;
        const MAX_PAGES_IN_MEMORY = 8;
        const VERSION = 2;
        const CHUNK_BYTES = 4096;

        /**
         * @var string
         */
        protected $directory;

        /**
         * @var object|null Test seam with afterChunk($temporaryPath, $bytes) and beforeRename($temporaryPath, $path)
         */
        protected $hooks;

        /**
         * @var array
         */
        protected $state;

        /**
         * @var array page "<directory>/<number>" => [index => item]
         */
        protected $pages = [];

        /**
         * @var array page "<directory>/<number>" => true
         */
        protected $dirtyPages = [];

        /**
         * @param string $directory The runtime directory
         * @param object|null $hooks
         */
        public function __construct($directory, $hooks = null)
        {
            $this->directory = rtrim($directory, '/');
            $this->hooks = $hooks;
            $this->state = $this->readObject($this->directory . '/' . self::STATE_FILE);
        }

        /**
         * @param string $key
         * @param mixed $default
         * @return mixed
         */
        public function get($key, $default = null)
        {
            $entry = $this->entryAddress($key);

            if ($entry !== null) {
                $page = $this->page($entry['page']);

                return $this->lookup($page, array_merge([(string) $entry['index']], $entry['rest']), $default);
            }

            return $this->lookup($this->state, explode('.', $key), $default);
        }

        /**
         * @param string $key
         * @param mixed $value
         */
        public function set($key, $value)
        {
            $entry = $this->entryAddress($key);

            if ($entry !== null) {
                $page = $this->page($entry['page']);
                $this->assign($page, array_merge([(string) $entry['index']], $entry['rest']), $value);
                $this->pages[$entry['page']] = $page;
                $this->dirtyPages[$entry['page']] = true;

                return;
            }

            $this->assign($this->state, explode('.', $key), $value);
        }

        /**
         * @param string $key
         */
        public function remove($key)
        {
            $entry = $this->entryAddress($key);

            if ($entry !== null) {
                $page = $this->page($entry['page']);
                $this->unassign($page, array_merge([(string) $entry['index']], $entry['rest']));
                $this->pages[$entry['page']] = $page;
                $this->dirtyPages[$entry['page']] = true;

                return;
            }

            $this->unassign($this->state, explode('.', $key));
        }

        /**
         * @throws UmbrellaRestoreV5RunnerFailure WRITE_FAILED
         */
        public function save()
        {
            $this->removeStaleTemporaryFiles();

            $state = $this->state;
            $state['version'] = self::VERSION;
            $contents = [];
            foreach (array_keys($this->dirtyPages) as $page) {
                $contents[$this->pagePath($page)] = $this->encode($this->pages[$page]);
            }
            $contents[$this->directory . '/' . self::STATE_FILE] = $this->encode($state);

            foreach ($contents as $path => $content) {
                if (!is_dir(dirname($path))) {
                    @mkdir(dirname($path), UmbrellaRestoreV5FileMode::RUNNER_DIR);
                }
                $this->writeAtomically($path, $content);
            }

            $this->dirtyPages = [];
            $this->state = $state;
        }

        /**
         * Every page and the state are encoded before the first write, so a value JSON cannot hold
         * leaves the files of the previous save as they were.
         *
         * @param array $tree
         * @return string
         * @throws UmbrellaRestoreV5RunnerFailure WRITE_FAILED
         */
        protected function encode(array $tree)
        {
            $json = json_encode((object) UmbrellaRestoreV5JsonBytes::wrap($tree), JSON_UNESCAPED_SLASHES);

            if (!is_string($json)) {
                throw new UmbrellaRestoreV5RunnerFailure('WRITE_FAILED');
            }

            return $json;
        }

        /**
         * Keeps the run member only and drops the entry and folder pages, for a run taken over.
         */
        public function clearExceptRun()
        {
            $run = isset($this->state['run']) ? $this->state['run'] : null;
            $this->state = $run === null ? [] : ['run' => $run];
            $this->pages = [];
            $this->dirtyPages = [];

            foreach (self::PAGED_LISTS as $directory) {
                foreach (glob($this->directory . '/' . $directory . '/*.json', GLOB_NOSORT) ?: [] as $path) {
                    @unlink($path);
                }
            }
        }

        /**
         * @param string $key
         * @return array|null page, index and the segments after the index, or null outside the paged lists
         * @throws LogicException When a whole paged list is addressed
         */
        protected function entryAddress($key)
        {
            foreach (self::PAGED_LISTS as $list => $directory) {
                if ($key === $list) {
                    throw new LogicException('A paged list is addressed one index at a time.');
                }

                if (strpos($key, $list . '.') !== 0) {
                    continue;
                }

                $segments = explode('.', substr($key, strlen($list) + 1));

                if (!preg_match('/\A[0-9]+\z/', $segments[0])) {
                    throw new LogicException('A paged list index is a decimal integer.');
                }

                $index = (int) $segments[0];

                return [
                    'page' => $directory . '/' . intdiv($index, self::PAGE_SIZE),
                    'index' => $index,
                    'rest' => array_slice($segments, 1),
                ];
            }

            return null;
        }

        /**
         * @param string $number "<directory>/<number>"
         * @return array
         */
        protected function page($number)
        {
            if (isset($this->pages[$number])) {
                $page = $this->pages[$number];
                unset($this->pages[$number]);
                $this->pages[$number] = $page;

                return $page;
            }

            $this->evictCleanPages();
            $this->pages[$number] = $this->readObject($this->pagePath($number));

            return $this->pages[$number];
        }

        protected function evictCleanPages()
        {
            foreach (array_keys($this->pages) as $number) {
                if (count($this->pages) < self::MAX_PAGES_IN_MEMORY) {
                    return;
                }

                if (!isset($this->dirtyPages[$number])) {
                    unset($this->pages[$number]);
                }
            }
        }

        /**
         * @param array $tree
         * @param array $segments
         * @param mixed $default
         * @return mixed
         */
        protected function lookup(array $tree, array $segments, $default)
        {
            $node = $tree;

            foreach ($segments as $segment) {
                if (!is_array($node) || !array_key_exists($segment, $node)) {
                    return $default;
                }

                $node = $node[$segment];
            }

            return $node;
        }

        /**
         * @param array $tree
         * @param array $segments
         * @param mixed $value
         */
        protected function assign(array &$tree, array $segments, $value)
        {
            $node = &$tree;
            $last = array_pop($segments);

            foreach ($segments as $segment) {
                if (!isset($node[$segment]) || !is_array($node[$segment])) {
                    $node[$segment] = [];
                }

                $node = &$node[$segment];
            }

            $node[$last] = $value;
        }

        /**
         * @param array $tree
         * @param array $segments
         */
        protected function unassign(array &$tree, array $segments)
        {
            $node = &$tree;
            $last = array_pop($segments);

            foreach ($segments as $segment) {
                if (!isset($node[$segment]) || !is_array($node[$segment])) {
                    return;
                }

                $node = &$node[$segment];
            }

            unset($node[$last]);
        }

        /**
         * A missing, empty, truncated or non object file reads as an empty object. Version 1 files
         * hold no {"umbBytes": ...} member and read the same.
         *
         * @param string $path
         * @return array
         */
        protected function readObject($path)
        {
            $raw = is_file($path) ? @file_get_contents($path) : false;

            if (!is_string($raw) || ltrim($raw) === '' || ltrim($raw)[0] !== '{') {
                return [];
            }

            $decoded = json_decode($raw, true);

            return is_array($decoded) ? UmbrellaRestoreV5JsonBytes::unwrap($decoded) : [];
        }

        /**
         * @param string $path
         * @param string $content
         * @throws UmbrellaRestoreV5RunnerFailure WRITE_FAILED
         */
        protected function writeAtomically($path, $content)
        {
            $temporary = $path . '.' . bin2hex(random_bytes(8)) . '.tmp';
            $handle = @fopen($temporary, 'x');

            if ($handle === false) {
                throw new UmbrellaRestoreV5RunnerFailure('WRITE_FAILED');
            }

            @chmod($temporary, UmbrellaRestoreV5FileMode::RUNNER_FILE);
            $length = strlen($content);
            $written = 0;

            while ($written < $length) {
                $bytes = fwrite($handle, substr($content, $written, self::CHUNK_BYTES));

                if ($bytes === false || $bytes === 0) {
                    fclose($handle);
                    @unlink($temporary);

                    throw new UmbrellaRestoreV5RunnerFailure('WRITE_FAILED');
                }

                $written += $bytes;

                if ($this->hooks !== null) {
                    fflush($handle);
                    $this->hooks->afterChunk($temporary, $written);
                }
            }

            fflush($handle);
            fclose($handle);

            if ($this->hooks !== null) {
                $this->hooks->beforeRename($temporary, $path);
            }

            if (!@rename($temporary, $path)) {
                @unlink($temporary);

                throw new UmbrellaRestoreV5RunnerFailure('WRITE_FAILED');
            }
        }

        protected function removeStaleTemporaryFiles()
        {
            $patterns = [$this->directory . '/' . self::STATE_FILE . '.*.tmp'];
            foreach (self::PAGED_LISTS as $directory) {
                $patterns[] = $this->directory . '/' . $directory . '/*.tmp';
            }

            foreach ($patterns as $pattern) {
                foreach (glob($pattern, GLOB_NOSORT) ?: [] as $path) {
                    @unlink($path);
                }
            }
        }

        /**
         * @param string $page "<directory>/<number>"
         * @return string
         */
        protected function pagePath($page)
        {
            return $this->directory . '/' . $page . '.json';
        }
    }
endif;

if (!class_exists('UmbrellaRestoreV5FileMode', false)):
    class UmbrellaRestoreV5FileMode
    {
        const RUNNER_FILE = 0600;
        const RUNNER_DIR = 0700;
        const LIVE_DIR = 0755;
        const LIVE_FILE_MASK = 0644;

        /**
         * @param int $manifestMode Raw mode of the manifest entry
         * @return int
         */
        public static function liveFile($manifestMode)
        {
            return ((int) $manifestMode) & self::LIVE_FILE_MASK;
        }

        /**
         * @return int Mode of the directories the commit creates
         */
        public static function liveDir()
        {
            return self::LIVE_DIR;
        }
    }
endif;

if (!class_exists('UmbrellaRestoreV5HeaderGate', false)):
    class UmbrellaRestoreV5HeaderGate
    {
        const FRESHNESS_SECONDS = 300;
        const MAX_BODY_BYTES = 65536;
        const MAX_ACTION_BYTES = 64;

        /**
         * The checks that need no file: method, headers, freshness and size.
         *
         * @param array $request
         * @param int $now
         * @return bool
         */
        public static function admits(array $request, $now)
        {
            $headers = $request['headers'];

            if ($request['method'] !== 'POST' || isset($headers['x-http-method-override'])) {
                return false;
            }

            if (isset($headers['content-type']) && stripos($headers['content-type'], 'multipart/') !== false) {
                return false;
            }

            parse_str((string) $request['query'], $queryParameters);

            if (array_key_exists('_method', $queryParameters)) {
                return false;
            }

            if (!self::matches($headers, 'x-action', '/^[a-z][a-z0-9_]*(\.[a-z][a-z0-9_]*)?$/D')
                || strlen($headers['x-action']) > self::MAX_ACTION_BYTES
            ) {
                return false;
            }

            if (!self::matches($headers, 'x-umbrella-nonce', '/^[0-9a-f]{32}$/D')
                || !self::matches($headers, 'x-umbrella-keyid', '/^[0-9a-f]{16}$/D')
            ) {
                return false;
            }

            if (!self::isFresh($headers, $now) || self::signatureBytes($headers) === null) {
                return false;
            }

            if (isset($headers['content-length'])
                && (!preg_match('/^[0-9]{1,10}$/D', $headers['content-length'])
                || (int) $headers['content-length'] > self::MAX_BODY_BYTES)
            ) {
                return false;
            }

            return is_string($request['body']) && strlen($request['body']) <= self::MAX_BODY_BYTES;
        }

        /**
         * @param array $headers
         * @param int $now
         * @return bool
         */
        public static function isFresh(array $headers, $now)
        {
            if (!self::matches($headers, 'x-umbrella-timestamp', '/^[1-9][0-9]{0,10}$/D')) {
                return false;
            }

            return abs($now - (int) $headers['x-umbrella-timestamp']) <= self::FRESHNESS_SECONDS;
        }

        /**
         * @param array $headers
         * @return string|null The 64 bytes of the v2 header
         */
        public static function signatureBytes(array $headers)
        {
            if (!isset($headers['x-umbrella-signature-v2']) || !is_string($headers['x-umbrella-signature-v2'])) {
                return null;
            }

            $bytes = UmbrellaRestoreV5Base64::decode($headers['x-umbrella-signature-v2']);

            return $bytes !== null && strlen($bytes) === 64 ? $bytes : null;
        }

        /**
         * @param array $headers
         * @param string $name
         * @param string $pattern
         * @return bool
         */
        protected static function matches(array $headers, $name, $pattern)
        {
            return isset($headers[$name]) && is_string($headers[$name]) && preg_match($pattern, $headers[$name]) === 1;
        }
    }
endif;

if (!class_exists('UmbrellaRestoreV5JsonBytes', false)):
    /**
     * Carries any byte string through JSON: a string that is not valid UTF-8 is written as
     * {"umbBytes": "<standard padded base64>"}. Keys are written as they are.
     */
    class UmbrellaRestoreV5JsonBytes
    {
        const MARKER = 'umbBytes';

        /**
         * @param mixed $value
         * @return mixed
         */
        public static function wrap($value)
        {
            if (is_string($value)) {
                return preg_match('//u', $value) ? $value : [self::MARKER => base64_encode($value)];
            }

            if (!is_array($value)) {
                return $value;
            }

            foreach ($value as $key => $item) {
                $value[$key] = self::wrap($item);
            }

            return $value;
        }

        /**
         * @param mixed $value
         * @return mixed
         */
        public static function unwrap($value)
        {
            if (!is_array($value)) {
                return $value;
            }

            if (count($value) === 1 && isset($value[self::MARKER]) && is_string($value[self::MARKER])) {
                $bytes = UmbrellaRestoreV5Base64::decode($value[self::MARKER]);

                return $bytes === null ? $value : $bytes;
            }

            foreach ($value as $key => $item) {
                $value[$key] = self::unwrap($item);
            }

            return $value;
        }
    }
endif;

if (!class_exists('UmbrellaRestoreV5KeyFile', false)):
    class UmbrellaRestoreV5KeyFile
    {
        const MAX_BYTES = 4096;
        const MEMBERS = ['version', 'projectId', 'home', 'keyId', 'publicKey', 'updatedAt'];

        /**
         * @param string $path
         * @return array|null The parsed key, or null when absent, unreadable or malformed
         */
        public static function read($path)
        {
            if (!is_file($path) || !is_readable($path)) {
                return null;
            }

            $raw = @file_get_contents($path, false, null, 0, self::MAX_BYTES + 1);

            if (!is_string($raw) || strlen($raw) > self::MAX_BYTES) {
                return null;
            }

            return self::parse($raw);
        }

        /**
         * @param string $raw
         * @return array|null Members of the file plus publicKeyBytes and host
         */
        public static function parse($raw)
        {
            if (!is_object(json_decode($raw))) {
                return null;
            }

            $key = json_decode($raw, true);
            $members = array_keys($key);
            sort($members);
            $expected = self::MEMBERS;
            sort($expected);

            if ($members !== $expected) {
                return null;
            }

            if ($key['version'] !== 1 || !is_int($key['projectId']) || $key['projectId'] < 1) {
                return null;
            }

            if (!is_int($key['updatedAt']) || !is_string($key['keyId']) || !preg_match('/^[0-9a-f]{16}$/D', $key['keyId'])) {
                return null;
            }

            $publicKey = is_string($key['publicKey']) && strlen($key['publicKey']) === 44
                ? UmbrellaRestoreV5Base64::decode($key['publicKey'])
                : null;

            if ($publicKey === null || strlen($publicKey) !== 32) {
                return null;
            }

            $host = is_string($key['home']) ? self::hostOf($key['home']) : null;

            if ($host === null) {
                return null;
            }

            $key['publicKeyBytes'] = $publicKey;
            $key['host'] = $host;

            return $key;
        }

        /**
         * The bare host of a home URL: lower case, A-label, ":port" only when not the default one.
         *
         * @param string $home
         * @return string|null
         */
        public static function hostOf($home)
        {
            $parts = parse_url($home);

            if (!is_array($parts) || !isset($parts['scheme'], $parts['host']) || $parts['host'] === '') {
                return null;
            }

            $scheme = strtolower($parts['scheme']);

            if ($scheme !== 'http' && $scheme !== 'https') {
                return null;
            }

            $host = strtolower($parts['host']);

            if (preg_match('/[^\x00-\x7F]/', $host)) {
                $host = function_exists('idn_to_ascii') ? idn_to_ascii($host, 0, INTL_IDNA_VARIANT_UTS46) : false;

                if (!is_string($host) || $host === '') {
                    return null;
                }
            }

            $defaultPort = $scheme === 'https' ? 443 : 80;

            if (isset($parts['port']) && (int) $parts['port'] !== $defaultPort) {
                $host .= ':' . (int) $parts['port'];
            }

            return $host;
        }
    }
endif;

if (!class_exists('UmbrellaRestoreV5NonceStore', false)):
    class UmbrellaRestoreV5NonceStore
    {
        const PREFIX = 'nonce-';
        const WINDOW_SECONDS = 300;
        const MAX_PURGED = 1000;
        const NEXT_TO_KEY = 'nonces';

        /**
         * Removes the files older than the window, then creates the file of this value with the "x" mode. The file
         * is dated with the later of the site clock and the request timestamp, so that it lives as long as the
         * request stays fresh.
         *
         * @param string $runtimeDir
         * @param string $once
         * @param int $now
         * @param int $timestamp
         * @return bool False when the file already exists or cannot be created
         */
        public static function consume($runtimeDir, $once, $now, $timestamp)
        {
            self::purge($runtimeDir, $now);

            $path = $runtimeDir . '/' . self::PREFIX . hash('sha256', $once);
            $handle = @fopen($path, 'x');

            if ($handle === false) {
                return false;
            }

            fclose($handle);
            @chmod($path, UmbrellaRestoreV5FileMode::RUNNER_FILE);
            @touch($path, max($now, $timestamp));

            return true;
        }

        /**
         * For a domain without runtime, the store sits next to the key file.
         *
         * @param string $keyPath
         * @param string $once
         * @param int $now
         * @param int $timestamp
         * @return bool
         */
        public static function consumeNextToKey($keyPath, $once, $now, $timestamp)
        {
            $directory = dirname($keyPath) . '/' . self::NEXT_TO_KEY;

            if (is_link($directory)) {
                return false;
            }

            if (!is_dir($directory) && !@mkdir($directory, UmbrellaRestoreV5FileMode::RUNNER_DIR) && !is_dir($directory)) {
                return false;
            }

            return !is_link($directory) && self::consume($directory, $once, $now, $timestamp);
        }

        /**
         * Moves the files of this store from a runtime directory into the rollback directory that outlives it.
         *
         * @param string $runtimeDir
         * @param string $rollbackDir
         */
        public static function retire($runtimeDir, $rollbackDir)
        {
            foreach (UmbrellaRestoreV5Runtime::children($runtimeDir) as $name) {
                if (strpos($name, self::PREFIX) === 0) {
                    @rename($runtimeDir . '/' . $name, $rollbackDir . '/' . $name);
                }
            }
        }

        /**
         * Whether a cleanup retired the file of this value into a rollback directory next to the site.
         *
         * @param string $siteRoot
         * @param string $once
         * @return bool
         */
        public static function retired($siteRoot, $once)
        {
            $name = self::PREFIX . hash('sha256', $once);

            foreach ([dirname($siteRoot), $siteRoot] as $parent) {
                foreach (UmbrellaRestoreV5Runtime::children($parent) as $child) {
                    if (!preg_match(UmbrellaRestoreV5Runtime::ROLLBACK_PATTERN, $child)) {
                        continue;
                    }

                    $path = $parent . '/' . $child;

                    if (UmbrellaRestoreV5Tree::isOwnedDirectory($path) && is_file($path . '/' . $name)) {
                        return true;
                    }
                }
            }

            return false;
        }

        /**
         * @param string $runtimeDir
         * @param int $now
         */
        protected static function purge($runtimeDir, $now)
        {
            $purged = 0;

            foreach (UmbrellaRestoreV5Runtime::children($runtimeDir) as $name) {
                if ($purged >= self::MAX_PURGED) {
                    return;
                }

                if (strpos($name, self::PREFIX) !== 0) {
                    continue;
                }

                $path = $runtimeDir . '/' . $name;
                $time = @filemtime($path);

                if ($time !== false && $time < $now - self::WINDOW_SECONDS && @unlink($path)) {
                    $purged++;
                }
            }
        }
    }
endif;

if (!class_exists('UmbrellaRestoreV5PluginState', false)):
    class UmbrellaRestoreV5PluginState
    {
        const ACCEPT_INACTIVE_PLUGIN = true;
        const ACTIVE_LISTS = [
            ['options', 'option_value', 'option_name', 'active_plugins'],
            ['sitemeta', 'meta_value', 'meta_key', 'active_sitewide_plugins'],
        ];

        /**
         * @param string $siteRoot
         * @param string $runnerFile The gateway, at the root of its plugin directory
         * @return bool
         */
        public static function admits($siteRoot, $runnerFile)
        {
            return self::ACCEPT_INACTIVE_PLUGIN || self::isActive($siteRoot, basename(dirname($runnerFile)));
        }

        /**
         * WordPress deactivates a plugin before it uninstalls it.
         *
         * @param string $siteRoot
         * @param string $pluginDirectory
         * @return bool False only when an active list was read and does not hold the plugin
         */
        public static function isActive($siteRoot, $pluginDirectory)
        {
            $lists = self::activeLists($siteRoot);

            return $lists === null || $lists === [] || self::holds($lists, $pluginDirectory);
        }

        /**
         * Reads only.
         *
         * @param string $siteRoot
         * @return string[]|null The serialized lists found, null when the database does not answer
         */
        public static function activeLists($siteRoot)
        {
            try {
                $prefix = UmbrellaRestoreV5DatabaseAccess::tablePrefix($siteRoot);
                $credentials = UmbrellaRestoreV5DatabaseAccess::credentials($siteRoot);
                $connection = UmbrellaRestoreV5DatabaseAccess::connect($credentials);
            } catch (UmbrellaRestoreV5RunnerFailure $failure) {
                return null;
            }

            $lists = [];

            foreach (self::ACTIVE_LISTS as $list) {
                $result = $connection->query('SELECT `' . $list[1] . '` FROM `' . $prefix . $list[0] . '`'
                    . ' WHERE `' . $list[2] . "` = '" . $list[3] . "' LIMIT 1");
                $row = $result instanceof mysqli_result ? $result->fetch_row() : null;

                if (is_array($row)) {
                    $lists[] = (string) $row[0];
                }
            }

            $connection->close();

            return $lists;
        }

        /**
         * @param string[] $lists
         * @param string $pluginDirectory
         * @return bool
         */
        public static function holds(array $lists, $pluginDirectory)
        {
            foreach ($lists as $list) {
                if (strpos($list, '"' . $pluginDirectory . '/') !== false) {
                    return true;
                }
            }

            return false;
        }
    }
endif;

if (!class_exists('UmbrellaRestoreV5RequestContext', false)):
    class UmbrellaRestoreV5RequestContext implements UmbrellaRestoreV5RunContext
    {
        const MAX_SECONDS = 60;
        const DEFAULT_SECONDS = 60;
        const MARGIN_SECONDS = 6;

        /**
         * @var array
         */
        protected $values;

        /**
         * @var mysqli|null
         */
        protected $connection;

        /**
         * @param array $values siteRoot, token, and optionally runtimeDir, runtimeCreated, scope, journal, now,
         *                      entryPoint, allowedMirrors, deadline, runnerFile, key, keyPath, timestamp,
         *                      previousLease, options
         */
        public function __construct(array $values)
        {
            $values['siteRoot'] = rtrim($values['siteRoot'], '/');

            if (!isset($values['runtimeDir'])) {
                $values['runtimeDir'] = UmbrellaRestoreV5Runtime::parentFor($values['siteRoot'])
                    . '/' . UmbrellaRestoreV5Runtime::NAME_PREFIX . $values['token'];
            }

            $this->values = $values;
        }

        public function siteRoot()
        {
            return $this->values['siteRoot'];
        }

        public function runtimeDir()
        {
            return rtrim($this->values['runtimeDir'], '/');
        }

        public function stagingDir()
        {
            return dirname($this->runtimeDir()) . '/' . UmbrellaRestoreV5Runtime::STAGING_PREFIX . $this->token();
        }

        public function rollbackDir()
        {
            return dirname($this->runtimeDir()) . '/' . UmbrellaRestoreV5Runtime::ROLLBACK_PREFIX . $this->token();
        }

        public function token()
        {
            return $this->values['token'];
        }

        public function runId()
        {
            return $this->journal()->get('run.runId');
        }

        public function mode()
        {
            return $this->journal()->get('run.mode');
        }

        public function scope()
        {
            return $this->value('scope', []);
        }

        public function journal()
        {
            if (!isset($this->values['journal'])) {
                $this->values['journal'] = new UmbrellaRestoreV5FileJournal($this->runtimeDir(), $this->option('journalHook'));
            }

            return $this->values['journal'];
        }

        /**
         * @param array|null $bodyDatabase
         * @return mysqli
         * @throws UmbrellaRestoreV5RunnerFailure DB_CREDENTIALS_REQUIRED or MYSQL_<errno>
         */
        public function database(?array $bodyDatabase = null)
        {
            if ($this->connection === null) {
                $credentials = UmbrellaRestoreV5DatabaseAccess::credentials($this->siteRoot(), $bodyDatabase);
                $this->connection = UmbrellaRestoreV5DatabaseAccess::connect($credentials);
            }

            return $this->connection;
        }

        /**
         * @param string|null $bodyPrefix
         * @return string
         * @throws UmbrellaRestoreV5RunnerFailure DB_CREDENTIALS_REQUIRED
         */
        public function tablePrefix($bodyPrefix = null)
        {
            return UmbrellaRestoreV5DatabaseAccess::tablePrefix($this->siteRoot(), $bodyPrefix);
        }

        public function deadline()
        {
            if (!isset($this->values['deadline'])) {
                $this->values['deadline'] = self::deadlineFrom(
                    ini_get('max_execution_time'),
                    isset($_SERVER['REQUEST_TIME_FLOAT']) ? (float) $_SERVER['REQUEST_TIME_FLOAT'] : microtime(true)
                );
            }

            return $this->values['deadline'];
        }

        /**
         * @param string|int|false $maxExecutionTime
         * @param float $start
         * @return float
         */
        public static function deadlineFrom($maxExecutionTime, $start)
        {
            $limit = (int) $maxExecutionTime;
            $limit = $limit <= 0 ? self::DEFAULT_SECONDS : min($limit, self::MAX_SECONDS);

            return $start + max($limit - self::MARGIN_SECONDS, (int) ceil($limit / 2));
        }

        public function now()
        {
            return isset($this->values['now']) ? $this->values['now'] : time();
        }

        public function entryPoint()
        {
            return $this->value('entryPoint', 'root');
        }

        public function allowedMirrors()
        {
            return $this->value('allowedMirrors', []);
        }

        /**
         * Members that only the T1 actions read: runnerFile, key, keyPath, timestamp, previousLease, runtimeCreated.
         *
         * @param string $name
         * @param mixed $default
         * @return mixed
         */
        public function value($name, $default = null)
        {
            return array_key_exists($name, $this->values) ? $this->values[$name] : $default;
        }

        /**
         * @param string $name
         * @param mixed $value
         */
        public function remember($name, $value)
        {
            $this->values[$name] = $value;
        }

        /**
         * Test seams passed to the entry point.
         *
         * @param string $name
         * @param mixed $default
         * @return mixed
         */
        public function option($name, $default = null)
        {
            $options = $this->value('options', []);

            return array_key_exists($name, $options) ? $options[$name] : $default;
        }
    }
endif;

if (!class_exists('UmbrellaRestoreV5Response', false)):
    class UmbrellaRestoreV5Response
    {
        /**
         * @param UmbrellaRestoreV5ActionResult $result
         * @return array {status, headers, body}
         */
        public static function fromResult(UmbrellaRestoreV5ActionResult $result)
        {
            if ($result->isOk()) {
                $envelope = ['ok' => true, 'done' => $result->isDone()];

                if ($result->cursor() !== null) {
                    $envelope['cursor'] = $result->cursor();
                }

                $envelope['data'] = $result->data();
            } else {
                $envelope = ['ok' => false, 'code' => $result->code()];

                if (!empty($result->data())) {
                    $envelope['data'] = $result->data();
                }
            }

            $body = json_encode(UmbrellaRestoreV5JsonBytes::wrap($envelope), JSON_UNESCAPED_SLASHES);

            return [
                'status' => 200,
                'headers' => ['Content-Type' => 'application/json'],
                'body' => is_string($body) ? $body : '{"ok":false,"code":"ACTION_FAILED"}',
            ];
        }

        /**
         * @return array {status, headers, body}
         */
        public static function refusal()
        {
            return ['status' => 403, 'headers' => [], 'body' => ''];
        }
    }
endif;

if (!class_exists('UmbrellaRestoreV5RootName', false)):
    /**
     * The name of a runner deposited at the site root, and the names of the runtime copies of the key file.
     */
    class UmbrellaRestoreV5RootName
    {
        const PREFIX = 'wp-umbrella-restore-';
        const PATTERN = '/^wp-umbrella-restore-[0-9a-f]{32}\.php$/D';
        const BYTES = 16;
        const RUNTIME_KEY = 'key.json';
        const RUNTIME_KEY_SOURCE = 'key-source';

        /**
         * @param string $name A base name
         * @return bool
         */
        public static function isName($name)
        {
            return is_string($name) && preg_match(self::PATTERN, $name) === 1;
        }

        /**
         * @param string|null $bytes Fixed bytes from the tests, random_bytes otherwise
         * @return string
         */
        public static function newName($bytes = null)
        {
            return self::PREFIX . bin2hex($bytes === null ? random_bytes(self::BYTES) : $bytes) . '.php';
        }
    }
endif;

if (!class_exists('UmbrellaRestoreV5RunMode', false)):
    class UmbrellaRestoreV5RunMode
    {
        const REAL = 'REAL';
        const PAPER = 'PAPER';
        const ALL = [self::REAL, self::PAPER];
    }
endif;

if (!class_exists('UmbrellaRestoreV5RunTables', false)):
    /**
     * Removal of the umbs, umbp and umbo tables of a run. Kept out of DatabaseAccess so that the root router, which
     * shares DatabaseAccess, never holds it.
     */
    class UmbrellaRestoreV5RunTables
    {
        /**
         * Drops the run tables of the given tokens, with the wp-config.php credentials or else the database member
         * of the body, and ignores every error.
         *
         * @param string $siteRoot
         * @param string[] $tokens
         * @param string[] $kinds umbs, umbp, umbo
         * @param array|null $bodyDatabase The database member of the signed body
         * @return int Tables dropped
         */
        public static function drop($siteRoot, array $tokens, array $kinds, ?array $bodyDatabase = null)
        {
            if ($tokens === []) {
                return 0;
            }

            try {
                $credentials = UmbrellaRestoreV5DatabaseAccess::credentials($siteRoot, $bodyDatabase);
                $connection = UmbrellaRestoreV5DatabaseAccess::connect($credentials);
            } catch (UmbrellaRestoreV5RunnerFailure $failure) {
                return 0;
            }

            $tableTokens = array_map(['UmbrellaRestoreV5TableName', 'tokenFor'], $tokens);
            $dropped = 0;
            $result = $connection->query("SHOW TABLES LIKE 'umb%'");

            while ($result instanceof mysqli_result && ($row = $result->fetch_row())) {
                $name = $row[0];

                if (UmbrellaRestoreV5TableName::isRunTable($name)
                    && in_array(UmbrellaRestoreV5TableName::tokenOf($name), $tableTokens, true)
                    && in_array(substr($name, 0, 4), $kinds, true)
                    && $connection->query('DROP TABLE IF EXISTS `' . $name . '`') === true
                ) {
                    $dropped++;
                }
            }

            $connection->close();

            return $dropped;
        }
    }
endif;

if (!class_exists('UmbrellaRestoreV5Runtime', false)):
    class UmbrellaRestoreV5Runtime
    {
        const NAME_PREFIX = 'umb_runtime-';
        const STAGING_PREFIX = 'umb_staging-';
        const ROLLBACK_PREFIX = 'umb_rollback-';
        const NAME_PATTERN = '/^umb_runtime-[0-9a-f]{32}$/D';
        const ROLLBACK_PATTERN = '/^umb_rollback-[0-9a-f]{32}$/D';
        const TOKEN_BYTES = 16;
        const STATE_FILE = 'state.json';

        const HTACCESS = "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n";
        const WEB_CONFIG = '<configuration><system.webServer><authorization><deny users="*" /></authorization></system.webServer></configuration>';
        const PROTECT_FILES = ['index.php', '.htaccess', 'web.config'];

        /**
         * @param string $bytes
         * @return string
         */
        public static function tokenFrom($bytes)
        {
            return bin2hex($bytes);
        }

        /**
         * @param string|null $bytes Fixed bytes from the tests, random_bytes otherwise
         * @return string 32 lower case hex
         */
        public static function newToken($bytes = null)
        {
            return self::tokenFrom($bytes === null ? random_bytes(self::TOKEN_BYTES) : $bytes);
        }

        /**
         * @param string $runtimeDir
         * @return string
         */
        public static function tokenOf($runtimeDir)
        {
            return substr(basename($runtimeDir), strlen(self::NAME_PREFIX));
        }

        /**
         * @param string $siteRoot
         * @return string
         */
        public static function marker($siteRoot)
        {
            return 'site-' . hash('sha256', $siteRoot);
        }

        /**
         * The parent of the site root when it is writable and on the same device, the site root
         * otherwise.
         *
         * @param string $siteRoot
         * @return string
         */
        public static function parentFor($siteRoot)
        {
            $parent = dirname($siteRoot);

            if ($parent === $siteRoot || !is_dir($parent) || !is_writable($parent)) {
                return $siteRoot;
            }

            $parentStat = @stat($parent);
            $rootStat = @stat($siteRoot);

            if ($parentStat === false || $rootStat === false || $parentStat['dev'] !== $rootStat['dev']) {
                return $siteRoot;
            }

            return $parent;
        }

        /**
         * Reads names and marker times only, never a file content.
         *
         * @param string $siteRoot
         * @return string|null
         */
        public static function discover($siteRoot)
        {
            $marker = self::marker($siteRoot);
            $best = null;
            $bestTime = null;

            foreach ([dirname($siteRoot), $siteRoot] as $parent) {
                foreach (self::children($parent) as $name) {
                    if (!preg_match(self::NAME_PATTERN, $name)) {
                        continue;
                    }

                    $path = $parent . '/' . $name;

                    if (!UmbrellaRestoreV5Tree::isOwnedDirectory($path)) {
                        continue;
                    }

                    clearstatcache(true, $path . '/' . $marker);
                    $time = @filemtime($path . '/' . $marker);

                    if ($time === false) {
                        continue;
                    }

                    if ($best === null || $time > $bestTime || ($time === $bestTime && strcmp($name, basename($best)) < 0)) {
                        $best = $path;
                        $bestTime = $time;
                    }
                }
            }

            return $best;
        }

        /**
         * @param string $siteRoot
         * @param string $token
         * @param int $now
         * @return string
         * @throws UmbrellaRestoreV5RunnerFailure RUNTIME_UNAVAILABLE
         */
        public static function create($siteRoot, $token, $now)
        {
            $path = self::parentFor($siteRoot) . '/' . self::NAME_PREFIX . $token;

            if (!@mkdir($path, UmbrellaRestoreV5FileMode::RUNNER_DIR) && !UmbrellaRestoreV5Tree::isOwnedDirectory($path)) {
                throw new UmbrellaRestoreV5RunnerFailure('RUNTIME_UNAVAILABLE');
            }

            @chmod($path, UmbrellaRestoreV5FileMode::RUNNER_DIR);
            self::protect($path);

            $marker = $path . '/' . self::marker($siteRoot);

            if (@file_put_contents($marker, '') === false) {
                throw new UmbrellaRestoreV5RunnerFailure('RUNTIME_UNAVAILABLE');
            }

            @chmod($marker, UmbrellaRestoreV5FileMode::RUNNER_FILE);
            @touch($marker, $now);

            return $path;
        }

        /**
         * Empty index.php, .htaccess and web.config that keep the web server out.
         *
         * @param string $directory
         */
        public static function protect($directory)
        {
            $files = [
                'index.php' => '',
                '.htaccess' => self::HTACCESS,
                'web.config' => self::WEB_CONFIG,
            ];

            foreach ($files as $name => $content) {
                if (!file_exists($directory . '/' . $name)) {
                    @file_put_contents($directory . '/' . $name, $content);
                }
            }
        }

        /**
         * @param string $directory
         * @return array
         */
        public static function children($directory)
        {
            $names = @scandir($directory);

            if ($names === false) {
                return [];
            }

            return array_values(array_diff($names, ['.', '..']));
        }
    }
endif;

if (!class_exists('UmbrellaRestoreV5Scope', false)):
    class UmbrellaRestoreV5Scope
    {
        const ID_PATTERN = '/^[A-Za-z0-9_-]{1,64}$/D';
        const FINGERPRINT_PATTERN = '/^[0-9a-f]{64}$/D';
        const OPTIONAL_MEMBERS = ['restorationId', 'runId', 'mirror', 'manifestFingerprint'];
        const UPDATE_MEMBERS = ['projectId', 'host', 'type', 'slug'];
        const UPDATE_TYPES = ['plugin' => 'plugins', 'theme' => 'themes'];
        const SLUG_PATTERN = '/^[^\/\\\\\x00-\x1f\x7f]{1,255}$/D';
        const RESERVED_SUFFIXES = ['.umbrella-disabled', '-replaced'];
        const KIND_RESTORE = 'restore';
        const KIND_UPDATE = 'update';
        const KIND_CLOSED = 'closed';

        /**
         * A member present but malformed fails even when the action does not need it.
         */
        const STRICT_EXTRA_MEMBERS = true;

        /**
         * @param string $action
         * @param array $body Decoded JSON object
         * @param array $key Parsed key file
         * @param string $kind restore, update or closed (projectId and host only), given by the domain of the action
         * @return array|null The scope members of the request, or null when the scope does not hold
         */
        public static function check($action, array $body, array $key, $kind)
        {
            if (!isset($body['projectId']) || !is_int($body['projectId']) || $body['projectId'] !== $key['projectId']) {
                return null;
            }

            if (!isset($body['host']) || !is_string($body['host']) || $body['host'] !== $key['host']) {
                return null;
            }

            $scope = ['projectId' => $body['projectId'], 'host' => $body['host']];

            if ($kind === self::KIND_UPDATE) {
                return self::updateScope($action, $body, $scope);
            }

            if ($kind === self::KIND_CLOSED) {
                return count($body) === 2 ? $scope : null;
            }

            $required = self::required($action);

            foreach (self::OPTIONAL_MEMBERS as $member) {
                if (!array_key_exists($member, $body)) {
                    if (in_array($member, $required, true)) {
                        return null;
                    }

                    continue;
                }

                if (!self::wellFormed($member, $body[$member])) {
                    if (in_array($member, $required, true) || self::STRICT_EXTRA_MEMBERS) {
                        return null;
                    }

                    continue;
                }

                $scope[$member] = $body[$member];
            }

            return $scope;
        }

        /**
         * @param string $action
         * @return array Members needed on top of projectId and host
         */
        public static function required($action)
        {
            switch ($action) {
                case 'restore.start':
                case 'restore.stream':
                    return ['restorationId', 'runId', 'mirror'];
                case 'restore.verify_files':
                case 'restore.commit':
                    return ['restorationId', 'runId', 'manifestFingerprint'];
                case 'restore.status':
                case 'restore.report':
                case 'restore.import_database':
                case 'restore.verify_database':
                case 'restore.post_commit_check':
                case 'restore.rollback':
                case 'paper.discard':
                    return ['restorationId', 'runId'];
                default:
                    return [];
            }
        }

        /**
         * One directory name under plugins/ or themes/, never one of the names the update actions give to a copy.
         *
         * @param mixed $slug
         * @return bool
         */
        public static function isSlug($slug)
        {
            if (!is_string($slug) || preg_match(self::SLUG_PATTERN, $slug) !== 1 || rtrim($slug, ' .') === '') {
                return false;
            }

            foreach (self::RESERVED_SUFFIXES as $suffix) {
                if (substr($slug, -strlen($suffix)) === $suffix) {
                    return false;
                }
            }

            return true;
        }

        /**
         * update.status takes type and slug together or neither, the other update actions need both.
         *
         * @param string $action
         * @param array $body
         * @param array $scope
         * @return array|null
         */
        protected static function updateScope($action, array $body, array $scope)
        {
            foreach (array_keys($body) as $member) {
                if (!in_array((string) $member, self::UPDATE_MEMBERS, true)) {
                    return null;
                }
            }

            if (array_key_exists('type', $body) !== array_key_exists('slug', $body)) {
                return null;
            }

            if (!array_key_exists('type', $body)) {
                return $action === 'update.status' ? $scope : null;
            }

            if (!is_string($body['type']) || !isset(self::UPDATE_TYPES[$body['type']]) || !self::isSlug($body['slug'])) {
                return null;
            }

            return $scope + ['type' => $body['type'], 'slug' => $body['slug']];
        }

        /**
         * @param mixed $mirror
         * @return bool
         */
        public static function isMirror($mirror)
        {
            if (!is_array($mirror) || count($mirror) !== 3 || !isset($mirror['host'], $mirror['port'], $mirror['transport'])) {
                return false;
            }

            return is_string($mirror['host']) && $mirror['host'] !== ''
                && is_int($mirror['port']) && $mirror['port'] >= 1 && $mirror['port'] <= 65535
                && ($mirror['transport'] === 'ssl' || $mirror['transport'] === 'tcp');
        }

        /**
         * @param array $mirror
         * @param array $allowed
         * @return bool
         */
        public static function isAllowedMirror(array $mirror, array $allowed)
        {
            foreach ($allowed as $candidate) {
                if (is_array($candidate)
                    && isset($candidate['host'], $candidate['port'], $candidate['transport'])
                    && $candidate['host'] === $mirror['host']
                    && $candidate['port'] === $mirror['port']
                    && $candidate['transport'] === $mirror['transport']
                ) {
                    return true;
                }
            }

            return false;
        }

        /**
         * @param string $member
         * @param mixed $value
         * @return bool
         */
        protected static function wellFormed($member, $value)
        {
            switch ($member) {
                case 'restorationId':
                case 'runId':
                    return is_string($value) && preg_match(self::ID_PATTERN, $value) === 1;
                case 'manifestFingerprint':
                    return is_string($value) && preg_match(self::FINGERPRINT_PATTERN, $value) === 1;
                case 'mirror':
                    return self::isMirror($value);
                default:
                    return false;
            }
        }
    }
endif;

if (!class_exists('UmbrellaRestoreV5SignatureVerifier', false)):
    class UmbrellaRestoreV5SignatureVerifier
    {
        /**
         * @var string|null
         */
        protected $sodiumCompatAutoload;

        /**
         * @var bool
         */
        protected $useExtension;

        /**
         * @param string|null $sodiumCompatAutoload Loaded only when the sodium extension is missing
         * @param bool $useExtension False makes the tests run the sodium_compat path
         */
        public function __construct($sodiumCompatAutoload = null, $useExtension = true)
        {
            $this->sodiumCompatAutoload = $sodiumCompatAutoload;
            $this->useExtension = $useExtension;
        }

        /**
         * @param array $request method, path, query, headers (lower case names), body
         * @param array $key Parsed key file
         * @param int $now
         * @return bool
         */
        public function verify(array $request, array $key, $now)
        {
            $headers = $request['headers'];
            $signed = UmbrellaRestoreV5HeaderGate::signatureBytes($headers);

            if ($signed === null || !UmbrellaRestoreV5HeaderGate::isFresh($headers, $now)) {
                return false;
            }

            if (!isset($headers['x-umbrella-keyid']) || !is_string($headers['x-umbrella-keyid'])
                || !hash_equals($key['keyId'], $headers['x-umbrella-keyid'])
            ) {
                return false;
            }

            $canonical = UmbrellaRestoreV5Canonical::build(
                $request['method'],
                $request['path'],
                $request['query'],
                isset($headers['x-action']) ? (string) $headers['x-action'] : '',
                (string) $request['body'],
                $headers['x-umbrella-timestamp'],
                isset($headers['x-umbrella-nonce']) ? (string) $headers['x-umbrella-nonce'] : ''
            );

            return $this->ed25519($signed, $canonical, $key['publicKeyBytes']);
        }

        /**
         * @param string $signed
         * @param string $message
         * @param string $publicKey
         * @return bool
         */
        protected function ed25519($signed, $message, $publicKey)
        {
            if ($this->useExtension && function_exists('sodium_crypto_sign_verify_detached')) {
                try {
                    return sodium_crypto_sign_verify_detached($signed, $message, $publicKey);
                } catch (Throwable $error) {
                    return false;
                }
            }

            if (!class_exists('ParagonIE_Sodium_Compat', false)
                && is_string($this->sodiumCompatAutoload)
                && is_readable($this->sodiumCompatAutoload)
            ) {
                require_once $this->sodiumCompatAutoload;
            }

            if (!class_exists('ParagonIE_Sodium_Compat', false)) {
                return false;
            }

            try {
                return ParagonIE_Sodium_Compat::crypto_sign_verify_detached($signed, $message, $publicKey);
            } catch (Throwable $error) {
                return false;
            }
        }
    }
endif;

if (!class_exists('UmbrellaRestoreV5SiteRoot', false)):
    class UmbrellaRestoreV5SiteRoot
    {
        const MAX_LEVELS = 8;
        const LAYOUTS = ['', '/wp', '/wordpress'];

        /**
         * Walks up from the gateway directory to the first ancestor that holds wp-settings.php, directly
         * or in a "wp" or "wordpress" subdirectory. Flywheel, Pressable and WordPress.com layouts are not
         * recognised in lot 1.
         *
         * @param string $directory
         * @return string|null Real path without trailing slash
         */
        public static function find($directory)
        {
            $current = $directory;

            for ($level = 0; $level < self::MAX_LEVELS; $level++) {
                foreach (self::LAYOUTS as $layout) {
                    if (is_file($current . $layout . '/wp-settings.php')) {
                        $real = realpath($current . $layout);

                        return $real === false ? null : rtrim($real, '/');
                    }
                }

                $parent = dirname($current);

                if ($parent === $current) {
                    return null;
                }

                $current = $parent;
            }

            return null;
        }
    }
endif;

if (!class_exists('UmbrellaRestoreV5Sweeper', false)):
    class UmbrellaRestoreV5Sweeper
    {
        const NAME_PATTERN = '/^umb_(runtime|staging|rollback)-([0-9a-f]{32})$/D';
        const ORPHAN_SECONDS = 86400;
        const TABLE_KINDS = ['umbs', 'umbp', 'umbo'];

        /**
         * Removes the expired runner directories next to the site root and inside it, then the tables of the
         * tokens left without any directory, then the runner files of the site root older than the orphan delay.
         * The runtime directory of the request goes only when its run has an expired lease and nobody holds the run
         * lock. The runner file that serves the request is never touched, nor any runner file while the run of the
         * site holds its lease.
         *
         * @param UmbrellaRestoreV5RunContext $context
         * @return string[] Removed paths
         */
        public static function sweep(UmbrellaRestoreV5RunContext $context)
        {
            $now = $context->now();
            $current = $context->runtimeDir();
            $found = self::find($context->siteRoot(), $current);
            $expiredRuntimes = [];
            $lock = null;

            foreach ($found as $entry) {
                if ($entry['kind'] !== 'runtime') {
                    continue;
                }

                if (!$entry['current'] && self::runtimeExpired($entry['path'], $now)) {
                    $expiredRuntimes[$entry['token']] = true;
                } elseif ($entry['current'] && self::runExpired($entry['path'], $now)) {
                    $lock = self::lockRun($entry['path']);

                    if ($lock !== null) {
                        $expiredRuntimes[$entry['token']] = true;
                    }
                }
            }

            try {
                return self::removeExpired($context, $found, $expiredRuntimes, $now);
            } finally {
                if ($lock !== null) {
                    flock($lock, LOCK_UN);
                    fclose($lock);
                }
            }
        }

        /**
         * @param UmbrellaRestoreV5RunContext $context
         * @param array[] $found
         * @param array $expiredRuntimes token => true
         * @param int $now
         * @return string[] Removed paths
         */
        protected static function removeExpired(UmbrellaRestoreV5RunContext $context, array $found, array $expiredRuntimes, $now)
        {
            $doomed = [];
            $kept = [];

            foreach ($found as $entry) {
                if (self::expired($entry, $found, $expiredRuntimes, $now)) {
                    $doomed[] = $entry;
                } else {
                    $kept[$entry['token']] = true;
                }
            }

            $tokens = [];

            foreach ($doomed as $entry) {
                if (!isset($kept[$entry['token']])) {
                    $tokens[$entry['token']] = true;
                }
            }

            UmbrellaRestoreV5RunTables::drop($context->siteRoot(), array_keys($tokens), self::TABLE_KINDS);

            $removed = [];

            foreach ($doomed as $entry) {
                if (UmbrellaRestoreV5Tree::remove($entry['path'])) {
                    $removed[] = $entry['path'];
                }
            }

            return array_merge($removed, self::sweepRunners($context, $now));
        }

        /**
         * @param UmbrellaRestoreV5RunContext $context
         * @param int $now
         * @return string[] Removed paths
         */
        protected static function sweepRunners(UmbrellaRestoreV5RunContext $context, $now)
        {
            $lease = $context->journal()->get('run.lease');

            if (is_int($lease) && $lease >= $now) {
                return [];
            }

            $siteRoot = $context->siteRoot();
            $serving = realpath((string) $context->value('runnerFile', ''));
            $removed = [];

            foreach (UmbrellaRestoreV5Runtime::children($siteRoot) as $name) {
                $path = $siteRoot . '/' . $name;

                if (!UmbrellaRestoreV5Entry::isRootName($name) || is_link($path) || !is_file($path)
                    || realpath($path) === $serving || !self::olderThanOrphanDelay($path, $now)
                ) {
                    continue;
                }

                if (@unlink($path)) {
                    $removed[] = $path;
                }
            }

            return $removed;
        }

        /**
         * @param string $siteRoot
         * @param string $current
         * @return array[] {path, kind, token, current}
         */
        protected static function find($siteRoot, $current)
        {
            $found = [];

            foreach (array_unique([dirname($siteRoot), $siteRoot]) as $parent) {
                foreach (UmbrellaRestoreV5Runtime::children($parent) as $name) {
                    $path = $parent . '/' . $name;

                    if (preg_match(self::NAME_PATTERN, $name, $parts) !== 1 || !UmbrellaRestoreV5Tree::isOwnedDirectory($path)) {
                        continue;
                    }

                    $found[] = ['path' => $path, 'kind' => $parts[1], 'token' => $parts[2], 'current' => $path === $current];
                }
            }

            return $found;
        }

        /**
         * @param array $entry
         * @param array[] $found
         * @param array $expiredRuntimes token => true
         * @param int $now
         * @return bool
         */
        protected static function expired(array $entry, array $found, array $expiredRuntimes, $now)
        {
            if ($entry['current']) {
                return isset($expiredRuntimes[$entry['token']]);
            }

            if ($entry['kind'] === 'runtime' || isset($expiredRuntimes[$entry['token']])) {
                return isset($expiredRuntimes[$entry['token']]);
            }

            foreach ($found as $other) {
                if ($other['kind'] === 'runtime' && $other['token'] === $entry['token']) {
                    return false;
                }
            }

            return self::olderThanOrphanDelay($entry['path'], $now);
        }

        /**
         * @param string $path
         * @param int $now
         * @return bool
         */
        protected static function runtimeExpired($path, $now)
        {
            $raw = @file_get_contents($path . '/' . UmbrellaRestoreV5FileJournal::STATE_FILE);
            $state = $raw === false ? null : json_decode($raw, true);

            if (!is_array($state)) {
                return self::olderThanOrphanDelay($path, $now);
            }

            $lease = isset($state['run']['lease']) ? $state['run']['lease'] : null;

            return is_int($lease) && $lease < $now;
        }

        /**
         * @param string $path
         * @param int $now
         * @return bool
         */
        protected static function runExpired($path, $now)
        {
            $raw = @file_get_contents($path . '/' . UmbrellaRestoreV5FileJournal::STATE_FILE);
            $state = $raw === false ? null : json_decode($raw, true);

            return is_array($state)
                && isset($state['run']['runId'], $state['run']['lease'])
                && is_int($state['run']['lease'])
                && $state['run']['lease'] < $now;
        }

        /**
         * @param string $path
         * @return resource|null
         */
        protected static function lockRun($path)
        {
            $lock = @fopen($path . '/' . UmbrellaRestoreV5Dispatcher::LOCK_FILE, 'c');

            if ($lock === false) {
                return null;
            }

            if (!flock($lock, LOCK_EX | LOCK_NB)) {
                fclose($lock);

                return null;
            }

            return $lock;
        }

        /**
         * @param string $path
         * @param int $now
         * @return bool
         */
        protected static function olderThanOrphanDelay($path, $now)
        {
            clearstatcache(true, $path);
            $time = @filemtime($path);

            return $time !== false && $time < $now - self::ORPHAN_SECONDS;
        }
    }
endif;

if (!class_exists('UmbrellaRestoreV5TableName', false)):
    class UmbrellaRestoreV5TableName
    {
        const PATTERN = '/^(umbs|umbp|umbo)_[0-9a-f]{32}_[A-Za-z0-9_]+$/D';
        const MAX_LENGTH = 64;
        const LIVE_PATTERN = '/^[A-Za-z0-9_]{1,64}$/D';
        const KEPT_LIVE_LENGTH = 26;
        const TRUNCATED_LIVE_LENGTH = 17;
        const HASH_LENGTH = 8;
        const TOKEN_LABEL = 'umbrella-restore-v5/tables';

        /**
         * @param string $kind "s" for the REAL shadow, "p" for the paper, "o" for the old table
         * @param string $token
         * @param string $live
         * @return string
         * @throws UmbrellaRestoreV5RunnerFailure DB_NAME_INVALID
         */
        public static function shadow($kind, $token, $live)
        {
            if (!in_array($kind, ['s', 'p', 'o'], true) || !is_string($live) || !preg_match(self::LIVE_PATTERN, $live)) {
                throw new UmbrellaRestoreV5RunnerFailure('DB_NAME_INVALID');
            }

            $prefix = 'umb' . $kind . '_' . self::tokenFor($token) . '_';

            if (strlen($live) <= self::KEPT_LIVE_LENGTH) {
                return $prefix . $live;
            }

            return $prefix . substr($live, 0, self::TRUNCATED_LIVE_LENGTH) . '_'
                . substr(hash('sha256', $live), 0, self::HASH_LENGTH);
        }

        /**
         * @param string $token The token of the runtime directory
         * @return string The 32 hex characters that follow the kind in the table names of the run
         */
        public static function tokenFor($token)
        {
            return substr(hash_hmac('sha256', self::TOKEN_LABEL, (string) $token), 0, 32);
        }

        /**
         * @param string $name
         * @return bool
         */
        public static function isRunTable($name)
        {
            return is_string($name) && strlen($name) <= self::MAX_LENGTH && preg_match(self::PATTERN, $name) === 1;
        }

        /**
         * @param string $name A name that passes isRunTable()
         * @return string
         */
        public static function tokenOf($name)
        {
            return substr($name, 5, 32);
        }
    }
endif;

if (!class_exists('UmbrellaRestoreV5Tree', false)):
    class UmbrellaRestoreV5Tree
    {
        /**
         * Removes a file, a link or a directory tree. A link is removed as a link, never entered. A directory owned
         * by another user is never entered: in a shared sticky parent its owner could swap it for a link to the site
         * between the listing and the unlinks, and every unlink would land in the site.
         *
         * @param string $path
         * @return bool
         */
        public static function remove($path)
        {
            clearstatcache(true, $path);
            $stat = @lstat($path);

            if ($stat === false) {
                return true;
            }

            if (!self::isDirectoryMode($stat)) {
                return @unlink($path);
            }

            if (!self::ownedByProcess($stat)) {
                return false;
            }

            foreach (UmbrellaRestoreV5Runtime::children($path) as $name) {
                self::remove($path . '/' . $name);
            }

            return @rmdir($path);
        }

        /**
         * A directory, not a link, owned by the user PHP runs as: nobody else can rename or swap it in a sticky parent.
         *
         * @param string $path
         * @return bool
         */
        public static function isOwnedDirectory($path)
        {
            clearstatcache(true, $path);
            $stat = @lstat($path);

            return $stat !== false && self::isDirectoryMode($stat) && self::ownedByProcess($stat);
        }

        /**
         * @param array $stat
         * @return bool
         */
        private static function isDirectoryMode(array $stat)
        {
            return ($stat['mode'] & 0170000) === 0040000;
        }

        /**
         * @param array $stat
         * @return bool
         */
        private static function ownedByProcess(array $stat)
        {
            $uid = self::processUid();

            return $uid === null || $stat['uid'] === $uid;
        }

        /**
         * The effective uid, not getmyuid() (the owner of this script file, often the FTP account). Without posix,
         * the owner of a file this process creates. Null when neither works: ownership is then not checked.
         *
         * @return int|null
         */
        private static function processUid()
        {
            static $uid = false;

            if ($uid !== false) {
                return $uid;
            }

            if (function_exists('posix_geteuid')) {
                return $uid = posix_geteuid();
            }

            $probe = @tempnam(sys_get_temp_dir(), 'umb');
            $owner = $probe === false ? false : @fileowner($probe);

            if ($probe !== false) {
                @unlink($probe);
            }

            return $uid = $owner === false ? null : $owner;
        }
    }
endif;

if (!class_exists('UmbrellaRestoreV5UpdateSite', false)):
    /**
     * The directories the update actions read and rename, under the wp-content directory that holds the key file of
     * the gateway. Plain PHP: these actions run when WordPress may not load.
     */
    class UmbrellaRestoreV5UpdateSite
    {
        const TEMP_DIRECTORY = 'umbrella-upgrade-temp-backup';
        const MANIFEST = '.umbrella-backup-manifest.json';
        const MANIFEST_VERSION = 2;
        const DISABLED_SUFFIX = '.umbrella-disabled';
        const REPLACED_SUFFIX = '-replaced';
        const STAGING_MARKER = '.partial-';
        const SHA256_PATTERN = '/^[0-9a-f]{64}$/D';

        /**
         * @param UmbrellaRestoreV5RequestContext $context
         * @return string
         * @throws UmbrellaRestoreV5RunnerFailure
         */
        public static function contentDir(UmbrellaRestoreV5RequestContext $context)
        {
            $directory = realpath(dirname($context->value('keyPath'), 2));

            if ($directory === false || !is_dir($directory)) {
                throw new UmbrellaRestoreV5RunnerFailure('PATH_REFUSED');
            }

            return $directory;
        }

        /**
         * @param string $contentDir Real path of wp-content
         * @param string[] $segments Fixed names and checked slugs, never a separator
         * @return string The path, which may not exist, with no link on the way from wp-content
         * @throws UmbrellaRestoreV5RunnerFailure
         */
        public static function path($contentDir, array $segments)
        {
            clearstatcache();
            $path = $contentDir;

            foreach ($segments as $segment) {
                $path .= '/' . $segment;

                if (is_link($path)) {
                    throw new UmbrellaRestoreV5RunnerFailure('PATH_REFUSED');
                }
            }

            if (file_exists($path) && realpath($path) !== $path) {
                throw new UmbrellaRestoreV5RunnerFailure('PATH_REFUSED');
            }

            return $path;
        }

        /**
         * The live and the disabled directory of the plugin of update.disable and update.enable.
         *
         * @param UmbrellaRestoreV5RequestContext $context
         * @return array {live, disabled}
         * @throws UmbrellaRestoreV5RunnerFailure INVALID_BODY for a theme, RESTORATION_RUNNING
         */
        public static function pluginPaths(UmbrellaRestoreV5RequestContext $context)
        {
            $scope = $context->scope();

            if ($scope['type'] !== 'plugin') {
                throw new UmbrellaRestoreV5RunnerFailure('INVALID_BODY');
            }

            if (self::restorationRunning($context->siteRoot(), $context->now())) {
                throw new UmbrellaRestoreV5RunnerFailure('RESTORATION_RUNNING');
            }

            $contentDir = self::contentDir($context);

            return [
                'live' => self::path($contentDir, ['plugins', $scope['slug']]),
                'disabled' => self::path($contentDir, ['plugins', $scope['slug'] . self::DISABLED_SUFFIX]),
            ];
        }

        /**
         * Reads the journal of the runtime next to the site, never writes it. Only a started run holds the update
         * actions: a ping, a deposit or a preflight also set a lease, on a runtime whose run.runId stays null.
         *
         * @param string $siteRoot
         * @param int $now
         * @return bool
         */
        public static function restorationRunning($siteRoot, $now)
        {
            $runtimeDir = UmbrellaRestoreV5Runtime::discover($siteRoot);

            if ($runtimeDir === null) {
                return false;
            }

            $state = json_decode((string) @file_get_contents($runtimeDir . '/' . UmbrellaRestoreV5Runtime::STATE_FILE), true);

            return isset($state['run']['runId'], $state['run']['lease']) && (int) $state['run']['lease'] >= $now;
        }

        /**
         * A temp backup is complete when its v2 manifest lists every file it holds, keyed by the rawurlencode of its
         * relative path, with the sha256 of its content.
         *
         * @param string $directory
         * @return string|null The reason, or null when complete
         */
        public static function backupIncompleteReason($directory)
        {
            clearstatcache();
            $manifestPath = $directory . '/' . self::MANIFEST;

            if (is_link($directory) || is_link($manifestPath)) {
                return 'link_refused';
            }

            if (!is_file($manifestPath)) {
                return 'no_manifest';
            }

            $manifest = self::manifest($directory);

            if ($manifest === null || !isset($manifest['files'], $manifest['bytes'])) {
                return 'unreadable_manifest';
            }

            if (!isset($manifest['manifest_version'], $manifest['sha256'])
                || $manifest['manifest_version'] !== self::MANIFEST_VERSION
                || !is_array($manifest['sha256'])
            ) {
                return 'no_hashes';
            }

            $files = [];
            $reason = self::listFiles($directory, '', $files);

            if ($reason !== null) {
                return $reason;
            }

            $expected = $manifest['sha256'];
            $keys = [];

            foreach (array_keys($files) as $relativePath) {
                $keys[rawurlencode((string) $relativePath)] = $relativePath;
            }

            if (count($files) !== (int) $manifest['files']
                || array_sum($files) !== (int) $manifest['bytes']
                || array_diff_key($keys, $expected) !== []
                || array_diff_key($expected, $keys) !== []
            ) {
                return 'content_mismatch';
            }

            foreach ($keys as $key => $relativePath) {
                $hash = $expected[$key];

                if (!is_string($hash)
                    || preg_match(self::SHA256_PATTERN, $hash) !== 1
                    || hash_file('sha256', $directory . '/' . $relativePath) !== $hash
                ) {
                    return 'hash_mismatch';
                }
            }

            return null;
        }

        /**
         * @param string $directory
         * @return array|null
         */
        public static function manifest($directory)
        {
            $manifest = json_decode((string) @file_get_contents($directory . '/' . self::MANIFEST), true);

            return is_array($manifest) ? $manifest : null;
        }

        /**
         * @param string $directory
         * @param string $prefix
         * @param array $files relative path => size
         * @return string|null A reason when the tree holds a link or an entry that is neither a file nor a directory
         */
        protected static function listFiles($directory, $prefix, array &$files)
        {
            $names = @scandir($directory);

            if ($names === false) {
                return 'content_mismatch';
            }

            foreach ($names as $name) {
                if ($name === '.' || $name === '..' || ($prefix === '' && $name === self::MANIFEST)) {
                    continue;
                }

                $path = $directory . '/' . $name;

                if (is_link($path)) {
                    return 'link_refused';
                }

                if (is_dir($path)) {
                    $reason = self::listFiles($path, $prefix . $name . '/', $files);

                    if ($reason !== null) {
                        return $reason;
                    }

                    continue;
                }

                if (!is_file($path)) {
                    return 'content_mismatch';
                }

                $files[$prefix . $name] = (int) filesize($path);
            }

            return null;
        }
    }
endif;

if (!class_exists('UmbrellaRestoreV5WpConfig', false)):
    class UmbrellaRestoreV5WpConfig
    {
        const FILE = 'wp-config.php';
        const CREDENTIALS = ['DB_NAME', 'DB_USER', 'DB_PASSWORD', 'DB_HOST'];
        const PREFIX_VARIABLE = '$table_prefix';
        const SKIPPED_TOKENS = [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT];

        /**
         * The WordPress rule: the site root, else its parent when the parent is not another install.
         *
         * @param string $siteRoot
         * @return string|null
         */
        public static function locate($siteRoot)
        {
            $own = $siteRoot . '/' . self::FILE;

            if (is_file($own)) {
                return $own;
            }

            $parent = dirname($siteRoot);

            if (is_file($parent . '/' . self::FILE) && !file_exists($parent . '/wp-settings.php')) {
                return $parent . '/' . self::FILE;
            }

            return null;
        }

        /**
         * Tokenises wp-config.php without running it and keeps the string literals only.
         *
         * @param string $siteRoot
         * @return array {defines: name => string|null, tablePrefix: string|null}
         */
        public static function read($siteRoot)
        {
            $path = self::locate($siteRoot);
            $source = $path === null ? false : @file_get_contents($path);

            if ($source === false) {
                return ['defines' => [], 'tablePrefix' => null];
            }

            return self::parse($source);
        }

        /**
         * @param string $source
         * @return array {defines: name => string|null, tablePrefix: string|null}
         */
        public static function parse($source)
        {
            $tokens = self::meaningful(@token_get_all($source));
            $defines = [];
            $tablePrefix = null;
            $prefixSeen = false;
            $count = count($tokens);

            for ($i = 0; $i < $count; $i++) {
                if (self::isDefineCall($tokens, $i)) {
                    $name = self::literal($tokens[$i + 2]);

                    if ($name !== null && !array_key_exists($name, $defines)) {
                        $defines[$name] = self::valueAt($tokens, $i + 4, ')');
                    }

                    continue;
                }

                if (!$prefixSeen && self::isPrefixAssignment($tokens, $i)) {
                    $prefixSeen = true;
                    $tablePrefix = self::valueAt($tokens, $i + 2, ';');
                }
            }

            return ['defines' => $defines, 'tablePrefix' => $tablePrefix];
        }

        /**
         * @param array $parsed
         * @return array|null name, user, password, host
         */
        public static function credentials(array $parsed)
        {
            $values = [];

            foreach (self::CREDENTIALS as $name) {
                if (!isset($parsed['defines'][$name])) {
                    return null;
                }

                $values[$name] = $parsed['defines'][$name];
            }

            return [
                'name' => $values['DB_NAME'],
                'user' => $values['DB_USER'],
                'password' => $values['DB_PASSWORD'],
                'host' => $values['DB_HOST'],
            ];
        }

        /**
         * @param array $tokens
         * @return array
         */
        protected static function meaningful(array $tokens)
        {
            return array_values(array_filter($tokens, function ($token) {
                return !is_array($token) || !in_array($token[0], self::SKIPPED_TOKENS, true);
            }));
        }

        /**
         * @param array $tokens
         * @param int $i
         * @return bool
         */
        protected static function isDefineCall(array $tokens, $i)
        {
            if (!is_array($tokens[$i]) || $tokens[$i][0] !== T_STRING || strtolower($tokens[$i][1]) !== 'define') {
                return false;
            }

            $previous = $i > 0 ? $tokens[$i - 1] : null;

            if (is_array($previous) && in_array($previous[0], [T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION], true)) {
                return false;
            }

            return isset($tokens[$i + 3]) && $tokens[$i + 1] === '(' && $tokens[$i + 3] === ',';
        }

        /**
         * @param array $tokens
         * @param int $i
         * @return bool
         */
        protected static function isPrefixAssignment(array $tokens, $i)
        {
            return is_array($tokens[$i]) && $tokens[$i][0] === T_VARIABLE && $tokens[$i][1] === self::PREFIX_VARIABLE
                && isset($tokens[$i + 1]) && $tokens[$i + 1] === '=';
        }

        /**
         * @param array $tokens
         * @param int $i
         * @param string $end
         * @return string|null The literal at $i when the expression is that literal alone
         */
        protected static function valueAt(array $tokens, $i, $end)
        {
            if (!isset($tokens[$i], $tokens[$i + 1]) || $tokens[$i + 1] !== $end) {
                return null;
            }

            return self::literal($tokens[$i]);
        }

        /**
         * @param mixed $token
         * @return string|null
         */
        protected static function literal($token)
        {
            if (!is_array($token) || $token[0] !== T_CONSTANT_ENCAPSED_STRING) {
                return null;
            }

            $inner = substr($token[1], 1, -1);

            if ($token[1][0] === "'") {
                return str_replace(['\\\\', "\\'"], ['\\', "'"], $inner);
            }

            return stripcslashes($inner);
        }
    }
endif;

if (!class_exists('UmbrellaRestoreV5SitePathGuard', false)):
    class UmbrellaRestoreV5SitePathGuard implements UmbrellaRestoreV5PathGuard
    {
        const MAX_PATH_BYTES = 1024;
        const MAX_SEGMENT_BYTES = 255;
        const RUN_DIRECTORY_PATTERN = '/^umb_(runtime|staging|rollback)-/i';

        protected $siteRoot;

        /**
         * @param string $siteRoot absolute, without trailing slash
         */
        public function __construct($siteRoot)
        {
            $this->siteRoot = $siteRoot;
        }

        /**
         * @param string $relativePath
         * @return string
         */
        public function resolveTarget($relativePath)
        {
            if (!$this->isSafe($relativePath)) {
                throw new UmbrellaRestoreV5RunnerFailure('PATH_REFUSED', ['path' => $relativePath]);
            }

            return $this->siteRoot . '/' . $relativePath;
        }

        /**
         * @param string $root
         * @param string $absolutePath
         * @return void
         */
        public function assertNoSymlinkBetween($root, $absolutePath)
        {
            $prefix = $root . '/';

            if (strpos($absolutePath, $prefix) !== 0) {
                throw new UmbrellaRestoreV5RunnerFailure('PATH_REFUSED');
            }

            $current = $root;

            foreach (explode('/', substr($absolutePath, strlen($prefix))) as $segment) {
                $current .= '/' . $segment;

                if ($segment === '' || $segment === '.' || $segment === '..' || is_link($current)) {
                    throw new UmbrellaRestoreV5RunnerFailure('PATH_REFUSED');
                }

                if (!file_exists($current)) {
                    return;
                }
            }
        }

        /**
         * @param mixed $path
         * @return bool
         */
        protected function isSafe($path)
        {
            if (!is_string($path) || $path === '' || strlen($path) > self::MAX_PATH_BYTES) {
                return false;
            }

            if (!preg_match('//u', $path) || preg_match('/[\x00-\x1f\\\\]/', $path) || preg_match('/^[A-Za-z]:/', $path)) {
                return false;
            }

            $segments = explode('/', $path);

            foreach ($segments as $segment) {
                if ($segment === '' || $segment === '.' || $segment === '..' || strlen($segment) > self::MAX_SEGMENT_BYTES) {
                    return false;
                }
            }

            if (preg_match(self::RUN_DIRECTORY_PATTERN, $segments[0])) {
                return false;
            }

            return !(count($segments) === 1 && strtolower($segments[0]) === 'restore.php');
        }
    }
endif;

if (!class_exists('UmbrellaRestoreV5ManifestFingerprint', false)):
    class UmbrellaRestoreV5ManifestFingerprint
    {
        const PREFIX = "wpu-manifest-v1\n";

        protected $context;

        public function __construct()
        {
            $this->context = hash_init('sha256');
            hash_update($this->context, self::PREFIX);
        }

        /**
         * @param int $index
         * @param array $entry {path, size, mode, hash, kind}
         * @return void
         */
        public function add($index, array $entry)
        {
            hash_update($this->context, implode("\0", [
                (string) $index,
                $entry['kind'],
                $entry['path'],
                (string) $entry['size'],
                (string) $entry['mode'],
                $entry['hash'],
            ]) . "\n");
        }

        /**
         * @return string
         */
        public function finish()
        {
            return hash_final($this->context);
        }
    }
endif;

if (!class_exists('UmbrellaRestoreV5MirrorSocket', false)):
    class UmbrellaRestoreV5MirrorSocket
    {
        const MAX_FRAME_BYTES = 1048576;
        const MAX_HEADER_BYTES = 16384;
        const ACCEPT_GUID = '258EAFA5-E914-47DA-95CA-C5AB0DC11B85';
        const OPCODE_CONTINUATION = 0;
        const OPCODE_TEXT = 1;
        const OPCODE_BINARY = 2;
        const OPCODE_CLOSE = 8;
        const OPCODE_PING = 9;
        const OPCODE_PONG = 10;

        protected $stream;
        protected $buffer = '';
        protected $host;
        protected $port;

        /**
         * @param array $mirror {host, port, transport}
         * @param string[] $caBundles tried in order, each with peer verification
         * @param float $timeout
         * @throws UmbrellaRestoreV5RunnerFailure WS_CONNECT_FAILED or WS_TLS_FAILED
         */
        public function connect(array $mirror, array $caBundles, $timeout)
        {
            $this->host = $mirror['host'];
            $this->port = $mirror['port'];

            if ($mirror['transport'] === 'tcp') {
                $this->open($timeout);

                return;
            }

            foreach ($caBundles as $caBundle) {
                if (!is_file($caBundle) || !is_readable($caBundle)) {
                    continue;
                }

                $this->open($timeout);

                if (
                    $this->crypto([
                    'verify_peer' => true,
                    'verify_peer_name' => true,
                    'peer_name' => $this->host,
                    'allow_self_signed' => false,
                    'SNI_enabled' => true,
                    'cafile' => $caBundle,
                    ])
                ) {
                    return;
                }

                $this->drop();
            }

            throw new UmbrellaRestoreV5RunnerFailure('WS_TLS_FAILED');
        }

        /**
         * @param array $headers name => value
         * @param float $timeout
         * @return int the HTTP status, 0 when the answer is unreadable
         */
        public function upgrade(array $headers, $timeout)
        {
            $key = base64_encode(random_bytes(16));
            $hostHeader = strpos($this->host, ':') !== false ? '[' . $this->host . ']' : $this->host;
            $request = "GET / HTTP/1.1\r\n"
                . 'Host: ' . $hostHeader . ':' . $this->port . "\r\n"
                . "Upgrade: websocket\r\n"
                . "Connection: Upgrade\r\n"
                . 'Sec-WebSocket-Key: ' . $key . "\r\n"
                . "Sec-WebSocket-Version: 13\r\n";

            foreach ($headers as $name => $value) {
                $request .= $name . ': ' . $value . "\r\n";
            }

            if (!$this->writeAll($request . "\r\n")) {
                return 0;
            }

            $deadline = microtime(true) + $timeout;

            while (strpos($this->buffer, "\r\n\r\n") === false) {
                if (strlen($this->buffer) > self::MAX_HEADER_BYTES || !$this->fill($deadline)) {
                    return 0;
                }
            }

            $end = strpos($this->buffer, "\r\n\r\n");
            $lines = explode("\r\n", substr($this->buffer, 0, $end));
            $this->buffer = (string) substr($this->buffer, $end + 4);

            if (!preg_match('#^HTTP/1\.[01] ([0-9]{3})#', $lines[0], $match)) {
                return 0;
            }

            $status = (int) $match[1];

            if ($status !== 101) {
                return $status;
            }

            $expected = base64_encode(sha1($key . self::ACCEPT_GUID, true));

            foreach ($lines as $line) {
                $colon = strpos($line, ':');

                if ($colon !== false && strtolower(trim(substr($line, 0, $colon))) === 'sec-websocket-accept') {
                    return trim(substr($line, $colon + 1)) === $expected ? 101 : 0;
                }
            }

            return 0;
        }

        /**
         * @param float $timeout
         * @return array {type: "text"|"binary"|"timeout"|"closed", payload}
         * @throws UmbrellaRestoreV5RunnerFailure
         */
        public function readFrame($timeout)
        {
            $deadline = microtime(true) + max(0, $timeout);

            while (true) {
                $frame = $this->parseFrame();

                if ($frame === null) {
                    if (!$this->fill($deadline)) {
                        return ['type' => $this->stream === null ? 'closed' : 'timeout', 'payload' => null];
                    }
                    continue;
                }

                list($opcode, $payload) = $frame;

                if ($opcode === self::OPCODE_TEXT) {
                    return ['type' => 'text', 'payload' => $payload];
                }

                if ($opcode === self::OPCODE_BINARY) {
                    return ['type' => 'binary', 'payload' => $payload];
                }

                if ($opcode === self::OPCODE_PING) {
                    $this->send(self::OPCODE_PONG, $payload);
                    continue;
                }

                if ($opcode === self::OPCODE_CLOSE) {
                    $this->drop();

                    return ['type' => 'closed', 'payload' => null];
                }

                if ($opcode !== self::OPCODE_PONG) {
                    throw new UmbrellaRestoreV5RunnerFailure('FRAME_REFUSED');
                }
            }
        }

        /**
         * @param string $name
         * @param array $payload
         * @return bool false when the socket is gone
         */
        public function sendText($name, array $payload)
        {
            return $this->send(self::OPCODE_TEXT, $name . ':' . json_encode((object) $payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        }

        /**
         * @param int|null $code null drops the socket without a close frame
         * @return void
         */
        public function close($code = 1000)
        {
            if ($this->stream !== null && $code !== null) {
                $this->send(self::OPCODE_CLOSE, pack('n', $code));
            }

            $this->drop();
        }

        /**
         * @return bool
         */
        public function isOpen()
        {
            return $this->stream !== null;
        }

        protected function open($timeout)
        {
            $stream = $this->openTcp($this->host, $this->port, $timeout);

            if (!is_resource($stream)) {
                throw new UmbrellaRestoreV5RunnerFailure('WS_CONNECT_FAILED');
            }

            $this->stream = $stream;
            $this->buffer = '';
        }

        protected function crypto(array $options)
        {
            return $this->enableCrypto($this->stream, $options) === true;
        }

        /**
         * @return resource|false
         */
        protected function openTcp($host, $port, $timeout)
        {
            $target = strpos($host, ':') !== false ? '[' . $host . ']' : $host;

            return @stream_socket_client('tcp://' . $target . ':' . $port, $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT, stream_context_create());
        }

        protected function enableCrypto($stream, array $options)
        {
            foreach ($options as $name => $value) {
                stream_context_set_option($stream, 'ssl', $name, $value);
            }

            $method = STREAM_CRYPTO_METHOD_TLS_CLIENT;

            if (defined('STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT')) {
                $method |= STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT;
            }

            return @stream_socket_enable_crypto($stream, true, $method) === true;
        }

        protected function drop()
        {
            if ($this->stream !== null) {
                @fclose($this->stream);
            }

            $this->stream = null;
        }

        protected function fill($deadline)
        {
            if ($this->stream === null) {
                return false;
            }

            $remaining = $deadline - microtime(true);

            if ($remaining <= 0) {
                return false;
            }

            $seconds = (int) floor($remaining);
            stream_set_timeout($this->stream, $seconds, (int) (($remaining - $seconds) * 1000000));
            $chunk = @fread($this->stream, 65536);

            if (is_string($chunk) && $chunk !== '') {
                $this->buffer .= $chunk;

                return true;
            }

            $meta = stream_get_meta_data($this->stream);

            if (!empty($meta['timed_out'])) {
                return false;
            }

            if (feof($this->stream) || $chunk === false) {
                $this->drop();

                return false;
            }

            return true;
        }

        protected function parseFrame()
        {
            $available = strlen($this->buffer);

            if ($available < 2) {
                return null;
            }

            $first = ord($this->buffer[0]);
            $second = ord($this->buffer[1]);
            $opcode = $first & 0x0f;

            if (($first & 0x80) === 0 || $opcode === self::OPCODE_CONTINUATION || ($first & 0x70) !== 0 || ($second & 0x80) !== 0) {
                throw new UmbrellaRestoreV5RunnerFailure('FRAME_REFUSED');
            }

            $length = $second & 0x7f;
            $offset = 2;

            if ($length === 126) {
                if ($available < 4) {
                    return null;
                }
                $length = unpack('n', substr($this->buffer, 2, 2))[1];
                $offset = 4;
            } elseif ($length === 127) {
                if ($available < 10) {
                    return null;
                }
                $parts = unpack('N2', substr($this->buffer, 2, 8));

                if ($parts[1] !== 0) {
                    throw new UmbrellaRestoreV5RunnerFailure('FRAME_REFUSED');
                }
                $length = $parts[2];
                $offset = 10;
            }

            if ($length > self::MAX_FRAME_BYTES) {
                throw new UmbrellaRestoreV5RunnerFailure('FRAME_REFUSED');
            }

            if ($available < $offset + $length) {
                return null;
            }

            $payload = (string) substr($this->buffer, $offset, $length);
            $this->buffer = (string) substr($this->buffer, $offset + $length);

            return [$opcode, $payload];
        }

        protected function send($opcode, $payload)
        {
            if ($this->stream === null) {
                return false;
            }

            $length = strlen($payload);
            $frame = chr(0x80 | $opcode);

            if ($length < 126) {
                $frame .= chr(0x80 | $length);
            } elseif ($length < 65536) {
                $frame .= chr(0x80 | 126) . pack('n', $length);
            } else {
                $frame .= chr(0x80 | 127) . pack('NN', 0, $length);
            }

            $mask = random_bytes(4);
            $frame .= $mask . ($payload ^ str_pad('', $length, $mask));

            if (!$this->writeAll($frame)) {
                $this->drop();

                return false;
            }

            return true;
        }

        protected function writeAll($data)
        {
            $length = strlen($data);

            for ($written = 0; $written < $length;) {
                $count = @fwrite($this->stream, substr($data, $written));

                if ($count === false || $count === 0) {
                    return false;
                }

                $written += $count;
            }

            return true;
        }
    }
endif;

if (!class_exists('UmbrellaRestoreV5StagingWriter', false)):
    class UmbrellaRestoreV5StagingWriter
    {
        protected $temporaryPath;
        protected $targetPath;
        protected $size;
        protected $hash;
        protected $handle;
        protected $context;
        protected $received = 0;

        /**
         * @param string $temporaryPath file of the runtime directory that receives the bytes
         * @param string $targetPath final path, written by rename once the hash matches
         * @param int $size
         * @param string $hash SHA-256 in lowercase hexadecimal
         */
        public function __construct($temporaryPath, $targetPath, $size, $hash)
        {
            $this->temporaryPath = $temporaryPath;
            $this->targetPath = $targetPath;
            $this->size = $size;
            $this->hash = $hash;
        }

        /**
         * @return void
         * @throws UmbrellaRestoreV5RunnerFailure WRITE_FAILED
         */
        public function open()
        {
            $handle = @fopen($this->temporaryPath, 'xb');

            if ($handle === false) {
                @unlink($this->temporaryPath);
                $handle = @fopen($this->temporaryPath, 'xb');
            }

            if ($handle === false) {
                throw new UmbrellaRestoreV5RunnerFailure('WRITE_FAILED');
            }

            @chmod($this->temporaryPath, UmbrellaRestoreV5FileMode::RUNNER_FILE);
            $this->handle = $handle;
            $this->context = hash_init('sha256');
        }

        /**
         * @param string $bytes
         * @return void
         * @throws UmbrellaRestoreV5RunnerFailure SIZE_MISMATCH, WRITE_FAILED or DISK_FULL
         */
        public function write($bytes)
        {
            $length = strlen($bytes);

            if ($this->received + $length > $this->size) {
                throw new UmbrellaRestoreV5RunnerFailure('SIZE_MISMATCH');
            }

            if ($length === 0) {
                return;
            }

            $written = @fwrite($this->handle, $bytes);

            if ($written !== $length) {
                $this->throwWriteFailure($length);
            }

            hash_update($this->context, $bytes);
            $this->received += $length;
        }

        /**
         * Checks the count then the hash, and renames the temporary file to its target.
         *
         * @return void
         * @throws UmbrellaRestoreV5RunnerFailure SIZE_MISMATCH, HASH_MISMATCH, WRITE_FAILED or DISK_FULL
         */
        public function finish()
        {
            if ($this->received !== $this->size) {
                throw new UmbrellaRestoreV5RunnerFailure('SIZE_MISMATCH');
            }

            if (!hash_equals($this->hash, hash_final($this->context))) {
                throw new UmbrellaRestoreV5RunnerFailure('HASH_MISMATCH');
            }

            if (!@fflush($this->handle)) {
                $this->throwWriteFailure(0);
            }

            fclose($this->handle);
            $this->handle = null;

            if (!@rename($this->temporaryPath, $this->targetPath)) {
                throw new UmbrellaRestoreV5RunnerFailure('WRITE_FAILED');
            }
        }

        /**
         * Removes the temporary file, whatever the state of the writer.
         *
         * @return void
         */
        public function abort()
        {
            if ($this->handle !== null) {
                @fclose($this->handle);
                $this->handle = null;
            }

            if (is_file($this->temporaryPath)) {
                @unlink($this->temporaryPath);
            }
        }

        protected function throwWriteFailure($needed)
        {
            $free = @disk_free_space(dirname($this->temporaryPath));

            if (is_float($free) && $free < $needed + 65536) {
                throw new UmbrellaRestoreV5RunnerFailure('DISK_FULL', ['freeBytes' => (int) $free]);
            }

            throw new UmbrellaRestoreV5RunnerFailure('WRITE_FAILED');
        }
    }
endif;

if (!class_exists('UmbrellaRestoreV5StreamReceiver', false)):
    class UmbrellaRestoreV5StreamReceiver
    {
        const MAX_PAGE_ENTRIES = 1000;
        const MAX_PACK_ENTRIES = 1024;
        const MAX_PACK_BYTES = 1048576;
        const MAX_SIZE = 9007199254740991;
        const SQL_PATH_PATTERN = '#^umb_database/[A-Za-z0-9_]{1,64}(\.part[1-9][0-9]{0,5})?\.sql$#D';
        const MESSAGES = [
            'MANIFEST_INVALID' => 'The manifest page is invalid.',
            'MANIFEST_FINGERPRINT_MISMATCH' => 'The manifest fingerprint does not match.',
            'PATH_REFUSED' => 'A manifest path was refused.',
            'FRAME_OUT_OF_ORDER' => 'A frame arrived out of order.',
            'FRAME_REFUSED' => 'A frame was refused.',
            'SIZE_MISMATCH' => 'The received size does not match the manifest size.',
            'HASH_MISMATCH' => 'The received content does not match the manifest hash.',
            'WRITE_FAILED' => 'A file could not be written.',
            'DISK_FULL' => 'The disk is full.',
            'END_OF_STREAM_MISMATCH' => 'The end of the stream does not match the manifest.',
        ];

        protected $socket;
        protected $context;
        protected $journal;
        protected $guard;
        protected $idleSeconds;
        protected $marginSeconds;
        protected $startedAt;

        protected $resumed;
        protected $journalCursor;
        protected $total;
        protected $fingerprint;
        protected $pageCursor;
        protected $nextFrom = 0;
        protected $lastPath;
        protected $hasher;
        protected $complete = false;
        protected $upTo;
        protected $manifestBytes = 0;
        protected $stagedBytes = 0;
        protected $peakDiskBytes;

        protected $writer;
        protected $unit;
        protected $files = 0;
        protected $bytes = 0;

        /**
         * @param UmbrellaRestoreV5MirrorSocket $socket upgraded connection
         * @param UmbrellaRestoreV5RunContext $context
         * @param UmbrellaRestoreV5PathGuard $guard
         * @param float $idleSeconds
         * @param float $marginSeconds
         * @param float $startedAt time of the upgrade request
         */
        public function __construct($socket, $context, $guard, $idleSeconds, $marginSeconds, $startedAt)
        {
            $this->socket = $socket;
            $this->context = $context;
            $this->journal = $context->journal();
            $this->guard = $guard;
            $this->idleSeconds = $idleSeconds;
            $this->marginSeconds = $marginSeconds;
            $this->startedAt = $startedAt;
            $this->journalCursor = $this->journal->get('files.cursor');
            $this->resumed = is_array($this->journalCursor);
            $this->peakDiskBytes = (int) $this->journal->get('metrics.peakDiskBytes', 0);
        }

        /**
         * @return UmbrellaRestoreV5ActionResult
         */
        public function run()
        {
            try {
                while (true) {
                    $remaining = $this->context->deadline() - $this->context->now();

                    if ($remaining < $this->marginSeconds) {
                        return $this->handBack($remaining);
                    }

                    $wait = min($this->idleSeconds, $remaining - $this->marginSeconds);
                    $frame = $this->socket->readFrame($wait);

                    if ($frame['type'] === 'timeout') {
                        if ($wait < $this->idleSeconds) {
                            return $this->handBack($this->context->deadline() - $this->context->now());
                        }

                        return $this->cut();
                    }

                    if ($frame['type'] === 'closed') {
                        return $this->cut();
                    }

                    $result = $frame['type'] === 'binary' ? $this->onBinary($frame['payload']) : $this->onText($frame['payload']);

                    if ($result !== null) {
                        return $result;
                    }
                }
            } catch (UmbrellaRestoreV5RunnerFailure $failure) {
                return $this->fail($failure);
            }
        }

        protected function onText($payload)
        {
            $colon = strpos($payload, ':');

            if ($colon === false) {
                throw new UmbrellaRestoreV5RunnerFailure('FRAME_REFUSED');
            }

            $name = substr($payload, 0, $colon);
            $json = ltrim(substr($payload, $colon + 1));
            $data = json_decode($json, true);

            if (
                !in_array($name, ['MANIFEST_PAGE', 'FILE_BEGIN', 'FILE_END', 'PACK', 'END_OF_STREAM'], true)
                || !is_array($data) || $json === '' || $json[0] !== '{'
            ) {
                throw new UmbrellaRestoreV5RunnerFailure('FRAME_REFUSED');
            }

            if ($this->unit !== null && !($name === 'FILE_END' && $this->unit['type'] === 'file')) {
                throw new UmbrellaRestoreV5RunnerFailure('FRAME_OUT_OF_ORDER');
            }

            if ($name === 'MANIFEST_PAGE') {
                $this->onManifestPage($data);

                return null;
            }

            if (!$this->complete) {
                throw new UmbrellaRestoreV5RunnerFailure('FRAME_OUT_OF_ORDER');
            }

            if ($name === 'FILE_BEGIN') {
                $this->onFileBegin($data);

                return null;
            }

            if ($name === 'FILE_END') {
                return $this->onFileEnd($data);
            }

            if ($name === 'PACK') {
                $this->onPack($data);

                return null;
            }

            return $this->onEndOfStream($data);
        }

        protected function onManifestPage(array $page)
        {
            if (
                $this->complete || !isset($page['from'], $page['entries']) || $page['from'] !== $this->nextFrom
                || !$this->isList($page['entries']) || count($page['entries']) > self::MAX_PAGE_ENTRIES
            ) {
                throw new UmbrellaRestoreV5RunnerFailure('MANIFEST_INVALID');
            }

            if ($this->total === null) {
                $this->onFirstPage($page);
            }

            if ($page['entries'] === [] && $this->nextFrom < $this->total) {
                throw new UmbrellaRestoreV5RunnerFailure('MANIFEST_INVALID');
            }

            $adoptedUpTo = $this->pageCursor['upTo'];

            $lastPath = $this->lastPath;

            foreach ($page['entries'] as $offset => $entry) {
                if (
                    $this->nextFrom + $offset >= $this->total || !$this->isValidEntry($entry)
                    || ($lastPath !== null && strcmp($entry['path'], $lastPath) <= 0)
                ) {
                    throw new UmbrellaRestoreV5RunnerFailure('MANIFEST_INVALID');
                }

                $lastPath = $entry['path'];
            }

            $this->lastPath = $lastPath;

            foreach ($page['entries'] as $offset => $entry) {
                $index = $this->nextFrom + $offset;
                $this->hasher->add($index, $entry);
                $this->manifestBytes += $entry['size'];

                if ($index <= $adoptedUpTo) {
                    $this->stagedBytes += $entry['size'];
                }

                if (!$this->resumed) {
                    $this->journal->set('files.entries.' . $index, [
                        'path' => $entry['path'],
                        'size' => $entry['size'],
                        'mode' => $entry['mode'],
                        'hash' => $entry['hash'],
                        'staged' => $index <= $adoptedUpTo,
                        'kind' => $entry['kind'],
                    ]);
                }
            }

            $this->nextFrom += count($page['entries']);

            if ($this->nextFrom < $this->total) {
                if (!$this->resumed) {
                    $this->journal->save();
                }

                return;
            }

            if (!hash_equals($this->fingerprint, $this->hasher->finish())) {
                throw new UmbrellaRestoreV5RunnerFailure('MANIFEST_FINGERPRINT_MISMATCH');
            }

            $this->complete = true;
            $this->upTo = $adoptedUpTo;

            if (!$this->resumed) {
                $this->journal->set('files.manifest', ['fingerprint' => $this->fingerprint, 'total' => $this->total]);
                $this->journal->set('files.cursor', $this->cursor());
                $this->saveJournal();
            }
        }

        protected function onFirstPage(array $page)
        {
            $cursor = isset($page['cursor']) ? $page['cursor'] : null;

            if (
                !isset($page['total'], $page['fingerprint']) || !$this->isSize($page['total'])
                || !$this->isHash($page['fingerprint']) || !is_array($cursor)
                || !array_key_exists('upTo', $cursor) || !array_key_exists('manifestFingerprint', $cursor)
                || !is_int($cursor['upTo']) || $cursor['upTo'] < -1 || $cursor['upTo'] >= $page['total']
                || !($cursor['manifestFingerprint'] === null || $this->isHash($cursor['manifestFingerprint']))
            ) {
                throw new UmbrellaRestoreV5RunnerFailure('MANIFEST_INVALID');
            }

            if ($this->resumed) {
                if ($page['fingerprint'] !== $this->journalCursor['manifestFingerprint']) {
                    throw new UmbrellaRestoreV5RunnerFailure('MANIFEST_FINGERPRINT_MISMATCH');
                }

                if ($cursor['upTo'] !== $this->journalCursor['upTo'] || $cursor['manifestFingerprint'] !== $this->journalCursor['manifestFingerprint']) {
                    throw new UmbrellaRestoreV5RunnerFailure('FRAME_OUT_OF_ORDER');
                }
            } elseif ($cursor['upTo'] > -1 && $cursor['manifestFingerprint'] !== $page['fingerprint']) {
                throw new UmbrellaRestoreV5RunnerFailure('MANIFEST_FINGERPRINT_MISMATCH');
            }

            $this->total = $page['total'];
            $this->fingerprint = $page['fingerprint'];
            $this->pageCursor = ['upTo' => $cursor['upTo'], 'manifestFingerprint' => $page['fingerprint']];
            $this->hasher = new UmbrellaRestoreV5ManifestFingerprint();
        }

        protected function onFileBegin(array $begin)
        {
            $entry = $this->expectEntry($begin);
            $this->openWriter($this->upTo + 1, $entry);
            $this->unit = ['type' => 'file', 'index' => $this->upTo + 1, 'size' => $entry['size']];
        }

        protected function onFileEnd(array $end)
        {
            if (!isset($end['index']) || $end['index'] !== $this->unit['index']) {
                throw new UmbrellaRestoreV5RunnerFailure('FRAME_OUT_OF_ORDER');
            }

            $this->writer->finish();
            $this->writer = null;
            $this->staged($this->unit['index'], $this->unit['size']);
            $this->unit = null;
            $this->saveJournal();

            return $this->acknowledge();
        }

        protected function onPack(array $pack)
        {
            if (
                !isset($pack['entries']) || !$this->isList($pack['entries'])
                || count($pack['entries']) < 1 || count($pack['entries']) > self::MAX_PACK_ENTRIES
            ) {
                throw new UmbrellaRestoreV5RunnerFailure('FRAME_REFUSED');
            }

            $slices = [];
            $sum = 0;

            foreach ($pack['entries'] as $offset => $header) {
                if (!is_array($header)) {
                    throw new UmbrellaRestoreV5RunnerFailure('FRAME_REFUSED');
                }

                $entry = $this->expectEntry($header, $this->upTo + 1 + $offset);
                $slices[] = ['index' => $this->upTo + 1 + $offset, 'entry' => $entry];
                $sum += $entry['size'];

                if ($sum > self::MAX_PACK_BYTES) {
                    throw new UmbrellaRestoreV5RunnerFailure('FRAME_REFUSED');
                }
            }

            $this->unit = ['type' => 'pack', 'slices' => $slices, 'size' => $sum];
        }

        protected function onBinary($bytes)
        {
            if ($this->unit === null) {
                throw new UmbrellaRestoreV5RunnerFailure('FRAME_OUT_OF_ORDER');
            }

            if ($this->unit['type'] === 'file') {
                $this->writer->write($bytes);

                return null;
            }

            if (strlen($bytes) !== $this->unit['size']) {
                throw new UmbrellaRestoreV5RunnerFailure('SIZE_MISMATCH');
            }

            $slices = $this->unit['slices'];
            $this->unit = null;
            $offset = 0;

            foreach ($slices as $slice) {
                $size = $slice['entry']['size'];
                $this->openWriter($slice['index'], $slice['entry']);
                $this->writer->write((string) substr($bytes, $offset, $size));
                $this->writer->finish();
                $this->writer = null;
                $this->staged($slice['index'], $size);
                $offset += $size;
            }

            $this->saveJournal();

            return $this->acknowledge();
        }

        protected function onEndOfStream(array $end)
        {
            if (
                !isset($end['entries'], $end['fingerprint']) || $end['entries'] !== $this->total
                || $end['fingerprint'] !== $this->fingerprint || $this->upTo !== $this->total - 1
            ) {
                throw new UmbrellaRestoreV5RunnerFailure('END_OF_STREAM_MISMATCH');
            }

            $this->saveJournal();
            $metrics = [
                'durationMs' => (int) ceil((microtime(true) - $this->startedAt) * 1000),
                'bytes' => $this->manifestBytes,
                'files' => $this->total,
            ];
            $this->socket->sendText('STEP_DONE', ['step' => 'stream', 'metrics' => $metrics]);
            $this->socket->close(1000);

            return UmbrellaRestoreV5ActionResult::ok($metrics, true, $this->cursor());
        }

        /**
         * @return array the journal entry the next unit must carry
         */
        protected function expectEntry(array $header, $expected = null)
        {
            $expected = $expected === null ? $this->upTo + 1 : $expected;

            if (!isset($header['index']) || $header['index'] !== $expected || $expected >= $this->total) {
                throw new UmbrellaRestoreV5RunnerFailure('FRAME_OUT_OF_ORDER');
            }

            $entry = $this->journal->get('files.entries.' . $expected);

            if (!isset($header['size']) || $header['size'] !== $entry['size']) {
                throw new UmbrellaRestoreV5RunnerFailure('SIZE_MISMATCH');
            }

            if (!isset($header['hash']) || $header['hash'] !== $entry['hash']) {
                throw new UmbrellaRestoreV5RunnerFailure('HASH_MISMATCH');
            }

            return $entry;
        }

        protected function openWriter($index, array $entry)
        {
            $this->writer = new UmbrellaRestoreV5StagingWriter(
                $this->context->runtimeDir() . '/stream-' . $index . '.tmp',
                $this->target($index, $entry),
                $entry['size'],
                $entry['hash']
            );
            $this->writer->open();
        }

        protected function target($index, array $entry)
        {
            if ($entry['kind'] !== 'sql') {
                $target = $this->guard->resolveTarget($entry['path']);

                if (dirname($target) !== $this->context->siteRoot()) {
                    $this->assertNoSymlink($this->context->siteRoot(), dirname($target), $entry['path']);
                }

                return $this->context->stagingDir() . '/' . $index . '.umbstage';
            }

            $this->guard->resolveTarget($entry['path']);

            if (!preg_match(self::SQL_PATH_PATTERN, $entry['path'])) {
                throw new UmbrellaRestoreV5RunnerFailure('PATH_REFUSED', ['path' => $entry['path']]);
            }

            $directory = $this->context->runtimeDir() . '/umb_database';
            $this->assertNoSymlink($this->context->runtimeDir(), $directory, $entry['path']);

            if (!is_dir($directory) && !@mkdir($directory, UmbrellaRestoreV5FileMode::RUNNER_DIR)) {
                throw new UmbrellaRestoreV5RunnerFailure('WRITE_FAILED');
            }

            @chmod($directory, UmbrellaRestoreV5FileMode::RUNNER_DIR);

            return $this->context->runtimeDir() . '/' . $entry['path'];
        }

        protected function assertNoSymlink($root, $directory, $relativePath)
        {
            try {
                $this->guard->assertNoSymlinkBetween($root, $directory);
            } catch (UmbrellaRestoreV5RunnerFailure $failure) {
                throw new UmbrellaRestoreV5RunnerFailure('PATH_REFUSED', ['path' => $relativePath]);
            }
        }

        protected function staged($index, $size)
        {
            $this->journal->set('files.entries.' . $index . '.staged', true);
            $this->upTo = $index;
            $this->journal->set('files.cursor', $this->cursor());
            $this->files++;
            $this->bytes += $size;
            $this->stagedBytes += $size;
        }

        protected function saveJournal()
        {
            if ($this->stagedBytes > $this->peakDiskBytes) {
                $this->peakDiskBytes = $this->stagedBytes;
                $this->journal->set('metrics.peakDiskBytes', $this->peakDiskBytes);
            }

            $this->journal->save();
        }

        protected function acknowledge()
        {
            if (!$this->socket->sendText('ACK', ['upTo' => $this->upTo, 'cursor' => $this->cursor()])) {
                return $this->cut();
            }

            return null;
        }

        protected function cursor()
        {
            return ['upTo' => $this->upTo, 'manifestFingerprint' => $this->fingerprint];
        }

        protected function journalCursor()
        {
            $cursor = $this->journal->get('files.cursor');

            return is_array($cursor) ? $cursor : null;
        }

        protected function abortUnit()
        {
            if ($this->writer !== null) {
                $this->writer->abort();
                $this->writer = null;
            }

            $this->unit = null;
        }

        protected function cut()
        {
            $this->abortUnit();
            $this->saveJournal();
            $this->socket->close(1000);

            return UmbrellaRestoreV5ActionResult::ok(['files' => $this->files, 'bytes' => $this->bytes], false, $this->journalCursor());
        }

        protected function handBack($remaining)
        {
            $this->abortUnit();
            $this->saveJournal();
            $cursor = $this->journalCursor();
            $this->socket->sendText('PREVENT_MAX_EXECUTION_TIME', [
                'cursor' => $cursor === null ? ['upTo' => -1, 'manifestFingerprint' => null] : $cursor,
                'remainingSeconds' => round(max(0, $remaining), 2),
            ]);
            $this->socket->close(1000);

            return UmbrellaRestoreV5ActionResult::ok(['files' => $this->files, 'bytes' => $this->bytes], false, $cursor);
        }

        protected function fail(UmbrellaRestoreV5RunnerFailure $failure)
        {
            $code = $failure->failureCode();
            $data = $failure->failureData();
            $this->abortUnit();

            if ($code === 'PATH_REFUSED' && $this->journal->get('pathRefused') === null && isset($data['path']) && is_string($data['path'])) {
                $this->journal->set('pathRefused', $data['path']);
            }

            if ($code === 'DISK_FULL') {
                UmbrellaRestoreV5Alerts::add($this->journal, 'DISK', ['freeBytes' => isset($data['freeBytes']) ? $data['freeBytes'] : 0]);
            }

            try {
                $this->saveJournal();
            } catch (UmbrellaRestoreV5RunnerFailure $saveFailure) {
                $code = $code === 'DISK_FULL' ? $code : 'WRITE_FAILED';
            }

            $this->socket->sendText('ERROR', [
                'code' => $code,
                'message' => isset(self::MESSAGES[$code]) ? self::MESSAGES[$code] : 'The stream failed.',
                'step' => 'stream',
            ]);
            $this->socket->close(1000);

            return UmbrellaRestoreV5ActionResult::fail($code);
        }

        protected function isValidEntry($entry)
        {
            return is_array($entry)
                && isset($entry['path'], $entry['size'], $entry['mode'], $entry['hash'], $entry['kind'])
                && is_string($entry['path']) && $entry['path'] !== ''
                && $this->isSize($entry['size'])
                && is_int($entry['mode']) && $entry['mode'] >= 0 && $entry['mode'] <= 4095
                && $this->isHash($entry['hash'])
                && ($entry['kind'] === 'file' || $entry['kind'] === 'sql');
        }

        protected function isSize($value)
        {
            return is_int($value) && $value >= 0 && $value <= self::MAX_SIZE;
        }

        protected function isHash($value)
        {
            return is_string($value) && preg_match('/^[0-9a-f]{64}$/D', $value) === 1;
        }

        protected function isList($value)
        {
            return is_array($value) && ($value === [] || array_keys($value) === range(0, count($value) - 1));
        }
    }
endif;

if (!class_exists('UmbrellaRestoreV5DatabaseFallback', false)):
    final class UmbrellaRestoreV5DatabaseFallback
    {
        /**
         * @return array|null the signed "database" member, handed to RunContext::database() and never stored
         */
        public static function fromBody(array $body)
        {
            if (!array_key_exists('database', $body) || $body['database'] === null) {
                return null;
            }
            if (!is_array($body['database'])) {
                throw new UmbrellaRestoreV5RunnerFailure('INVALID_BODY');
            }

            return $body['database'];
        }
    }
endif;

if (!class_exists('UmbrellaRestoreV5DumpCatalog', false)):
    final class UmbrellaRestoreV5DumpCatalog
    {
        /**
         * Tables of the run in the order of their first files.entries, without any database access.
         *
         * @return array<int, array{live:string, shadow:string, bytes:int, parts:array<int, array{path:string, hash:string}>}>
         */
        public static function read(UmbrellaRestoreV5RunContext $context)
        {
            $journal = $context->journal();
            $manifest = $journal->get('files.manifest');
            $total = is_array($manifest) && is_int($manifest['total'] ?? null) ? $manifest['total'] : 0;
            $tables = [];
            for ($index = 0; $index < $total; $index++) {
                $entry = $journal->get('files.entries.' . $index);
                if (!is_array($entry) || ($entry['kind'] ?? null) !== 'sql') {
                    continue;
                }
                list($live, $part) = self::tableOf($entry['path'] ?? null);
                if (!isset($tables[$live])) {
                    $tables[$live] = ['live' => $live, 'bytes' => 0, 'parts' => []];
                }
                if (isset($tables[$live]['parts'][$part])) {
                    throw new UmbrellaRestoreV5RunnerFailure('PATH_REFUSED');
                }
                $tables[$live]['bytes'] += (int) ($entry['size'] ?? 0);
                $tables[$live]['parts'][$part] = [
                    'path' => $context->runtimeDir() . '/' . $entry['path'],
                    'hash' => (string) ($entry['hash'] ?? ''),
                ];
            }

            return self::withShadowNames($context, array_values($tables));
        }

        /**
         * @param array{path:string, hash:string} $part
         */
        public static function assertIntact(array $part)
        {
            $hash = is_file($part['path']) ? hash_file('sha256', $part['path']) : false;
            if ($hash === false) {
                throw new UmbrellaRestoreV5RunnerFailure('DB_DUMP_MISSING');
            }
            if (!hash_equals($part['hash'], $hash)) {
                throw new UmbrellaRestoreV5RunnerFailure('DB_DUMP_HASH_MISMATCH');
            }
        }

        private static function tableOf($path)
        {
            if (!is_string($path) || !preg_match('/^umb_database\/([^\/]*?)(?:\.part([1-9][0-9]{0,5}))?\.sql$/D', $path, $match)) {
                throw new UmbrellaRestoreV5RunnerFailure('PATH_REFUSED');
            }
            UmbrellaRestoreV5TableNameRule::quoted($match[1]);

            return [$match[1], isset($match[2]) && $match[2] !== '' ? (int) $match[2] : 1];
        }

        private static function withShadowNames(UmbrellaRestoreV5RunContext $context, array $tables)
        {
            $kind = $context->mode() === UmbrellaRestoreV5RunMode::PAPER ? 'p' : 's';
            $taken = [];
            foreach ($tables as $position => $table) {
                $shadow = UmbrellaRestoreV5TableName::shadow($kind, $context->token(), $table['live']);
                if (isset($taken[$shadow])) {
                    throw new UmbrellaRestoreV5RunnerFailure('DB_NAME_INVALID');
                }
                $taken[$shadow] = true;
                ksort($table['parts']);
                if (array_keys($table['parts']) !== range(1, count($table['parts']))) {
                    throw new UmbrellaRestoreV5RunnerFailure('DB_IMPORT_INCOMPLETE', ['table' => $table['live']]);
                }
                $table['parts'] = array_values($table['parts']);
                $tables[$position] = $table + ['shadow' => $shadow];
            }

            return $tables;
        }
    }
endif;

if (!class_exists('UmbrellaRestoreV5DumpReader', false)):
    final class UmbrellaRestoreV5DumpReader
    {
        const CHUNK_BYTES = 1048576;

        private $handle;
        private $maxLength;
        private $buffer = '';
        private $position = 0;
        private $base;
        private $text = '';
        private $length = 0;

        /**
         * @param string $path
         * @param int $offset byte offset of a statement boundary
         * @param int $maxLength statements longer than this are measured, not kept
         */
        public function __construct($path, $offset, $maxLength)
        {
            $handle = is_file($path) ? fopen($path, 'rb') : false;
            if ($handle === false) {
                throw new UmbrellaRestoreV5RunnerFailure('DB_DUMP_MISSING');
            }
            if ($offset > 0 && fseek($handle, $offset) !== 0) {
                fclose($handle);
                throw new UmbrellaRestoreV5RunnerFailure('DB_IMPORT_INCOMPLETE');
            }
            $this->handle = $handle;
            $this->base = $offset;
            $this->maxLength = $maxLength;
        }

        public function __destruct()
        {
            if (is_resource($this->handle)) {
                fclose($this->handle);
            }
        }

        /**
         * @return array{text:?string, end:int, length:int}|null
         */
        public function next()
        {
            if (!$this->skipToStatement()) {
                return null;
            }
            $this->text = '';
            $this->length = 0;
            $quote = null;
            while (true) {
                if ($this->position >= strlen($this->buffer) && !$this->fill()) {
                    throw new UmbrellaRestoreV5RunnerFailure('DB_STATEMENT_REFUSED');
                }
                $stops = $quote === null ? "'\"`;\r" : ($quote === '`' ? '`' : $quote . '\\');
                $span = strcspn($this->buffer, $stops, $this->position);
                if ($span > 0) {
                    $this->take($span);
                    continue;
                }
                $char = $this->buffer[$this->position];
                if ($quote === null) {
                    if ($char === ';') {
                        $this->take(1);

                        return [
                            'text' => $this->length > $this->maxLength ? null : $this->text,
                            'end' => $this->base + $this->position,
                            'length' => $this->length,
                        ];
                    }
                    if ($char === "\r" && $this->peek(1) === "\n") {
                        $this->position++;
                        continue;
                    }
                    if ($char !== "\r") {
                        $quote = $char;
                    }
                    $this->take(1);
                    continue;
                }
                if ($char === '\\') {
                    $this->take($this->peek(1) === null ? 1 : 2);
                    continue;
                }
                if ($this->peek(1) === $quote) {
                    $this->take(2);
                    continue;
                }
                $this->take(1);
                $quote = null;
            }
        }

        private function skipToStatement()
        {
            while (true) {
                if (!$this->skip(" \t\r\n", true)) {
                    return false;
                }
                if ($this->buffer[$this->position] !== '-' || $this->peek(1) !== '-') {
                    return true;
                }
                $third = $this->peek(2);
                if ($third !== null && strpos(" \t\r\n", $third) === false) {
                    return true;
                }
                if (!$this->skip("\n", false)) {
                    return false;
                }
                $this->position++;
            }
        }

        private function skip($characters, $whileMatching)
        {
            while (true) {
                if ($this->position >= strlen($this->buffer) && !$this->fill()) {
                    return false;
                }
                $span = $whileMatching
                    ? strspn($this->buffer, $characters, $this->position)
                    : strcspn($this->buffer, $characters, $this->position);
                $this->position += $span;
                if ($this->position < strlen($this->buffer)) {
                    return true;
                }
            }
        }

        private function take($count)
        {
            $this->length += $count;
            if ($this->length <= $this->maxLength) {
                $this->text .= substr($this->buffer, $this->position, $count);
            }
            $this->position += $count;
        }

        private function peek($distance)
        {
            if ($this->position + $distance >= strlen($this->buffer)) {
                $this->base += $this->position;
                $this->buffer = (string) substr($this->buffer, $this->position) . $this->read();
                $this->position = 0;
            }
            if ($this->position + $distance >= strlen($this->buffer)) {
                return null;
            }

            return $this->buffer[$this->position + $distance];
        }

        private function fill()
        {
            $this->base += strlen($this->buffer);
            $this->buffer = $this->read();
            $this->position = 0;

            return $this->buffer !== '';
        }

        private function read()
        {
            $chunk = fread($this->handle, self::CHUNK_BYTES);

            return $chunk === false ? '' : $chunk;
        }
    }
endif;

if (!class_exists('UmbrellaRestoreV5ResumePlanner', false)):
    final class UmbrellaRestoreV5ResumePlanner
    {
        const THRESHOLD_BYTES = 52428800;

        /**
         * @param int $dumpBytes size of every part of the table
         * @param int $statementCount statements recorded by the journal
         * @param bool $deadlineReached the table already handed back at the deadline once
         *
         * @return bool false when the table restarts from an empty shadow table
         */
        public static function resumesAtStatementBoundary($dumpBytes, $statementCount, $deadlineReached = false)
        {
            return ($dumpBytes > self::THRESHOLD_BYTES || $deadlineReached) && $statementCount > 0;
        }
    }
endif;

if (!class_exists('UmbrellaRestoreV5ShadowImporter', false)):
    class UmbrellaRestoreV5ShadowImporter
    {
        /** Leaves out NO_BACKSLASH_ESCAPES and ANSI_QUOTES so the server reads literals as the analyzer does. */
        const SESSION_SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';
        const MISSING_TABLE_CODE = 'MYSQL_1146';

        /**
         * Imports the first table that is not imported yet, or the next chunk of it.
         */
        public function importNext(UmbrellaRestoreV5RunContext $context, ?array $fallback = null)
        {
            $tables = UmbrellaRestoreV5DumpCatalog::read($context);
            if ($tables === []) {
                throw new UmbrellaRestoreV5RunnerFailure('DB_DUMP_MISSING');
            }
            $journal = $context->journal();
            $pending = array_values(array_filter($tables, function ($table) use ($journal) {
                return !self::isImported($journal->get('database.tables.' . $table['live']));
            }));
            if ($pending === []) {
                return UmbrellaRestoreV5ActionResult::ok(['tables' => count($tables)], true);
            }
            $sql = new UmbrellaRestoreV5SqlConnection($context->database($fallback));
            $state = $this->importTable($context, $sql, $pending[0]);
            $imported = count($tables) - count($pending) + ($state['imported'] ? 1 : 0);
            if ($imported === count($tables)) {
                return UmbrellaRestoreV5ActionResult::ok(['tables' => $imported], true);
            }

            return UmbrellaRestoreV5ActionResult::ok(['tables' => $imported], false, [
                'table' => $pending[0]['live'],
                'offset' => $state['statementCursor']['offset'],
                'count' => $state['statementCursor']['count'],
            ]);
        }

        private function importTable(UmbrellaRestoreV5RunContext $context, UmbrellaRestoreV5SqlConnection $sql, array $table)
        {
            $journal = $context->journal();
            $key = 'database.tables.' . $table['live'];
            $state = $this->startingState($sql, $table, $journal->get($key));
            $journal->set($key, $state);
            $sql->execute("SET SESSION sql_mode = '" . self::SESSION_SQL_MODE . "'");
            $maxPacket = (int) $sql->scalar('SELECT @@max_allowed_packet');
            $analyzer = new UmbrellaRestoreV5SqlStatementAnalyzer([$table['live'] => $table['shadow']]);
            $shadowReady = $state['statementCursor']['count'] > 0;
            $firstPart = isset($state['statementCursor']['part']) ? $state['statementCursor']['part'] : 1;
            $executed = 0;
            for ($part = $firstPart; $part <= count($table['parts']); $part++) {
                UmbrellaRestoreV5DumpCatalog::assertIntact($table['parts'][$part - 1]);
                $offset = $part === $firstPart ? $state['statementCursor']['offset'] : 0;
                $reader = new UmbrellaRestoreV5DumpReader($table['parts'][$part - 1]['path'], $offset, $maxPacket);
                while (true) {
                    if ($executed > 0 && $this->now() >= $context->deadline()) {
                        $state['deadlineReached'] = true;
                        $journal->set($key, $state);

                        return $state;
                    }
                    $statement = $reader->next();
                    if ($statement === null) {
                        break;
                    }
                    if ($statement['text'] === null) {
                        throw self::packetTooLarge($journal, $maxPacket, $statement['length']);
                    }
                    $analysis = $analyzer->analyze($statement['text']);
                    if (strlen($analysis['sql']) >= $maxPacket) {
                        throw self::packetTooLarge($journal, $maxPacket, strlen($analysis['sql']));
                    }
                    if ($analysis['kind'] === 'insert' && !$shadowReady) {
                        $this->createLikeLive($sql, $table);
                    }
                    $sql->execute($analysis['sql']);
                    $shadowReady = true;
                    $executed++;
                    $state['rows'] += $analysis['rows'];
                    $state['expectedRows'] += $analysis['rows'];
                    $state['statementCursor'] = self::statementCursor($table, $part, [
                        'offset' => $statement['end'],
                        'count' => $state['statementCursor']['count'] + 1,
                    ]);
                    $journal->set($key, $state);
                }
            }
            if (!$shadowReady) {
                $this->createLikeLive($sql, $table);
            }
            $lastPart = count($table['parts']);
            $state['rows'] = (int) $sql->scalar('SELECT COUNT(*) FROM ' . UmbrellaRestoreV5TableNameRule::quoted($table['shadow']));
            $state['imported'] = true;
            $state['statementCursor'] = self::statementCursor($table, $lastPart, [
                'offset' => (int) filesize($table['parts'][$lastPart - 1]['path']),
                'count' => $state['statementCursor']['count'],
            ]);
            $journal->set($key, $state);

            return $state;
        }

        private function startingState(UmbrellaRestoreV5SqlConnection $sql, array $table, $state)
        {
            if (is_array($state) && $this->resumable($sql, $table, $state)) {
                return $state;
            }
            $sql->execute('DROP TABLE IF EXISTS ' . UmbrellaRestoreV5TableNameRule::quoted($table['shadow']));

            return [
                'shadow' => $table['shadow'],
                'rows' => 0,
                'expectedRows' => 0,
                'imported' => false,
                'statementCursor' => ['offset' => 0, 'count' => 0],
            ];
        }

        private function resumable(UmbrellaRestoreV5SqlConnection $sql, array $table, array $state)
        {
            $cursor = isset($state['statementCursor']) ? $state['statementCursor'] : null;
            if (!is_array($cursor) || !is_int($cursor['offset'] ?? null) || !is_int($cursor['count'] ?? null)) {
                return false;
            }
            $part = isset($cursor['part']) ? $cursor['part'] : 1;
            if (!is_int($part) || $part < 1 || $part > count($table['parts'])) {
                return false;
            }
            if (($state['shadow'] ?? null) !== $table['shadow'] || !is_int($state['rows'] ?? null) || !is_int($state['expectedRows'] ?? null)) {
                return false;
            }
            $deadlineReached = ($state['deadlineReached'] ?? false) === true;
            if (!UmbrellaRestoreV5ResumePlanner::resumesAtStatementBoundary($table['bytes'], $cursor['count'], $deadlineReached)) {
                return false;
            }

            return $this->shadowRows($sql, $table['shadow']) === $state['rows'];
        }

        private function shadowRows(UmbrellaRestoreV5SqlConnection $sql, $shadow)
        {
            try {
                return (int) $sql->scalar('SELECT COUNT(*) FROM ' . UmbrellaRestoreV5TableNameRule::quoted($shadow));
            } catch (UmbrellaRestoreV5RunnerFailure $failure) {
                if ($failure->failureCode() === self::MISSING_TABLE_CODE) {
                    return null;
                }
                throw $failure;
            }
        }

        private function createLikeLive(UmbrellaRestoreV5SqlConnection $sql, array $table)
        {
            $create = 'CREATE TABLE ' . UmbrellaRestoreV5TableNameRule::quoted($table['shadow'])
                . ' LIKE ' . UmbrellaRestoreV5TableNameRule::quoted($table['live']);
            try {
                $sql->execute($create);
            } catch (UmbrellaRestoreV5RunnerFailure $failure) {
                if ($failure->failureCode() === self::MISSING_TABLE_CODE) {
                    throw new UmbrellaRestoreV5RunnerFailure('DB_IMPORT_INCOMPLETE');
                }
                throw $failure;
            }
        }

        private static function packetTooLarge(UmbrellaRestoreV5Journal $journal, $maxPacket, $neededBytes)
        {
            UmbrellaRestoreV5Alerts::add($journal, 'MAX_ALLOWED_PACKET', ['maxAllowedPacket' => $maxPacket, 'neededBytes' => $neededBytes]);

            return new UmbrellaRestoreV5RunnerFailure('MAX_ALLOWED_PACKET');
        }

        private static function statementCursor(array $table, $part, array $cursor)
        {
            if (count($table['parts']) > 1) {
                $cursor['part'] = $part;
            }

            return $cursor;
        }

        private static function isImported($state)
        {
            return is_array($state) && ($state['imported'] ?? false) === true;
        }

        /**
         * @return float
         */
        protected function now()
        {
            return microtime(true);
        }
    }
endif;

if (!class_exists('UmbrellaRestoreV5ShadowTableCommitter', false)):
    final class UmbrellaRestoreV5ShadowTableCommitter implements UmbrellaRestoreV5DatabaseCommitter
    {
        const OLD_TABLE_KIND = 'o';
        const DISCARDED_KINDS = ['s', 'p'];
        const TOKEN_PATTERN = '/^[0-9a-f]{32}$/D';
        /** Written next to the import state of each table before the switch, so rollback knows which tables had a live counterpart. */
        const LIVE_EXISTED_FIELD = 'liveExisted';
        /** Longest wait of the switch for the metadata lock of a live table; queries of the site queue behind it meanwhile. */
        const RENAME_LOCK_WAIT_SECONDS = 5;

        public function commit(UmbrellaRestoreV5RunContext $context)
        {
            if ($context->mode() === UmbrellaRestoreV5RunMode::PAPER) {
                throw new UmbrellaRestoreV5RunnerFailure('DB_PAPER_COMMIT_REFUSED');
            }
            $tables = self::runTables($context);
            $journal = $context->journal();
            foreach ($tables as $table) {
                $state = $journal->get('database.tables.' . $table['live']);
                if (!is_array($state) || ($state['imported'] ?? false) !== true) {
                    throw new UmbrellaRestoreV5RunnerFailure('DB_IMPORT_INCOMPLETE');
                }
            }
            if ($tables === []) {
                return 0;
            }
            $sql = new UmbrellaRestoreV5SqlConnection($context->database());
            $existing = self::existingTables($sql, $tables);
            if (self::isSwitched($tables, $existing)) {
                return count($tables);
            }
            $pairs = [];
            foreach ($tables as $table) {
                $live = isset($existing[$table['live']]);
                $field = 'database.tables.' . $table['live'] . '.' . self::LIVE_EXISTED_FIELD;
                $recorded = $journal->get($field);
                // A call before this one recorded the table and sent its RENAME, which the server may have applied in part.
                if (is_bool($recorded) && $live && !isset($existing[$table['shadow']])) {
                    continue;
                }
                $journal->set($field, $recorded === true || $live);
                if ($live) {
                    $pairs[] = [$table['live'], $table['old']];
                }
                $pairs[] = [$table['shadow'], $table['live']];
            }
            $journal->save();
            $sql->execute('SET SESSION lock_wait_timeout = ' . self::renameLockWait($context));
            $sql->execute(self::renameStatement($pairs));

            return count($tables);
        }

        /**
         * RENAME_LOCK_WAIT_SECONDS, cut to the seconds left before the request deadline, one at least.
         *
         * @return int
         */
        private static function renameLockWait(UmbrellaRestoreV5RunContext $context)
        {
            $left = (int) floor($context->deadline() - $context->now());

            return max(1, min(self::RENAME_LOCK_WAIT_SECONDS, $left));
        }

        public function rollback(UmbrellaRestoreV5RunContext $context)
        {
            $tables = self::runTables($context);
            $journal = $context->journal();
            foreach ($tables as $position => $table) {
                $liveExisted = $journal->get('database.tables.' . $table['live'] . '.' . self::LIVE_EXISTED_FIELD);
                if (!is_bool($liveExisted)) {
                    return 0;
                }
                $tables[$position]['liveExisted'] = $liveExisted;
            }
            if ($tables === []) {
                return 0;
            }
            $sql = new UmbrellaRestoreV5SqlConnection($context->database());
            $existing = self::existingTables($sql, $tables);
            $pairs = [];
            $putBack = 0;
            foreach ($tables as $table) {
                $tablePairs = self::rollbackPairs($table, $existing);
                if ($tablePairs !== []) {
                    $pairs = array_merge($pairs, $tablePairs);
                    $putBack++;
                }
            }
            if ($pairs === []) {
                return 0;
            }
            $sql->execute('SET SESSION lock_wait_timeout = ' . self::renameLockWait($context));
            $sql->execute(self::renameStatement($pairs));

            return $putBack;
        }

        /**
         * The renames that bring one table back from the state the commit, or a RENAME applied only in part, left it
         * in. A live table next to its shadow is already back. A state that is neither side gets the renames anyway:
         * the server stops them all on the name taken, and nothing moves.
         *
         * @param array $table live, shadow, old, liveExisted
         * @param array $existing
         * @return array
         * @throws UmbrellaRestoreV5RunnerFailure ROLLBACK_SOURCE_MISSING
         */
        private static function rollbackPairs(array $table, array $existing)
        {
            $live = isset($existing[$table['live']]);
            if ($table['liveExisted'] && isset($existing[$table['old']])) {
                return $live ? [[$table['live'], $table['shadow']], [$table['old'], $table['live']]] : [[$table['old'], $table['live']]];
            }
            if ($live && isset($existing[$table['shadow']])) {
                return [];
            }
            if ($table['liveExisted']) {
                throw new UmbrellaRestoreV5RunnerFailure('ROLLBACK_SOURCE_MISSING');
            }

            return $live ? [[$table['live'], $table['shadow']]] : [];
        }

        public function discard(UmbrellaRestoreV5RunContext $context)
        {
            $token = $context->token();
            if (!is_string($token) || !preg_match(self::TOKEN_PATTERN, $token)) {
                throw new UmbrellaRestoreV5RunnerFailure('DB_NAME_INVALID');
            }
            $tableToken = UmbrellaRestoreV5TableName::tokenFor($token);
            $prefixes = array_map(function ($kind) use ($tableToken) {
                return 'umb' . $kind . '_' . $tableToken . '_';
            }, self::DISCARDED_KINDS);
            $conditions = array_map(function ($prefix) {
                return 'LEFT(TABLE_NAME, ' . strlen($prefix) . ") = '" . $prefix . "'";
            }, $prefixes);
            $sql = new UmbrellaRestoreV5SqlConnection($context->database());
            $result = $sql->execute(
                'SELECT TABLE_NAME, COALESCE(DATA_LENGTH, 0) + COALESCE(INDEX_LENGTH, 0) FROM information_schema.TABLES'
                . ' WHERE TABLE_SCHEMA = DATABASE() AND (' . implode(' OR ', $conditions) . ')'
            );
            $names = [];
            $freedBytes = 0;
            while (($row = $result->fetch_row()) !== null) {
                if (self::belongsToRun($row[0], $prefixes)) {
                    $names[] = $row[0];
                    $freedBytes += (int) $row[1];
                }
            }
            $result->free();
            if ($names === []) {
                return ['removedTables' => 0, 'freedBytes' => 0];
            }
            $sql->execute('DROP TABLE IF EXISTS ' . implode(', ', array_map(['UmbrellaRestoreV5TableNameRule', 'quoted'], $names)));

            return ['removedTables' => count($names), 'freedBytes' => $freedBytes];
        }

        private static function runTables(UmbrellaRestoreV5RunContext $context)
        {
            return array_map(function ($table) use ($context) {
                return [
                    'live' => $table['live'],
                    'shadow' => $table['shadow'],
                    'old' => UmbrellaRestoreV5TableName::shadow(self::OLD_TABLE_KIND, $context->token(), $table['live']),
                ];
            }, UmbrellaRestoreV5DumpCatalog::read($context));
        }

        private static function existingTables(UmbrellaRestoreV5SqlConnection $sql, array $tables)
        {
            $names = [];
            foreach ($tables as $table) {
                foreach (['live', 'shadow', 'old'] as $role) {
                    UmbrellaRestoreV5TableNameRule::quoted($table[$role]);
                    $names[] = "'" . $table[$role] . "'";
                }
            }
            $result = $sql->execute(
                'SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()'
                . ' AND TABLE_NAME IN (' . implode(', ', $names) . ')'
            );
            $existing = [];
            while (($row = $result->fetch_row()) !== null) {
                $existing[$row[0]] = true;
            }
            $result->free();

            return $existing;
        }

        private static function isSwitched(array $tables, array $existing)
        {
            foreach ($tables as $table) {
                if (isset($existing[$table['shadow']]) || !isset($existing[$table['live']])) {
                    return false;
                }
            }

            return true;
        }

        private static function belongsToRun($name, array $prefixes)
        {
            if (strlen($name) > 64 || !preg_match(UmbrellaRestoreV5TableName::PATTERN, $name)) {
                return false;
            }
            foreach ($prefixes as $prefix) {
                if (strpos($name, $prefix) === 0) {
                    return true;
                }
            }

            return false;
        }

        private static function renameStatement(array $pairs)
        {
            return 'RENAME TABLE ' . implode(', ', array_map(function ($pair) {
                return UmbrellaRestoreV5TableNameRule::quoted($pair[0]) . ' TO ' . UmbrellaRestoreV5TableNameRule::quoted($pair[1]);
            }, $pairs));
        }
    }
endif;

if (!class_exists('UmbrellaRestoreV5ShadowVerifier', false)):
    final class UmbrellaRestoreV5ShadowVerifier
    {
        const MISSING_TABLE_CODE = 'MYSQL_1146';

        /**
         * Compares each shadow table with the tuples its dump holds, using read statements only.
         */
        public function verify(UmbrellaRestoreV5RunContext $context, ?array $fallback = null)
        {
            $tables = UmbrellaRestoreV5DumpCatalog::read($context);
            if ($tables === []) {
                throw new UmbrellaRestoreV5RunnerFailure('DB_DUMP_MISSING');
            }
            $journal = $context->journal();
            foreach ($tables as $table) {
                $state = $journal->get('database.tables.' . $table['live']);
                if (!is_array($state) || ($state['imported'] ?? false) !== true) {
                    throw new UmbrellaRestoreV5RunnerFailure('DB_IMPORT_INCOMPLETE');
                }
            }
            $sql = new UmbrellaRestoreV5SqlConnection($context->database($fallback));
            $maxPacket = (int) $sql->scalar('SELECT @@max_allowed_packet');
            $report = [];
            $matches = true;
            foreach ($tables as $table) {
                $entry = [
                    'name' => $table['live'],
                    'rows' => $this->shadowRows($sql, $table['shadow']),
                    'expected' => self::expectedRows($table, $maxPacket),
                ];
                $matches = $matches && $entry['rows'] === $entry['expected'];
                $report[] = $entry;
            }
            $journal->set('database.shadowBytes', self::shadowBytes($sql, $tables));
            if (!$matches) {
                return UmbrellaRestoreV5ActionResult::fail('DB_ROWS_MISMATCH', ['tables' => $report]);
            }

            return UmbrellaRestoreV5ActionResult::ok(['tables' => $report], true);
        }

        private static function expectedRows(array $table, $maxPacket)
        {
            $analyzer = new UmbrellaRestoreV5SqlStatementAnalyzer([$table['live'] => $table['shadow']]);
            $rows = 0;
            foreach ($table['parts'] as $part) {
                UmbrellaRestoreV5DumpCatalog::assertIntact($part);
                $reader = new UmbrellaRestoreV5DumpReader($part['path'], 0, $maxPacket);
                while (($statement = $reader->next()) !== null) {
                    if ($statement['text'] === null) {
                        throw new UmbrellaRestoreV5RunnerFailure('DB_IMPORT_INCOMPLETE');
                    }
                    $rows += $analyzer->analyze($statement['text'])['rows'];
                }
            }

            return $rows;
        }

        private function shadowRows(UmbrellaRestoreV5SqlConnection $sql, $shadow)
        {
            try {
                return (int) $sql->scalar('SELECT COUNT(*) FROM ' . UmbrellaRestoreV5TableNameRule::quoted($shadow));
            } catch (UmbrellaRestoreV5RunnerFailure $failure) {
                if ($failure->failureCode() === self::MISSING_TABLE_CODE) {
                    throw new UmbrellaRestoreV5RunnerFailure('DB_IMPORT_INCOMPLETE');
                }
                throw $failure;
            }
        }

        private static function shadowBytes(UmbrellaRestoreV5SqlConnection $sql, array $tables)
        {
            $names = array_map(function ($table) {
                return "'" . $table['shadow'] . "'";
            }, $tables);

            return (int) $sql->scalar(
                'SELECT COALESCE(SUM(DATA_LENGTH + INDEX_LENGTH), 0) FROM information_schema.TABLES'
                . ' WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN (' . implode(', ', $names) . ')'
            );
        }
    }
endif;

if (!class_exists('UmbrellaRestoreV5SqlConnection', false)):
    final class UmbrellaRestoreV5SqlConnection
    {
        const DISK_FULL_ERRORS = [1021, 1114];
        const PACKET_TOO_LARGE_ERROR = 1153;

        private $mysqli;

        public function __construct(mysqli $mysqli)
        {
            $this->mysqli = $mysqli;
        }

        /**
         * @return mysqli_result|true
         */
        public function execute($sql)
        {
            try {
                $result = $this->mysqli->query($sql);
            } catch (mysqli_sql_exception $error) {
                throw self::failure((int) $error->getCode());
            }
            if ($result === false) {
                throw self::failure((int) $this->mysqli->errno);
            }

            return $result;
        }

        /**
         * @return string|null first column of the first row
         */
        public function scalar($sql)
        {
            $result = $this->execute($sql);
            $row = $result->fetch_row();
            $result->free();

            return $row === null ? null : $row[0];
        }

        private static function failure($errno)
        {
            if ($errno === self::PACKET_TOO_LARGE_ERROR) {
                return new UmbrellaRestoreV5RunnerFailure('MAX_ALLOWED_PACKET');
            }
            if (in_array($errno, self::DISK_FULL_ERRORS, true)) {
                return new UmbrellaRestoreV5RunnerFailure('DISK_FULL');
            }

            return new UmbrellaRestoreV5RunnerFailure('MYSQL_' . $errno);
        }
    }
endif;

if (!class_exists('UmbrellaRestoreV5SqlStatementAnalyzer', false)):
    final class UmbrellaRestoreV5SqlStatementAnalyzer
    {
        const NAME = '(?:`([A-Za-z0-9_]{1,64})`|([A-Za-z0-9_]{1,64})(?![A-Za-z0-9_]))';
        const SCALAR = '/\G(?:0x[0-9A-Fa-f]+|[xX]\'[0-9A-Fa-f]*\'|[bB]\'[01]*\'|NULL|-?(?:\d+(?:\.\d*)?|\.\d+)(?:[eE][-+]?\d+)?)/Ai';
        const SPACES = " \t\n\r\v\f";
        const TABLE_OPTION = '(?:ENGINE|(?:DEFAULT\s+)?(?:CHARSET|CHARACTER\s+SET|COLLATE)|AUTO_INCREMENT|ROW_FORMAT|COMMENT|KEY_BLOCK_SIZE'
            . '|STATS_PERSISTENT|STATS_AUTO_RECALC|STATS_SAMPLE_PAGES|PACK_KEYS|CHECKSUM|PAGE_CHECKSUM|TRANSACTIONAL'
            . '|MAX_ROWS|MIN_ROWS|AVG_ROW_LENGTH|DELAY_KEY_WRITE)';
        const ENGINES = ['innodb', 'myisam', 'aria'];
        const DEFINITION = '/\A\s*(?:``|(?:PRIMARY\s+KEY|UNIQUE|KEY|INDEX|FULLTEXT|SPATIAL|CONSTRAINT|CHECK)(?![A-Za-z0-9_]))/i';

        private $shadows;

        /**
         * @param array $shadows live table name => shadow table name
         */
        public function __construct(array $shadows)
        {
            $this->shadows = $shadows;
        }

        /**
         * @return array{sql:string, kind:string, table:string, rows:int}
         */
        public function analyze($statement)
        {
            if (preg_match('/\AINSERT\s+INTO\s+' . self::NAME . '/i', $statement, $match)) {
                $table = $this->expectedTable($match, $statement);
                $rows = $this->countValueTuples(substr($statement, strlen($match[0])));

                return $this->accepted('INSERT INTO', $table, $statement, strlen($match[0])) + ['kind' => 'insert', 'rows' => $rows];
            }
            if (preg_match('/\ACREATE\s+TABLE\s+' . self::NAME . '/i', $statement, $match)) {
                $table = $this->expectedTable($match, $statement);
                $this->assertPlainDefinition(substr($statement, strlen($match[0])));

                return $this->accepted('CREATE TABLE', $table, $statement, strlen($match[0])) + ['kind' => 'create', 'rows' => 0];
            }

            throw $this->refused();
        }

        private function accepted($keyword, $table, $statement, $nameEnd)
        {
            return [
                'sql' => $keyword . ' `' . $this->shadows[$table] . '`' . substr($statement, $nameEnd),
                'table' => $table,
            ];
        }

        private function expectedTable(array $match, $statement)
        {
            $table = $match[1] !== '' ? $match[1] : $match[2];
            $next = substr($statement, strlen($match[0]), 1);
            if ($next === '.' || $next === '`' || !array_key_exists($table, $this->shadows)) {
                throw $this->refused();
            }

            return $table;
        }

        private function countValueTuples($rest)
        {
            $columns = '(?:`[A-Za-z0-9_]{1,64}`|[A-Za-z0-9_]{1,64})';
            if (!preg_match('/\G\s*(?:\(\s*' . $columns . '(?:\s*,\s*' . $columns . ')*\s*\)\s*)?VALUES\s*/Ai', $rest, $match)) {
                throw $this->refused();
            }
            $offset = strlen($match[0]);
            $rows = 0;
            do {
                $offset = $this->skipSpaces($rest, $this->tupleEnd($rest, $offset));
                $rows++;
                $separator = substr($rest, $offset, 1);
                if ($separator !== ',' && $separator !== ';') {
                    throw $this->refused();
                }
                $offset = $this->skipSpaces($rest, $offset + 1);
            } while ($separator === ',');
            if ($offset !== strlen($rest)) {
                throw $this->refused();
            }

            return $rows;
        }

        private function tupleEnd($text, $offset)
        {
            if (substr($text, $offset, 1) !== '(') {
                throw $this->refused();
            }
            $offset = $this->skipSpaces($text, $offset + 1);
            while (true) {
                $offset = $this->skipSpaces($text, $this->valueEnd($text, $offset));
                $char = substr($text, $offset, 1);
                if ($char === ')') {
                    return $offset + 1;
                }
                if ($char !== ',') {
                    throw $this->refused();
                }
                $offset = $this->skipSpaces($text, $offset + 1);
            }
        }

        private function valueEnd($text, $offset)
        {
            $char = substr($text, $offset, 1);
            if ($char === "'" || $char === '"') {
                return $this->literalEnd($text, $offset) + 1;
            }
            if (!preg_match(self::SCALAR, $text, $match, 0, $offset)) {
                throw $this->refused();
            }

            return $offset + strlen($match[0]);
        }

        private function skipSpaces($text, $offset)
        {
            if ($offset >= strlen($text)) {
                return $offset;
            }

            return $offset + strspn($text, self::SPACES, $offset);
        }

        private function assertPlainDefinition($rest)
        {
            $open = strspn($rest, " \t\r\n");
            if (substr($rest, $open, 1) !== '(') {
                throw $this->refused();
            }
            $close = $this->closingParenthesis($rest, $open);
            $options = substr($rest, $close + 1);
            $option = '/\G\s*,?\s*(' . self::TABLE_OPTION . ')\s*=?\s*(\'(?:[^\'\\\\]++|\\\\.|\'\')*+\'|[A-Za-z0-9_]+)/Ai';
            $offset = 0;
            while (preg_match($option, $options, $match, 0, $offset)) {
                if (strcasecmp($match[1], 'ENGINE') === 0 && !in_array(strtolower($match[2]), self::ENGINES, true)) {
                    throw $this->refused();
                }
                $offset += strlen($match[0]);
            }
            if (!preg_match('/\A\s*;\s*\z/', substr($options, $offset))) {
                throw $this->refused();
            }
        }

        private function closingParenthesis($text, $open)
        {
            $depth = 0;
            $element = '';
            $length = strlen($text);
            for ($i = $open; $i < $length; $i++) {
                $char = $text[$i];
                if ($char === "'" || $char === '"' || $char === '`') {
                    $i = $this->literalEnd($text, $i);
                    $element .= $char . $char;
                    continue;
                }
                if ($char === '(') {
                    $depth++;
                    if ($depth === 1) {
                        continue;
                    }
                }
                if ($char === ')') {
                    $depth--;
                    if ($depth === 0) {
                        $this->assertDefinitionElement($element);

                        return $i;
                    }
                }
                if ($char === ',' && $depth === 1) {
                    $this->assertDefinitionElement($element);
                    $element = '';
                    continue;
                }
                $element .= $char;
            }

            throw $this->refused();
        }

        private function literalEnd($text, $start)
        {
            $quote = $text[$start];
            $stops = $quote === '`' ? '`' : $quote . '\\';
            $length = strlen($text);
            $i = $start + 1;
            while ($i < $length) {
                $i += strcspn($text, $stops, $i);
                if ($i >= $length) {
                    break;
                }
                if ($text[$i] === '\\' || ($i + 1 < $length && $text[$i + 1] === $quote)) {
                    $i += 2;
                    continue;
                }

                return $i;
            }

            throw $this->refused();
        }

        /**
         * @param string $element one definition between the top-level commas, every literal reduced to its two quotes
         */
        private function assertDefinitionElement($element)
        {
            if (!preg_match(self::DEFINITION, $element) || preg_match('/\/\*|--|#|\bREFERENCES\b|\bLOAD_FILE\s*\(/i', $element)) {
                throw $this->refused();
            }
        }

        private function refused()
        {
            return new UmbrellaRestoreV5RunnerFailure('DB_STATEMENT_REFUSED');
        }
    }
endif;

if (!class_exists('UmbrellaRestoreV5TableNameRule', false)):
    final class UmbrellaRestoreV5TableNameRule
    {
        /**
         * @param mixed $name
         *
         * @return string the name between backticks
         */
        public static function quoted($name)
        {
            if (!is_string($name) || !preg_match('/^[A-Za-z0-9_]{1,64}$/D', $name)) {
                throw new UmbrellaRestoreV5RunnerFailure('DB_NAME_INVALID');
            }

            return '`' . $name . '`';
        }
    }
endif;

if (!class_exists('UmbrellaRestoreV5CommitEntries', false)):
    class UmbrellaRestoreV5CommitEntries
    {
        /**
         * @return int index of the last staged entry of the verified manifest, -1 when there is none
         */
        public static function last(UmbrellaRestoreV5Journal $journal)
        {
            $total = $journal->get('files.manifest.total');
            $upTo = $journal->get('files.cursor.upTo');
            if (!is_numeric($total) || !is_numeric($upTo)) {
                return -1;
            }

            return min((int) $upTo, (int) $total - 1);
        }

        public static function total(UmbrellaRestoreV5Journal $journal)
        {
            return (int) $journal->get('files.manifest.total', 0);
        }

        /**
         * @return array|null
         */
        public static function get(UmbrellaRestoreV5Journal $journal, $index)
        {
            $entry = $journal->get('files.entries.' . $index);
            if (!is_array($entry) || !isset($entry['path']) || !is_string($entry['path'])) {
                return null;
            }

            return $entry;
        }

        public static function isCommittable($entry)
        {
            return is_array($entry)
                && isset($entry['kind'], $entry['staged'])
                && $entry['kind'] === 'file'
                && $entry['staged'] === true
                && $entry['path'] !== 'restore.php';
        }

        /**
         * @return string[] relative paths the commit wrote
         */
        public static function touchedPaths(UmbrellaRestoreV5Journal $journal)
        {
            $paths = [];
            $last = self::last($journal);
            for ($index = 0; $index <= $last; $index++) {
                $entry = self::get($journal, $index);
                if (self::isCommittable($entry)) {
                    $paths[] = $entry['path'];
                }
            }

            return $paths;
        }

        public static function stagedPath(UmbrellaRestoreV5RunContext $context, $index)
        {
            return $context->stagingDir() . '/' . (int) $index . '.umbstage';
        }

        public static function keptPath(UmbrellaRestoreV5RunContext $context, $index)
        {
            return $context->rollbackDir() . '/' . (int) $index . '.umbstage';
        }
    }
endif;

if (!class_exists('UmbrellaRestoreV5CommitFilesystem', false)):
    class UmbrellaRestoreV5CommitFilesystem
    {
        public function exists($path)
        {
            clearstatcache(true, $path);

            return file_exists($path) || is_link($path);
        }

        public function isLink($path)
        {
            clearstatcache(true, $path);

            return is_link($path);
        }

        public function isDir($path)
        {
            clearstatcache(true, $path);

            return !is_link($path) && is_dir($path);
        }

        /**
         * A regular file that is not a link and has no other hard link: moving or writing it
         * never reaches a file elsewhere.
         */
        public function isFile($path)
        {
            clearstatcache(true, $path);

            return !is_link($path) && is_file($path) && $this->linkCount($path) === 1;
        }

        public function linkCount($path)
        {
            $stat = @lstat($path);

            return is_array($stat) ? (int) $stat['nlink'] : 0;
        }

        public function rename($from, $to)
        {
            return @rename($from, $to);
        }

        public function copy($from, $to)
        {
            return @copy($from, $to);
        }

        public function unlink($path)
        {
            return @unlink($path);
        }

        public function mkdir($path, $mode)
        {
            if (!@mkdir($path, $mode)) {
                return $this->isDir($path);
            }
            @chmod($path, $mode);

            return true;
        }

        public function rmdir($path)
        {
            return @rmdir($path);
        }

        public function chmod($path, $mode)
        {
            return @chmod($path, $mode);
        }

        public function hash($path)
        {
            $hash = @hash_file('sha256', $path);

            return is_string($hash) ? $hash : null;
        }

        /**
         * @return string[]
         */
        public function listDir($path)
        {
            $names = @scandir($path);
            if (!is_array($names)) {
                return [];
            }

            return array_values(array_diff($names, ['.', '..']));
        }

        public function size($path)
        {
            $stat = @lstat($path);

            return is_array($stat) ? (int) $stat['size'] : 0;
        }

        public function mode($path)
        {
            $stat = @lstat($path);

            return is_array($stat) ? ($stat['mode'] & 07777) : 0;
        }

        public function device($path)
        {
            $stat = @stat($path);

            return is_array($stat) ? $stat['dev'] : null;
        }
    }
endif;

if (!class_exists('UmbrellaRestoreV5CommitPolicy', false)):
    class UmbrellaRestoreV5CommitPolicy
    {
        const STAGING_SWITCH = true;
        const IN_PLACE_WHEN_GRANTS_UNKNOWN = true;
        const DISCARD_FREED_BYTES_INCLUDE_TABLES = false;
        const HOME_PROBE_MAX_TIMEOUT = 10;
        const HOME_PROBE_DEADLINE_MARGIN = 1;
        const HOME_PROBE_VERIFY_TLS = true;
        const VERIFY_GATE_FROM_STEP = true;
    }
endif;

if (!class_exists('UmbrellaRestoreV5CommitState', false)):
    class UmbrellaRestoreV5CommitState
    {
        const STARTED = 'started';
        const DONE = 'done';
        const ROLLED_BACK = 'rolledBack';

        /**
         * @return array{filesDone:int, rolledBack:int, tablesDone:int}
         */
        public static function read($journal)
        {
            $commit = $journal->get('commit');
            if (!is_array($commit)) {
                $commit = [];
            }

            return [
                'filesDone' => isset($commit['files']['done']) ? (int) $commit['files']['done'] : 0,
                'rolledBack' => isset($commit['files']['rolledBack']) ? (int) $commit['files']['rolledBack'] : 0,
                'tablesDone' => isset($commit['tables']['done']) ? (int) $commit['tables']['done'] : 0,
            ];
        }

        public static function write($journal, $filesDone, $rolledBack, $tablesDone)
        {
            $journal->set('commit', [
                'files' => ['done' => (int) $filesDone, 'rolledBack' => (int) $rolledBack],
                'tables' => ['done' => (int) $tablesDone],
            ]);
        }

        public static function status($journal)
        {
            $status = $journal->get('commitState');

            return is_string($status) ? $status : null;
        }

        /**
         * A commit that began and did not end: still started, or rolled back with its tables not switched back yet.
         *
         * @return bool
         */
        public static function unresolved($journal)
        {
            $status = self::status($journal);

            return $status === self::STARTED
                || ($status === self::ROLLED_BACK && !is_int($journal->get('rollbackTables')));
        }
    }
endif;

if (!class_exists('UmbrellaRestoreV5FileSwitch', false)):
    class UmbrellaRestoreV5FileSwitch
    {
        private $fs;
        private $context;
        private $target;

        public function __construct(UmbrellaRestoreV5CommitFilesystem $fs, UmbrellaRestoreV5RunContext $context, UmbrellaRestoreV5LiveTarget $target)
        {
            $this->fs = $fs;
            $this->context = $context;
            $this->target = $target;
        }

        /**
         * Puts the staged file of an entry at its live path. The state of the three paths tells
         * how far a killed call went, so the entry is never renamed twice.
         *
         * @throws UmbrellaRestoreV5RunnerFailure
         */
        public function forward($index, array $entry, $inPlace)
        {
            $live = $this->target->resolve($entry['path']);
            $staged = UmbrellaRestoreV5CommitEntries::stagedPath($this->context, $index);
            $kept = UmbrellaRestoreV5CommitEntries::keptPath($this->context, $index);
            foreach ([$staged, $kept, $live] as $path) {
                if ($this->fs->exists($path) && !$this->fs->isFile($path)) {
                    $this->target->refuse($entry['path']);
                }
            }
            if ($this->fs->exists($staged)) {
                $entry = $this->makeParents($index, $entry);
                if ($inPlace) {
                    $this->copyInPlace($staged, $live, $entry['mode']);

                    return;
                }
                $this->switchStaged($staged, $live, $kept);
            } elseif ($this->fs->hash($live) !== $entry['hash']) {
                throw new UmbrellaRestoreV5RunnerFailure('FILE_RENAME_FAILED');
            }
            $this->fs->chmod($live, UmbrellaRestoreV5FileMode::liveFile($entry['mode']));
            if (!$inPlace && $this->fs->exists($kept)) {
                $entry['replaced'] = true;
                $this->context->journal()->set('files.entries.' . (int) $index, $entry);
            }
        }

        private function switchStaged($staged, $live, $kept)
        {
            $movedNow = false;
            if ($this->fs->exists($live) && !$this->fs->exists($kept)) {
                if (!$this->fs->rename($live, $kept)) {
                    throw new UmbrellaRestoreV5RunnerFailure('FILE_RENAME_FAILED');
                }
                $movedNow = true;
            }
            if (!$this->fs->rename($staged, $live)) {
                if ($movedNow) {
                    $this->fs->rename($kept, $live);
                }
                throw new UmbrellaRestoreV5RunnerFailure('FILE_RENAME_FAILED');
            }
        }

        private function copyInPlace($staged, $live, $mode)
        {
            if (!$this->fs->copy($staged, $live)) {
                throw new UmbrellaRestoreV5RunnerFailure('WRITE_FAILED');
            }
            $this->fs->chmod($live, UmbrellaRestoreV5FileMode::liveFile($mode));
            if (!$this->fs->unlink($staged)) {
                throw new UmbrellaRestoreV5RunnerFailure('WRITE_FAILED');
            }
        }

        /**
         * Creates the missing parent folders of an entry. They are added to the entry's createdDirs
         * and the journal is saved before the first mkdir, so the rollback knows every folder the
         * commit created even after a kill, and removes only those.
         *
         * @return array the entry, with createdDirs when the commit created a folder for it
         */
        private function makeParents($index, array $entry)
        {
            $segments = explode('/', $entry['path']);
            array_pop($segments);
            $missing = [];
            $relative = '';
            foreach ($segments as $segment) {
                $relative = $relative === '' ? $segment : $relative . '/' . $segment;
                if (!$this->fs->isDir($this->context->siteRoot() . '/' . $relative)) {
                    $missing[] = $relative;
                }
            }
            if ($missing === []) {
                return $entry;
            }
            $recorded = isset($entry['createdDirs']) && is_array($entry['createdDirs']) ? $entry['createdDirs'] : [];
            $entry['createdDirs'] = array_values(array_unique(array_merge($recorded, $missing)));
            $journal = $this->context->journal();
            $journal->set('files.entries.' . (int) $index, $entry);
            $journal->save();
            foreach ($missing as $dir) {
                if (!$this->fs->mkdir($this->context->siteRoot() . '/' . $dir, UmbrellaRestoreV5FileMode::liveDir())) {
                    throw new UmbrellaRestoreV5RunnerFailure('WRITE_FAILED');
                }
            }

            return $entry;
        }
    }
endif;

if (!class_exists('UmbrellaRestoreV5HomeProbe', false)):
    class UmbrellaRestoreV5HomeProbe
    {
        /**
         * Requests the home page once and keeps only the status code, 0 when there is none.
         */
        public function status($url, $timeout)
        {
            $parts = is_string($url) ? parse_url($url) : false;
            if (!is_array($parts) || !isset($parts['scheme'], $parts['host']) || $parts['host'] === '' || $timeout <= 0) {
                return 0;
            }
            $scheme = strtolower($parts['scheme']);
            if ($scheme !== 'http' && $scheme !== 'https') {
                return 0;
            }
            $secure = $scheme === 'https';
            $port = isset($parts['port']) ? (int) $parts['port'] : ($secure ? 443 : 80);
            $path = isset($parts['path']) && $parts['path'] !== '' ? $parts['path'] : '/';
            if (isset($parts['query'])) {
                $path .= '?' . $parts['query'];
            }
            $host = strpos($parts['host'], ':') !== false && $parts['host'][0] !== '[' ? '[' . $parts['host'] . ']' : $parts['host'];
            $endsAt = microtime(true) + $timeout;
            $socket = $this->connect(($secure ? 'ssl://' : 'tcp://') . $host . ':' . $port, $parts['host'], $timeout);
            if ($socket === false) {
                return 0;
            }
            $hostHeader = isset($parts['port']) ? $host . ':' . $port : $host;
            $request = 'GET ' . $path . " HTTP/1.1\r\nHost: " . $hostHeader . "\r\nUser-Agent: WPUmbrella-Restore\r\nAccept: text/html\r\nConnection: close\r\n\r\n";
            $line = '';
            if (@fwrite($socket, $request) === strlen($request)) {
                $line = $this->statusLine($socket, $endsAt);
            }
            @fclose($socket);

            return preg_match('#^HTTP/\d(?:\.\d)? (\d{3})(?: |$)#', $line, $match) === 1 ? (int) $match[1] : 0;
        }

        private function connect($address, $peerName, $timeout)
        {
            $ssl = [
                'verify_peer' => UmbrellaRestoreV5CommitPolicy::HOME_PROBE_VERIFY_TLS,
                'verify_peer_name' => UmbrellaRestoreV5CommitPolicy::HOME_PROBE_VERIFY_TLS,
                'peer_name' => $peerName,
                'SNI_enabled' => true,
            ];
            $context = stream_context_create(['ssl' => $ssl]);
            $socket = @stream_socket_client($address, $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT, $context);

            return is_resource($socket) ? $socket : false;
        }

        private function statusLine($socket, $endsAt)
        {
            $line = '';
            while (strpos($line, "\n") === false && strlen($line) < 256) {
                $left = $endsAt - microtime(true);
                if ($left <= 0) {
                    return '';
                }
                stream_set_timeout($socket, (int) $left, (int) (($left - (int) $left) * 1000000));
                $chunk = @fread($socket, 256 - strlen($line));
                if ($chunk === false || $chunk === '') {
                    $meta = stream_get_meta_data($socket);
                    if ($meta['timed_out'] || $meta['eof']) {
                        return '';
                    }
                    continue;
                }
                $line .= $chunk;
            }
            $end = strpos($line, "\n");

            return rtrim($end === false ? $line : substr($line, 0, $end), "\r");
        }
    }
endif;

if (!class_exists('UmbrellaRestoreV5InPlaceDetector', false)):
    class UmbrellaRestoreV5InPlaceDetector
    {
        private $fs;

        public function __construct(UmbrellaRestoreV5CommitFilesystem $fs)
        {
            $this->fs = $fs;
        }

        /**
         * The switch needs one filesystem for the three trees and ALTER plus DROP for RENAME TABLE.
         */
        public function inPlace(UmbrellaRestoreV5RunContext $context, $db)
        {
            if (!UmbrellaRestoreV5CommitPolicy::STAGING_SWITCH) {
                return true;
            }
            $device = $this->fs->device($context->siteRoot());
            $devices = [$this->fs->device($context->stagingDir()), $this->fs->device(dirname($context->rollbackDir()))];
            if ($device === null || $devices !== [$device, $device]) {
                return true;
            }
            $privileges = $this->privileges($db);
            if ($privileges === null) {
                return UmbrellaRestoreV5CommitPolicy::IN_PLACE_WHEN_GRANTS_UNKNOWN;
            }

            return !(in_array('ALTER', $privileges, true) && in_array('DROP', $privileges, true));
        }

        /**
         * @return string[]|null privileges on every database or on the current one, null when unknown
         */
        private function privileges($db)
        {
            $result = $db->query('SELECT DATABASE()');
            $grants = $db->query('SHOW GRANTS FOR CURRENT_USER()');
            if ($result === false || $grants === false) {
                return null;
            }
            $database = (string) $result->fetch_row()[0];
            $privileges = [];
            while ($row = $grants->fetch_row()) {
                if (!preg_match('/^GRANT (.+?) ON (\S+) TO /i', (string) $row[0], $match) || !$this->covers($match[2], $database)) {
                    continue;
                }
                foreach (explode(',', strtoupper($match[1])) as $privilege) {
                    $privilege = trim($privilege);
                    if ($privilege === 'ALL' || $privilege === 'ALL PRIVILEGES') {
                        array_push($privileges, 'ALTER', 'DROP');
                    } else {
                        $privileges[] = $privilege;
                    }
                }
            }

            return $privileges;
        }

        private function covers($target, $database)
        {
            if (!preg_match('/^(`(?:[^`]|``)*`|\*)\.\*$/', $target, $match)) {
                return false;
            }
            if ($match[1] === '*') {
                return true;
            }
            $pattern = str_replace('``', '`', substr($match[1], 1, -1));
            $regex = '';
            $length = strlen($pattern);
            for ($i = 0; $i < $length; $i++) {
                $char = $pattern[$i];
                if ($char === '\\' && $i + 1 < $length) {
                    $regex .= preg_quote($pattern[++$i], '/');
                } elseif ($char === '_') {
                    $regex .= '.';
                } elseif ($char === '%') {
                    $regex .= '.*';
                } else {
                    $regex .= preg_quote($char, '/');
                }
            }

            return preg_match('/^' . $regex . '$/s', $database) === 1;
        }
    }
endif;

if (!class_exists('UmbrellaRestoreV5LiveTarget', false)):
    class UmbrellaRestoreV5LiveTarget
    {
        private $guard;
        private $context;
        private $fs;

        public function __construct(UmbrellaRestoreV5PathGuard $guard, UmbrellaRestoreV5RunContext $context, UmbrellaRestoreV5CommitFilesystem $fs)
        {
            $this->guard = $guard;
            $this->context = $context;
            $this->fs = $fs;
        }

        /**
         * Resolves the live path of an entry through PathGuard.
         *
         * @return string absolute live path
         * @throws UmbrellaRestoreV5RunnerFailure
         */
        public function resolve($relativePath)
        {
            try {
                $target = $this->guard->resolveTarget($relativePath);
                $this->guard->assertNoSymlinkBetween($this->context->siteRoot(), $target);
                if ($this->fs->isLink($target)) {
                    throw new UmbrellaRestoreV5RunnerFailure('PATH_REFUSED');
                }

                return $target;
            } catch (UmbrellaRestoreV5RunnerFailure $failure) {
                if ($failure->failureCode() === 'PATH_REFUSED') {
                    $this->keepRefused($relativePath);
                }
                throw $failure;
            }
        }

        /**
         * @throws UmbrellaRestoreV5RunnerFailure
         */
        public function refuse($relativePath)
        {
            $this->keepRefused($relativePath);
            throw new UmbrellaRestoreV5RunnerFailure('PATH_REFUSED');
        }

        private function keepRefused($relativePath)
        {
            $journal = $this->context->journal();
            if ($journal->get('pathRefused') === null) {
                $journal->set('pathRefused', (string) $relativePath);
            }
        }
    }
endif;

if (!class_exists('UmbrellaRestoreV5OldTables', false)):
    class UmbrellaRestoreV5OldTables
    {
        const JOURNAL_KEY = 'liveTablesAtCommit';

        /**
         * Keeps the run tables that have a live table before the commit swaps them: only those
         * leave an umbo_ table behind (B14).
         *
         * @throws UmbrellaRestoreV5RunnerFailure ROLLBACK_LEFTOVERS when an umbo_ table of the run already exists
         */
        public static function record(UmbrellaRestoreV5RunContext $context, $db)
        {
            $existing = self::existing($db);
            $live = [];
            foreach (array_keys(self::runTables($context)) as $name) {
                if (isset($existing[UmbrellaRestoreV5TableName::shadow('o', $context->token(), (string) $name)])) {
                    throw new UmbrellaRestoreV5RunnerFailure('ROLLBACK_LEFTOVERS');
                }
                if (isset($existing[(string) $name])) {
                    $live[] = (string) $name;
                }
            }
            $context->journal()->set(self::JOURNAL_KEY, $live);
        }

        /**
         * A table swapped against a live one needs its umbo_ table to come back (B14).
         *
         * @throws UmbrellaRestoreV5RunnerFailure ROLLBACK_SOURCE_MISSING, MYSQL_<errno>
         */
        public static function assertKept(UmbrellaRestoreV5RunContext $context, $db)
        {
            $live = $context->journal()->get(self::JOURNAL_KEY, []);
            if (!is_array($live) || $live === []) {
                return;
            }
            $tables = self::runTables($context);
            $existing = self::existing($db);
            foreach ($live as $name) {
                $shadow = isset($tables[$name]['shadow']) ? (string) $tables[$name]['shadow'] : '';
                $old = UmbrellaRestoreV5TableName::shadow('o', $context->token(), (string) $name);
                if (!isset($existing[$shadow]) && !isset($existing[$old])) {
                    throw new UmbrellaRestoreV5RunnerFailure('ROLLBACK_SOURCE_MISSING');
                }
            }
        }

        private static function runTables(UmbrellaRestoreV5RunContext $context)
        {
            $tables = $context->journal()->get('database.tables', []);

            return is_array($tables) ? $tables : [];
        }

        /**
         * @return array<string, true> every table of the current database
         */
        private static function existing($db)
        {
            $result = $db->query('SHOW TABLES');
            if ($result === false) {
                throw new UmbrellaRestoreV5RunnerFailure('MYSQL_' . (int) $db->errno);
            }
            $names = [];
            while ($row = $result->fetch_row()) {
                $names[(string) $row[0]] = true;
            }

            return $names;
        }
    }
endif;

if (!interface_exists('UmbrellaRestoreV5PhpCache', false)):
    interface UmbrellaRestoreV5PhpCache
    {
        /**
         * @return bool true when the cache dropped the file or did not hold it
         */
        public function invalidate($absolutePath, $force);
    }
endif;

if (!class_exists('UmbrellaRestoreV5RunnerTree', false)):
    class UmbrellaRestoreV5RunnerTree
    {
        private $fs;

        public function __construct(UmbrellaRestoreV5CommitFilesystem $fs)
        {
            $this->fs = $fs;
        }

        /**
         * Removes a runner directory without following links.
         *
         * @return int bytes of the regular files removed
         * @throws UmbrellaRestoreV5RunnerFailure WRITE_FAILED
         */
        public function remove($path)
        {
            if ($this->fs->isLink($path)) {
                $this->unlink($path);

                return 0;
            }
            if (!$this->fs->exists($path)) {
                return 0;
            }
            if (!$this->fs->isDir($path)) {
                $bytes = $this->fs->isFile($path) ? $this->fs->size($path) : 0;
                $this->unlink($path);

                return $bytes;
            }
            $bytes = 0;
            foreach ($this->fs->listDir($path) as $name) {
                $bytes += $this->remove($path . '/' . $name);
            }
            if (!$this->fs->rmdir($path)) {
                throw new UmbrellaRestoreV5RunnerFailure('WRITE_FAILED');
            }

            return $bytes;
        }

        private function unlink($path)
        {
            if (!$this->fs->unlink($path)) {
                throw new UmbrellaRestoreV5RunnerFailure('WRITE_FAILED');
            }
        }
    }
endif;

if (!class_exists('UmbrellaRestoreV5CleanupAction', false)):
    class UmbrellaRestoreV5CleanupAction implements UmbrellaRestoreV5RunnerAction
    {
        const DROPPED_TABLE_KINDS = ['umbs', 'umbp'];
        /** restore.rollback answers these codes when there is nothing it may undo; the cleanup goes on. */
        const NOTHING_TO_ROLL_BACK = ['COMMIT_NOT_DONE', 'ROLLBACK_IN_PLACE'];

        private $rollback;

        public function __construct(?UmbrellaRestoreV5RunnerAction $rollback = null)
        {
            $this->rollback = $rollback;
        }

        /**
         * The cleanup of the run first rolls back a commit that began and did not end (freeze-D D11, Cyrille
         * 2026-12-10): the worker never knows whether a commit whose answer it lost went through, the journal does.
         * A rollback that fails keeps the whole run on the site, for the retention that began with its first failure
         * (Cyrille, 2026-12-10, choice f); past it, the cleanup goes on without the rollback. A commit that ended done is
         * kept.
         *
         * Then it drops the shadow and paper tables, removes the staging directory and every
         * wp-umbrella-restore-<32 hex>.php runner of the site root, keeps the spent request values in the rollback
         * directory and dates it for the retention delay, and removes the runtime directory last. A runtime directory
         * that this request created at the gateway is removed without being reported, after its spent request values
         * went to a rollback directory already next to it that outlives them, keeping that directory's date, or to a
         * new one of its token.
         *
         * @param UmbrellaRestoreV5RequestContext $context
         * @param array $body
         * @return UmbrellaRestoreV5ActionResult
         */
        public function handle(UmbrellaRestoreV5RunContext $context, array $body)
        {
            $journal = $context->journal();

            if (UmbrellaRestoreV5CommitState::unresolved($journal) && UmbrellaRestoreV5Dispatcher::isOwnRun($journal, $context)
                && !UmbrellaRestoreV5RollbackAction::retentionOver($journal, $context)
            ) {
                $rollback = $this->rollBack($context, $body);

                if ($rollback !== null) {
                    return $rollback;
                }
            }

            $commit = UmbrellaRestoreV5CommitState::status($journal);
            UmbrellaRestoreV5RunTables::drop(
                $context->siteRoot(),
                [$context->token()],
                self::DROPPED_TABLE_KINDS,
                isset($body['database']) && is_array($body['database']) ? $body['database'] : null
            );

            $removed = [];
            $staging = $context->stagingDir();

            if ((is_link($staging) || file_exists($staging)) && UmbrellaRestoreV5Tree::remove($staging)) {
                $removed[] = basename($staging);
            }

            foreach (UmbrellaRestoreV5Runtime::children($context->siteRoot()) as $name) {
                $runner = $context->siteRoot() . '/' . $name;

                if (UmbrellaRestoreV5Entry::isRootName($name) && (is_link($runner) || is_file($runner)) && @unlink($runner)) {
                    $removed[] = $name;
                }
            }

            $runtimeCreated = $context->value('runtimeCreated', false);
            $rollback = $runtimeCreated ? self::nonceRollbackDir($context) : $context->rollbackDir();

            if (!is_link($rollback)) {
                $date = $rollback === $context->rollbackDir() ? $context->now() : filemtime($rollback);

                if (UmbrellaRestoreV5Tree::isOwnedDirectory($rollback) || @mkdir($rollback, UmbrellaRestoreV5FileMode::RUNNER_DIR)) {
                    UmbrellaRestoreV5NonceStore::retire($context->runtimeDir(), $rollback);
                    @touch($rollback, $date);
                }
            }

            if (UmbrellaRestoreV5Tree::remove($context->runtimeDir()) && !$runtimeCreated) {
                $removed[] = basename($context->runtimeDir());
            }

            return UmbrellaRestoreV5ActionResult::ok($commit === null ? ['removed' => $removed] : ['removed' => $removed, 'commit' => $commit]);
        }

        /**
         * @param UmbrellaRestoreV5RunContext $context
         * @param array $body
         * @return UmbrellaRestoreV5ActionResult|null null when the cleanup goes on
         */
        private function rollBack(UmbrellaRestoreV5RunContext $context, array $body)
        {
            $action = $this->rollback === null ? UmbrellaRestoreV5ActionRegistry::create('restore.rollback') : $this->rollback;

            if ($action === null) {
                throw new UmbrellaRestoreV5RunnerFailure('ROLLBACK_FAILED');
            }

            try {
                $result = $action->handle($context, $body);
            } catch (UmbrellaRestoreV5RunnerFailure $failure) {
                $code = $failure->failureCode();

                if (in_array($code, self::NOTHING_TO_ROLL_BACK, true)) {
                    return null;
                }

                if (in_array($code, UmbrellaRestoreV5RollbackAction::RETRIED_CODES, true)) {
                    throw $failure;
                }

                throw new UmbrellaRestoreV5RunnerFailure('ROLLBACK_FAILED', ['code' => $code]);
            }

            return $result->isOk() && $result->isDone() ? null : $result;
        }

        /**
         * A rollback directory already next to the runtime that the sweep keeps for ten more minutes at least, or the
         * one of this token when there is none.
         *
         * @param UmbrellaRestoreV5RunContext $context
         * @return string
         */
        protected static function nonceRollbackDir(UmbrellaRestoreV5RunContext $context)
        {
            $parent = dirname($context->runtimeDir());
            $keptAfter = $context->now() - UmbrellaRestoreV5Sweeper::ORPHAN_SECONDS + 2 * UmbrellaRestoreV5NonceStore::WINDOW_SECONDS;

            foreach (UmbrellaRestoreV5Runtime::children($parent) as $child) {
                $path = $parent . '/' . $child;

                if (preg_match(UmbrellaRestoreV5Runtime::ROLLBACK_PATTERN, $child) && UmbrellaRestoreV5Tree::isOwnedDirectory($path)
                    && filemtime($path) > $keptAfter
                ) {
                    return $path;
                }
            }

            return $context->rollbackDir();
        }
    }
endif;

if (!class_exists('UmbrellaRestoreV5CommitAction', false)):
    class UmbrellaRestoreV5CommitAction implements UmbrellaRestoreV5RunnerAction
    {
        private $committer;
        private $guard;
        private $fs;

        public function __construct(
            ?UmbrellaRestoreV5DatabaseCommitter $committer = null,
            ?UmbrellaRestoreV5PathGuard $guard = null,
            ?UmbrellaRestoreV5CommitFilesystem $fs = null
        ) {
            $this->committer = $committer;
            $this->guard = $guard;
            $this->fs = $fs === null ? new UmbrellaRestoreV5CommitFilesystem() : $fs;
        }

        public function handle(UmbrellaRestoreV5RunContext $context, array $body)
        {
            if ($context->mode() !== UmbrellaRestoreV5RunMode::REAL) {
                throw new UmbrellaRestoreV5RunnerFailure('MODE_REFUSED');
            }
            $db = $context->database(isset($body['database']) && is_array($body['database']) ? $body['database'] : null);
            $journal = $context->journal();
            $expected = $journal->get('files.cursor.manifestFingerprint');
            if (!isset($body['manifestFingerprint']) || !is_string($expected) || $expected === '' || $body['manifestFingerprint'] !== $expected) {
                throw new UmbrellaRestoreV5RunnerFailure('MANIFEST_FINGERPRINT_MISMATCH');
            }

            $status = UmbrellaRestoreV5CommitState::status($journal);
            if ($status === UmbrellaRestoreV5CommitState::ROLLED_BACK) {
                throw new UmbrellaRestoreV5RunnerFailure('RUN_ROLLED_BACK');
            }
            if ($status === UmbrellaRestoreV5CommitState::DONE) {
                return $this->result($journal, true);
            }
            if ($this->fs->isLink($context->stagingDir()) || $this->fs->isLink($context->rollbackDir())) {
                throw new UmbrellaRestoreV5RunnerFailure('PATH_REFUSED');
            }
            if ($status === null) {
                $this->assertVerified($journal);
                $this->begin($context, $db);
            }

            $inPlace = (bool) $journal->get('inPlace');
            $guard = $this->guard === null ? new UmbrellaRestoreV5SitePathGuard($context->siteRoot()) : $this->guard;
            $target = new UmbrellaRestoreV5LiveTarget($guard, $context, $this->fs);
            $restoresFiles = in_array('STREAM_FILES', (array) $journal->get('start.plan', []), true);
            if ($restoresFiles && !$this->switchFiles($context, $target, $inPlace)) {
                return $this->result($journal, false);
            }
            if ($context->now() >= $context->deadline()) {
                return $this->result($journal, false);
            }
            $state = UmbrellaRestoreV5CommitState::read($journal);
            if (!$inPlace && $state['tablesDone'] === 0) {
                $tables = (int) $this->committer()->commit($context);
                UmbrellaRestoreV5CommitState::write($journal, $state['filesDone'], 0, $tables);
            }
            $journal->set('commitState', UmbrellaRestoreV5CommitState::DONE);

            return $this->result($journal, true);
        }

        /**
         * The last successful action must be the last verify of the run: verify_database when the
         * run imported tables, verify_files otherwise.
         *
         * @throws UmbrellaRestoreV5RunnerFailure VERIFY_REQUIRED
         */
        private function assertVerified(UmbrellaRestoreV5Journal $journal)
        {
            if (!UmbrellaRestoreV5CommitPolicy::VERIFY_GATE_FROM_STEP) {
                return;
            }
            $step = $journal->get('step');
            $tables = $journal->get('database.tables');
            if ($step === 'restore.verify_database' || ($step === 'restore.verify_files' && empty($tables))) {
                return;
            }
            throw new UmbrellaRestoreV5RunnerFailure('VERIFY_REQUIRED');
        }

        /**
         * Chooses the switch or the in-place copy once for the whole run (REQ-COM-5). A switch starts only on an
         * empty rollback directory and without umbo_ tables, so a rollback never puts back what another run kept.
         *
         * @throws UmbrellaRestoreV5RunnerFailure ROLLBACK_LEFTOVERS, WRITE_FAILED
         */
        private function begin(UmbrellaRestoreV5RunContext $context, $db)
        {
            $detector = new UmbrellaRestoreV5InPlaceDetector($this->fs);
            $inPlace = $detector->inPlace($context, $db);
            if (!$inPlace) {
                if ($this->fs->listDir($context->rollbackDir()) !== []) {
                    throw new UmbrellaRestoreV5RunnerFailure('ROLLBACK_LEFTOVERS');
                }
                UmbrellaRestoreV5OldTables::record($context, $db);
                if (!$this->fs->mkdir($context->rollbackDir(), UmbrellaRestoreV5FileMode::RUNNER_DIR)) {
                    throw new UmbrellaRestoreV5RunnerFailure('WRITE_FAILED');
                }
                UmbrellaRestoreV5Runtime::protect($context->rollbackDir());
            }
            $journal = $context->journal();
            $journal->set('inPlace', $inPlace);
            $journal->set('commitState', UmbrellaRestoreV5CommitState::STARTED);
            UmbrellaRestoreV5CommitState::write($journal, 0, 0, 0);
            $journal->save();
        }

        /**
         * @return bool false when the deadline passed before the last entry
         */
        private function switchFiles(UmbrellaRestoreV5RunContext $context, UmbrellaRestoreV5LiveTarget $target, $inPlace)
        {
            $journal = $context->journal();
            $switch = new UmbrellaRestoreV5FileSwitch($this->fs, $context, $target);
            $saved = UmbrellaRestoreV5CommitState::read($journal)['filesDone'];
            $done = 0;
            $last = UmbrellaRestoreV5CommitEntries::last($journal);
            for ($index = 0; $index <= $last; $index++) {
                $entry = UmbrellaRestoreV5CommitEntries::get($journal, $index);
                if (!UmbrellaRestoreV5CommitEntries::isCommittable($entry)) {
                    continue;
                }
                if ($done < $saved) {
                    $done++;
                    continue;
                }
                if ($context->now() >= $context->deadline()) {
                    return false;
                }
                $switch->forward($index, $entry, $inPlace);
                $done++;
                UmbrellaRestoreV5CommitState::write($journal, $done, 0, 0);
            }

            return true;
        }

        private function result(UmbrellaRestoreV5Journal $journal, $done)
        {
            $state = UmbrellaRestoreV5CommitState::read($journal);

            return UmbrellaRestoreV5ActionResult::ok([
                'files' => $state['filesDone'],
                'tables' => $state['tablesDone'],
                'inPlace' => (bool) $journal->get('inPlace'),
            ], $done);
        }

        private function committer()
        {
            if ($this->committer === null) {
                $this->committer = new UmbrellaRestoreV5ShadowTableCommitter();
            }

            return $this->committer;
        }
    }
endif;

if (!class_exists('UmbrellaRestoreV5DepositAction', false)):
    class UmbrellaRestoreV5DepositAction implements UmbrellaRestoreV5RunnerAction
    {
        const TEMPORARY_PREFIX = '.umb-deposit-';
        const RUNNER_MODE = 0644;

        /**
         * Copies the running gateway file to the site root under a random wp-umbrella-restore-<32 hex>.php name,
         * through a temporary file of the site root, then copies the key file and its path into the runtime directory.
         * A runner of the same bytes already at the site root is answered again instead of a new copy. No other file
         * of the site root is ever replaced.
         *
         * @param UmbrellaRestoreV5RequestContext $context
         * @param array $body
         * @return UmbrellaRestoreV5ActionResult
         */
        public function handle(UmbrellaRestoreV5RunContext $context, array $body)
        {
            $source = static::source($context);
            $expected = $source === null ? false : static::expectedHash($source);

            if ($expected === false) {
                return UmbrellaRestoreV5ActionResult::fail('DEPOSIT_FAILED');
            }

            $name = self::alreadyDeposited($context->siteRoot(), $expected);

            if ($name === null) {
                $name = UmbrellaRestoreV5RootName::newName($context->option('randomBytes'));

                if (!self::copyTo($context, $source, $name, $expected)) {
                    return UmbrellaRestoreV5ActionResult::fail('DEPOSIT_FAILED');
                }
            }

            if (!static::runActive($context) && !self::copyKey($context)) {
                return UmbrellaRestoreV5ActionResult::fail('DEPOSIT_FAILED');
            }

            return UmbrellaRestoreV5ActionResult::ok(['deposited' => true, 'sha256' => $expected, 'runner' => $name]);
        }

        /**
         * @param UmbrellaRestoreV5RequestContext $context
         * @return string|null The file copied to the site root
         */
        protected static function source(UmbrellaRestoreV5RequestContext $context)
        {
            return $context->value('runnerFile');
        }

        /**
         * @param string $source
         * @return string|false The sha256 the copy at the site root must have
         */
        protected static function expectedHash($source)
        {
            return @hash_file('sha256', $source);
        }

        /**
         * @param string $siteRoot
         * @param string $expected
         * @return string|null The name of a regular runner file of these bytes
         */
        protected static function alreadyDeposited($siteRoot, $expected)
        {
            foreach (UmbrellaRestoreV5Runtime::children($siteRoot) as $name) {
                $path = $siteRoot . '/' . $name;

                if (UmbrellaRestoreV5RootName::isName($name) && !is_link($path) && is_file($path)
                    && @hash_file('sha256', $path) === $expected
                ) {
                    return $name;
                }
            }

            return null;
        }

        /**
         * @param UmbrellaRestoreV5RequestContext $context
         * @param string $source
         * @param string $name
         * @param string $expected
         * @return bool
         */
        protected static function copyTo(UmbrellaRestoreV5RequestContext $context, $source, $name, $expected)
        {
            $target = $context->siteRoot() . '/' . $name;

            if (self::taken($target)) {
                return false;
            }

            $temporary = $context->siteRoot() . '/' . self::TEMPORARY_PREFIX . bin2hex(random_bytes(8)) . '.tmp';

            if (!self::copyExclusive($source, $temporary)) {
                @unlink($temporary);

                return false;
            }

            $hook = $context->option('depositHook');

            if (is_object($hook)) {
                $hook->afterCopy($temporary, $target);
            }

            if (is_link($temporary) || @hash_file('sha256', $temporary) !== $expected
                || !@chmod($temporary, self::RUNNER_MODE) || self::taken($target) || !@rename($temporary, $target)
            ) {
                @unlink($temporary);

                return false;
            }

            return true;
        }

        /**
         * @param string $path
         * @return bool
         */
        protected static function taken($path)
        {
            clearstatcache(true, $path);

            return is_link($path) || file_exists($path);
        }

        /**
         * @param string $source
         * @param string $temporary
         * @return bool
         */
        protected static function copyExclusive($source, $temporary)
        {
            $in = @fopen($source, 'rb');

            if ($in === false) {
                return false;
            }

            $out = @fopen($temporary, 'xb');

            if ($out === false) {
                fclose($in);

                return false;
            }

            $copied = stream_copy_to_stream($in, $out);
            fclose($in);

            return fclose($out) && $copied !== false;
        }

        /**
         * @param UmbrellaRestoreV5RequestContext $context
         * @return bool
         */
        protected static function runActive(UmbrellaRestoreV5RequestContext $context)
        {
            return $context->journal()->get('run.runId') !== null
                && (int) $context->value('previousLease', 0) >= $context->now();
        }

        /**
         * @param UmbrellaRestoreV5RequestContext $context
         * @return bool
         */
        protected static function copyKey(UmbrellaRestoreV5RequestContext $context)
        {
            $keyPath = $context->value('keyPath');
            $raw = @file_get_contents($keyPath);

            return $raw !== false
                && self::writeRuntimeFile($context, UmbrellaRestoreV5RootName::RUNTIME_KEY, $raw)
                && self::writeRuntimeFile($context, UmbrellaRestoreV5RootName::RUNTIME_KEY_SOURCE, $keyPath);
        }

        /**
         * @param UmbrellaRestoreV5RequestContext $context
         * @param string $name
         * @param string $content
         * @return bool
         */
        protected static function writeRuntimeFile(UmbrellaRestoreV5RequestContext $context, $name, $content)
        {
            $path = $context->runtimeDir() . '/' . $name;
            $temporary = $path . '.' . bin2hex(random_bytes(4)) . '.tmp';

            if (@file_put_contents($temporary, $content) !== strlen($content)
                || !@chmod($temporary, UmbrellaRestoreV5FileMode::RUNNER_FILE)
                || !@rename($temporary, $path)
            ) {
                @unlink($temporary);

                return false;
            }

            return true;
        }
    }
endif;

if (!class_exists('UmbrellaRestoreV5DiscardAction', false)):
    class UmbrellaRestoreV5DiscardAction implements UmbrellaRestoreV5RunnerAction
    {
        private $committer;
        private $fs;

        public function __construct(?UmbrellaRestoreV5DatabaseCommitter $committer = null, ?UmbrellaRestoreV5CommitFilesystem $fs = null)
        {
            $this->committer = $committer;
            $this->fs = $fs === null ? new UmbrellaRestoreV5CommitFilesystem() : $fs;
        }

        public function handle(UmbrellaRestoreV5RunContext $context, array $body)
        {
            if ($context->mode() !== UmbrellaRestoreV5RunMode::PAPER) {
                throw new UmbrellaRestoreV5RunnerFailure('MODE_REFUSED');
            }
            $db = $context->database(isset($body['database']) && is_array($body['database']) ? $body['database'] : null);

            $tree = new UmbrellaRestoreV5RunnerTree($this->fs);
            $freedBytes = $tree->remove($context->stagingDir()) + $tree->remove($context->rollbackDir());
            $dropped = $this->committer()->discard($context);
            $removedTables = isset($dropped['removedTables']) ? (int) $dropped['removedTables'] : 0;
            if (UmbrellaRestoreV5CommitPolicy::DISCARD_FREED_BYTES_INCLUDE_TABLES && isset($dropped['freedBytes'])) {
                $freedBytes += (int) $dropped['freedBytes'];
            }

            if ($this->fs->exists($context->stagingDir()) || $this->fs->exists($context->rollbackDir()) || $this->runTablesLeft($db, $context->token())) {
                throw new UmbrellaRestoreV5RunnerFailure('WRITE_FAILED');
            }

            return UmbrellaRestoreV5ActionResult::ok(['removedTables' => $removedTables, 'freedBytes' => $freedBytes]);
        }

        private function runTablesLeft($db, $token)
        {
            foreach (['umbp', 'umbs'] as $kind) {
                $result = $db->query("SHOW TABLES LIKE '" . $kind . '\\_' . UmbrellaRestoreV5TableName::tokenFor($token) . "\\_%'");
                if ($result === false) {
                    throw new UmbrellaRestoreV5RunnerFailure('MYSQL_' . (int) $db->errno);
                }
                if ($result->num_rows > 0) {
                    return true;
                }
            }

            return false;
        }

        private function committer()
        {
            if ($this->committer === null) {
                $this->committer = new UmbrellaRestoreV5ShadowTableCommitter();
            }

            return $this->committer;
        }
    }
endif;

if (!class_exists('UmbrellaRestoreV5ImportDatabaseAction', false)):
    final class UmbrellaRestoreV5ImportDatabaseAction implements UmbrellaRestoreV5RunnerAction
    {
        private $importer;

        public function __construct(?UmbrellaRestoreV5ShadowImporter $importer = null)
        {
            $this->importer = $importer === null ? new UmbrellaRestoreV5ShadowImporter() : $importer;
        }

        /**
         * @param UmbrellaRestoreV5RunContext $context
         * @param array $body {manifestFingerprint, database?}
         * @return UmbrellaRestoreV5ActionResult
         * @throws UmbrellaRestoreV5RunnerFailure MANIFEST_FINGERPRINT_MISMATCH
         */
        public function handle(UmbrellaRestoreV5RunContext $context, array $body)
        {
            $journal = $context->journal();
            $cursor = $journal->get('files.cursor.manifestFingerprint');
            if (!isset($body['manifestFingerprint']) || !is_string($cursor) || $cursor === ''
                || $body['manifestFingerprint'] !== $cursor || $journal->get('files.manifest.fingerprint') !== $cursor
            ) {
                throw new UmbrellaRestoreV5RunnerFailure('MANIFEST_FINGERPRINT_MISMATCH');
            }

            return $this->importer->importNext($context, UmbrellaRestoreV5DatabaseFallback::fromBody($body));
        }
    }
endif;

if (!class_exists('UmbrellaRestoreV5PingAction', false)):
    class UmbrellaRestoreV5PingAction implements UmbrellaRestoreV5RunnerAction
    {
        /**
         * @param UmbrellaRestoreV5RequestContext $context
         * @param array $body
         * @return UmbrellaRestoreV5ActionResult
         */
        public function handle(UmbrellaRestoreV5RunContext $context, array $body)
        {
            UmbrellaRestoreV5Sweeper::sweep($context);
            $key = $context->value('key');

            return UmbrellaRestoreV5ActionResult::ok([
                'runnerVersion' => UmbrellaRestoreV5Entry::VERSION,
                'keyId' => $key['keyId'],
            ]);
        }
    }
endif;

if (!class_exists('UmbrellaRestoreV5PostCommitCheckAction', false)):
    class UmbrellaRestoreV5PostCommitCheckAction implements UmbrellaRestoreV5RunnerAction, UmbrellaRestoreV5PhpCache
    {
        private $cache;
        private $probe;

        public function __construct(?UmbrellaRestoreV5PhpCache $cache = null, ?UmbrellaRestoreV5HomeProbe $probe = null)
        {
            $this->cache = $cache === null ? $this : $cache;
            $this->probe = $probe === null ? new UmbrellaRestoreV5HomeProbe() : $probe;
        }

        public function handle(UmbrellaRestoreV5RunContext $context, array $body)
        {
            if ($context->mode() !== UmbrellaRestoreV5RunMode::REAL) {
                throw new UmbrellaRestoreV5RunnerFailure('MODE_REFUSED');
            }
            $journal = $context->journal();
            if (UmbrellaRestoreV5CommitState::status($journal) !== UmbrellaRestoreV5CommitState::DONE) {
                throw new UmbrellaRestoreV5RunnerFailure('COMMIT_NOT_DONE');
            }

            $flushed = 0;
            foreach (UmbrellaRestoreV5CommitEntries::touchedPaths($journal) as $path) {
                if ($this->cache->invalidate($context->siteRoot() . '/' . $path, true) === true) {
                    $flushed++;
                }
            }
            $timeout = min(
                UmbrellaRestoreV5CommitPolicy::HOME_PROBE_MAX_TIMEOUT,
                $context->deadline() - $context->now() - UmbrellaRestoreV5CommitPolicy::HOME_PROBE_DEADLINE_MARGIN
            );
            $data = ['opcache' => $flushed, 'homeStatus' => $this->probe->status($this->home($context), $timeout)];
            $journal->set('postCommitCheck', $data);

            return UmbrellaRestoreV5ActionResult::ok($data);
        }

        public function invalidate($absolutePath, $force)
        {
            return function_exists('opcache_invalidate') && @opcache_invalidate($absolutePath, $force) === true;
        }

        private function home(UmbrellaRestoreV5RunContext $context)
        {
            $key = json_decode((string) @file_get_contents($context->runtimeDir() . '/key.json'), true);

            return is_array($key) && isset($key['home']) && is_string($key['home']) ? $key['home'] : '';
        }
    }
endif;

if (!class_exists('UmbrellaRestoreV5PreflightAction', false)):
    class UmbrellaRestoreV5PreflightAction implements UmbrellaRestoreV5RunnerAction
    {
        const PAPER_MARGIN_BYTES = 268435456;
        const PRIVILEGES = ['create' => 'CREATE', 'drop' => 'DROP', 'alter' => 'ALTER'];
        const UNITS = ['k' => 1024, 'm' => 1048576, 'g' => 1073741824];

        /**
         * Reports what the restoration needs from the site. It writes nothing and creates no table.
         *
         * @param UmbrellaRestoreV5RequestContext $context
         * @param array $body
         * @return UmbrellaRestoreV5ActionResult
         */
        public function handle(UmbrellaRestoreV5RunContext $context, array $body)
        {
            if (!self::validBody($body)) {
                return UmbrellaRestoreV5ActionResult::fail('INVALID_BODY');
            }

            $siteRoot = $context->siteRoot();
            $writesIn = dirname($context->runtimeDir());
            $filesystem = $context->option('filesystem');
            $measured = is_object($filesystem);
            $freeBytes = self::knownBytes($measured ? $filesystem->freeBytes($writesIn) : self::diskFreeBytes($writesIn));
            $sameFilesystem = $measured
                ? self::sameDevice($filesystem->device($writesIn), $filesystem->device($siteRoot))
                : self::sameDevice(self::device($writesIn), self::device($siteRoot));

            return UmbrellaRestoreV5ActionResult::ok([
                'phpVersion' => PHP_VERSION,
                'extensions' => [
                    'mysqli' => extension_loaded('mysqli'),
                    'pdo' => extension_loaded('pdo'),
                    'sodium' => extension_loaded('sodium') && $context->option('sodiumExtension', true) !== false,
                    'curl' => extension_loaded('curl'),
                ],
                'maxExecutionTime' => (int) ini_get('max_execution_time'),
                'memoryLimit' => self::bytes(ini_get('memory_limit')),
                'freeBytes' => $freeBytes,
                'writable' => ['root' => is_writable($siteRoot), 'wpContent' => is_writable($siteRoot . '/wp-content')],
                'sameFilesystem' => $sameFilesystem,
                'database' => self::database($siteRoot, isset($body['database']) ? $body['database'] : null),
                'clockSkewSeconds' => $context->now() - (int) $context->value('timestamp', $context->now()),
                'runtimeParentWritable' => UmbrellaRestoreV5Runtime::parentFor($siteRoot) !== $siteRoot,
                'keyFilePresent' => true,
                'paperLight' => $body['mode'] === UmbrellaRestoreV5RunMode::PAPER && ($freeBytes === null || $freeBytes < self::paperNeed($body['expectedBytes'])),
            ]);
        }

        /**
         * ceil(1.2 * expectedBytes) + M, in integers.
         *
         * @param int $expectedBytes
         * @return int
         */
        public static function paperNeed($expectedBytes)
        {
            return intdiv($expectedBytes * 6 + 4, 5) + self::PAPER_MARGIN_BYTES;
        }

        /**
         * @param array $body
         * @return bool
         */
        protected static function validBody(array $body)
        {
            return isset($body['mode']) && in_array($body['mode'], UmbrellaRestoreV5RunMode::ALL, true)
                && isset($body['expectedBytes']) && is_int($body['expectedBytes']) && $body['expectedBytes'] >= 0
                && (!array_key_exists('database', $body) || UmbrellaRestoreV5DatabaseAccess::validFallback($body['database']));
        }

        /**
         * @param string $siteRoot
         * @param array|null $bodyDatabase
         * @return array
         */
        protected static function database($siteRoot, $bodyDatabase)
        {
            $report = [
                'connected' => false,
                'ssl' => false,
                'privileges' => ['create' => false, 'drop' => false, 'alter' => false],
                'maxAllowedPacket' => null,
                'credentialsSource' => 'none',
            ];

            try {
                $credentials = UmbrellaRestoreV5DatabaseAccess::credentials($siteRoot, $bodyDatabase);
            } catch (UmbrellaRestoreV5RunnerFailure $failure) {
                return $report;
            }

            $report['credentialsSource'] = $credentials['source'];

            try {
                $connection = UmbrellaRestoreV5DatabaseAccess::connect($credentials);
            } catch (UmbrellaRestoreV5RunnerFailure $failure) {
                return $report;
            }

            $report['connected'] = true;
            $report['ssl'] = self::firstValue($connection, "SHOW SESSION STATUS LIKE 'Ssl_cipher'", 1) !== '';
            $report['maxAllowedPacket'] = (int) self::firstValue($connection, 'SELECT @@max_allowed_packet', 0);
            $granted = self::grantedPrivileges($connection);

            foreach (self::PRIVILEGES as $name => $privilege) {
                $report['privileges'][$name] = in_array($privilege, $granted, true);
            }

            $connection->close();

            return $report;
        }

        /**
         * Global and schema privileges of the current account on the current database, read without creating anything.
         *
         * @param mysqli $connection
         * @return string[]
         */
        protected static function grantedPrivileges(mysqli $connection)
        {
            $grantee = "CONCAT('''', SUBSTRING_INDEX(CURRENT_USER(), '@', 1), '''@''', SUBSTRING_INDEX(CURRENT_USER(), '@', -1), '''')";
            $result = $connection->query(
                'SELECT PRIVILEGE_TYPE FROM information_schema.USER_PRIVILEGES WHERE GRANTEE = ' . $grantee
                . ' UNION SELECT PRIVILEGE_TYPE FROM information_schema.SCHEMA_PRIVILEGES WHERE GRANTEE = ' . $grantee
                . ' AND DATABASE() LIKE TABLE_SCHEMA'
            );
            $granted = [];

            while ($result instanceof mysqli_result && ($row = $result->fetch_row())) {
                $granted[] = $row[0];
            }

            return $granted;
        }

        /**
         * @param mysqli $connection
         * @param string $sql
         * @param int $column
         * @return string
         */
        protected static function firstValue(mysqli $connection, $sql, $column)
        {
            $result = $connection->query($sql);
            $row = $result instanceof mysqli_result ? $result->fetch_row() : null;

            return is_array($row) && isset($row[$column]) ? (string) $row[$column] : '';
        }

        /**
         * @param string $path
         * @return int|null Null when the free space cannot be measured
         */
        public static function diskFreeBytes($path)
        {
            if (!function_exists('disk_free_space')) {
                return null;
            }

            return self::knownBytes(@disk_free_space($path));
        }

        /**
         * @param mixed $bytes
         * @return int|null A real 0 stays 0, anything that is not a number is unknown
         */
        protected static function knownBytes($bytes)
        {
            return (is_int($bytes) || is_float($bytes)) && $bytes >= 0 ? (int) $bytes : null;
        }

        /**
         * @param string $path
         * @return int|null
         */
        public static function device($path)
        {
            $stat = @stat($path);

            return $stat === false ? null : $stat['dev'];
        }

        /**
         * @param int|null $first
         * @param int|null $second
         * @return bool
         */
        protected static function sameDevice($first, $second)
        {
            return $first !== null && $first === $second;
        }

        /**
         * @param string|false $value An ini size such as 128M, or -1
         * @return int
         */
        protected static function bytes($value)
        {
            $value = trim((string) $value);

            if ($value === '' || (int) $value < 0) {
                return -1;
            }

            $unit = strtolower(substr($value, -1));

            $units = self::UNITS;

            return (int) $value * (isset($units[$unit]) ? $units[$unit] : 1);
        }
    }
endif;

if (!class_exists('UmbrellaRestoreV5ReportAction', false)):
    class UmbrellaRestoreV5ReportAction implements UmbrellaRestoreV5RunnerAction
    {
        public function handle(UmbrellaRestoreV5RunContext $context, array $body)
        {
            $journal = $context->journal();

            return UmbrellaRestoreV5ActionResult::ok([
                'mode' => $journal->get('run.mode'),
                'runId' => $journal->get('run.runId'),
                'step' => $journal->get('step'),
                'commit' => $journal->get('commit'),
                'inPlace' => (bool) $journal->get('inPlace', false),
                'postCommitCheck' => $journal->get('postCommitCheck'),
                'symlinksSkipped' => [],
                'pathRefused' => $journal->get('pathRefused'),
                'phpRequests' => (int) $journal->get('metrics.phpRequests', 0),
                'timeCutoffs' => (int) $journal->get('metrics.timeCutoffs', 0),
                'peakDiskBytes' => (int) $journal->get('metrics.peakDiskBytes', 0),
                'shadowTablesBytes' => (int) $journal->get('database.shadowBytes', 0),
                'alerts' => $journal->get('alerts', []),
            ]);
        }
    }
endif;

if (!class_exists('UmbrellaRestoreV5RollbackAction', false)):
    class UmbrellaRestoreV5RollbackAction implements UmbrellaRestoreV5RunnerAction
    {
        private $committer;
        private $guard;
        private $fs;

        public function __construct(
            ?UmbrellaRestoreV5DatabaseCommitter $committer = null,
            ?UmbrellaRestoreV5PathGuard $guard = null,
            ?UmbrellaRestoreV5CommitFilesystem $fs = null
        ) {
            $this->committer = $committer;
            $this->guard = $guard;
            $this->fs = $fs === null ? new UmbrellaRestoreV5CommitFilesystem() : $fs;
        }

        /**
         * Cyrille, 2026-12-10 (choice f): the run is kept on the site for this long after its rollback first failed,
         * then the cleanup removes it without the rollback.
         */
        const RETENTION_SECONDS = 86400;
        /** Codes that are no failure of the rollback: there is nothing it may undo. */
        const NOT_FAILED_CODES = ['COMMIT_NOT_DONE', 'ROLLBACK_IN_PLACE'];
        /**
         * A lock wait or deadlock of the rename, or a MySQL connection that did not open, was killed, shut down or
         * lost: the code is answered as is and the worker calls again within its retry limit. A rename the server
         * applied in part is completed by the next call, which reads the state of every table. It still starts the
         * retention, so that a site where it never passes gets its run removed after it (round 17 review 2, findings
         * C and D).
         */
        const RETRIED_CODES = [
            'MYSQL_1053',
            'MYSQL_1205',
            'MYSQL_1213',
            'MYSQL_1927',
            'MYSQL_2002',
            'MYSQL_2003',
            'MYSQL_2006',
            'MYSQL_2013',
            'MYSQL_2055',
            'MYSQL_4031',
        ];

        public function handle(UmbrellaRestoreV5RunContext $context, array $body)
        {
            try {
                return $this->rollBack($context, $body);
            } catch (UmbrellaRestoreV5RunnerFailure $failure) {
                $journal = $context->journal();

                if (!in_array($failure->failureCode(), self::NOT_FAILED_CODES, true)
                    && UmbrellaRestoreV5CommitState::unresolved($journal)
                    && $journal->get('rollbackFailedAt') === null
                ) {
                    $journal->set('rollbackFailedAt', (int) $context->now());
                }

                throw $failure;
            }
        }

        /**
         * True once the retention that began with the first failure of the rollback is over.
         *
         * @return bool
         */
        public static function retentionOver(UmbrellaRestoreV5Journal $journal, UmbrellaRestoreV5RunContext $context)
        {
            $failedAt = $journal->get('rollbackFailedAt');

            return is_int($failedAt) && $context->now() - $failedAt >= self::RETENTION_SECONDS;
        }

        private function rollBack(UmbrellaRestoreV5RunContext $context, array $body)
        {
            if ($context->mode() !== UmbrellaRestoreV5RunMode::REAL) {
                throw new UmbrellaRestoreV5RunnerFailure('MODE_REFUSED');
            }
            $db = $context->database(isset($body['database']) && is_array($body['database']) ? $body['database'] : null);
            $journal = $context->journal();
            $status = UmbrellaRestoreV5CommitState::status($journal);
            if ($status === null) {
                throw new UmbrellaRestoreV5RunnerFailure('COMMIT_NOT_DONE');
            }
            $tables = $journal->get('rollbackTables');
            if ($status === UmbrellaRestoreV5CommitState::ROLLED_BACK && is_int($tables)) {
                return $this->result($journal, $tables, true);
            }
            if ($journal->get('inPlace') === true) {
                throw new UmbrellaRestoreV5RunnerFailure('ROLLBACK_IN_PLACE');
            }
            if ($this->fs->isLink($context->stagingDir()) || $this->fs->isLink($context->rollbackDir())) {
                throw new UmbrellaRestoreV5RunnerFailure('PATH_REFUSED');
            }
            if (!$this->fs->isDir($context->rollbackDir())) {
                throw new UmbrellaRestoreV5RunnerFailure('ROLLBACK_SOURCE_MISSING');
            }
            $guard = $this->guard === null ? new UmbrellaRestoreV5SitePathGuard($context->siteRoot()) : $this->guard;
            $target = new UmbrellaRestoreV5LiveTarget($guard, $context, $this->fs);
            $this->assertSourcesKept($context, $target);
            UmbrellaRestoreV5OldTables::assertKept($context, $db);
            $journal->set('commitState', UmbrellaRestoreV5CommitState::ROLLED_BACK);

            if (!$this->putFilesBack($context, $target)) {
                return $this->result($journal, 0, false);
            }
            $tables = (int) $this->committer()->rollback($context);
            $state = UmbrellaRestoreV5CommitState::read($journal);
            UmbrellaRestoreV5CommitState::write($journal, 0, $state['rolledBack'], 0);
            $journal->set('rollbackTables', $tables);

            return $this->result($journal, $tables, true);
        }

        /**
         * Checks that every replaced entry the commit switched still has its old file, before any
         * rename (B14). An old file is put back only when it
         * is a single-link regular file, under real directories, and so is the live path of an
         * entry the rollback moves. Every folder the commit created goes through PathGuard and the
         * link check too.
         */
        private function assertSourcesKept(UmbrellaRestoreV5RunContext $context, UmbrellaRestoreV5LiveTarget $target)
        {
            $journal = $context->journal();
            $last = UmbrellaRestoreV5CommitEntries::last($journal);
            for ($index = 0; $index <= $last; $index++) {
                $entry = UmbrellaRestoreV5CommitEntries::get($journal, $index);
                if (!UmbrellaRestoreV5CommitEntries::isCommittable($entry)) {
                    continue;
                }
                $kept = UmbrellaRestoreV5CommitEntries::keptPath($context, $index);
                $this->assertRegularFile($target, $kept, $entry['path']);
                $staged = UmbrellaRestoreV5CommitEntries::stagedPath($context, $index);
                $stagedExists = $this->fs->exists($staged);
                $keptExists = $this->fs->exists($kept);
                if ($this->wasReplaced($entry) && !$stagedExists && !$keptExists) {
                    throw new UmbrellaRestoreV5RunnerFailure('ROLLBACK_SOURCE_MISSING');
                }
                if ($keptExists) {
                    $this->assertParentsAreDirectories($context, $target, $entry['path']);
                }
                if ($keptExists || !$stagedExists) {
                    $this->assertRegularFile($target, $this->livePath($context, $entry), $entry['path']);
                }
                foreach ($this->createdDirs($entry) as $dir) {
                    $target->resolve($dir);
                }
            }
        }

        /**
         * Every folder between the site root and the live path must be a directory, not a link,
         * for the old file to be renamed there. Nothing is created or removed on the way.
         */
        private function assertParentsAreDirectories(UmbrellaRestoreV5RunContext $context, UmbrellaRestoreV5LiveTarget $target, $path)
        {
            $dir = $context->siteRoot();
            $segments = explode('/', $path);
            array_pop($segments);
            foreach ($segments as $segment) {
                $dir .= '/' . $segment;
                if (!$this->fs->isDir($dir)) {
                    $target->refuse($path);
                }
            }
        }

        /**
         * The live path read before any rename. PathGuard is still asked when the entry is put back.
         */
        private function livePath(UmbrellaRestoreV5RunContext $context, array $entry)
        {
            return $context->siteRoot() . '/' . $entry['path'];
        }

        private function assertRegularFile(UmbrellaRestoreV5LiveTarget $target, $file, $path)
        {
            if ($this->fs->exists($file) && !$this->fs->isFile($file)) {
                $target->refuse($path);
            }
        }

        private function wasReplaced(array $entry)
        {
            return isset($entry['replaced']) && $entry['replaced'] === true;
        }

        /**
         * Undoes the commit from the last entry to the first. The state of the staged,
         * kept and live paths tells what is left to do, so a killed call never renames twice.
         *
         * @return bool false when the deadline passed before the first entry
         */
        private function putFilesBack(UmbrellaRestoreV5RunContext $context, UmbrellaRestoreV5LiveTarget $target)
        {
            $journal = $context->journal();
            for ($index = UmbrellaRestoreV5CommitEntries::last($journal); $index >= 0; $index--) {
                $entry = UmbrellaRestoreV5CommitEntries::get($journal, $index);
                if (!UmbrellaRestoreV5CommitEntries::isCommittable($entry)) {
                    continue;
                }
                $staged = UmbrellaRestoreV5CommitEntries::stagedPath($context, $index);
                $kept = UmbrellaRestoreV5CommitEntries::keptPath($context, $index);
                $stagedExists = $this->fs->exists($staged);
                $keptExists = $this->fs->exists($kept);
                if ($stagedExists && !$keptExists) {
                    $this->removeCreatedDirs($target, $entry);
                    continue;
                }
                if ($context->now() >= $context->deadline()) {
                    return false;
                }
                if ($this->putBack($target->resolve($entry['path']), $staged, $stagedExists, $kept, $keptExists)) {
                    $this->removeCreatedDirs($target, $entry);
                    $this->countOne($journal);
                }
            }

            return true;
        }

        /**
         * @return bool true when the entry moved
         */
        private function putBack($live, $staged, $stagedExists, $kept, $keptExists)
        {
            $newFileLive = !$stagedExists && $this->fs->isFile($live);
            if ($newFileLive) {
                $this->move($live, $staged);
            }
            if ($keptExists) {
                $this->move($kept, $live);

                return true;
            }

            return $newFileLive;
        }

        private function move($from, $to)
        {
            if (!$this->fs->rename($from, $to)) {
                throw new UmbrellaRestoreV5RunnerFailure('FILE_RENAME_FAILED');
            }
        }

        private function countOne(UmbrellaRestoreV5Journal $journal)
        {
            $state = UmbrellaRestoreV5CommitState::read($journal);
            UmbrellaRestoreV5CommitState::write($journal, $state['filesDone'], $state['rolledBack'] + 1, $state['tablesDone']);
        }

        /**
         * Removes the folders the commit created for this entry, deepest first, each only when it
         * is empty. A folder that was on the site before the commit is never in the list, and an
         * entry journalled without the list removes no folder. Each folder goes through PathGuard
         * and the link check again just before its rmdir.
         */
        private function removeCreatedDirs(UmbrellaRestoreV5LiveTarget $target, array $entry)
        {
            foreach ($this->createdDirs($entry) as $dir) {
                $this->fs->rmdir($target->resolve($dir));
            }
        }

        /**
         * @return string[] the created folders of the entry that are parents of its path, deepest first
         */
        private function createdDirs(array $entry)
        {
            if (!isset($entry['createdDirs']) || !is_array($entry['createdDirs'])) {
                return [];
            }
            $dirs = [];
            foreach (array_reverse($entry['createdDirs']) as $dir) {
                if (is_string($dir) && strpos($entry['path'], $dir . '/') === 0) {
                    $dirs[] = $dir;
                }
            }

            return $dirs;
        }

        private function result(UmbrellaRestoreV5Journal $journal, $tables, $done)
        {
            return UmbrellaRestoreV5ActionResult::ok([
                'files' => UmbrellaRestoreV5CommitState::read($journal)['rolledBack'],
                'tables' => (int) $tables,
            ], $done);
        }

        private function committer()
        {
            if ($this->committer === null) {
                $this->committer = new UmbrellaRestoreV5ShadowTableCommitter();
            }

            return $this->committer;
        }
    }
endif;

if (!class_exists('UmbrellaRestoreV5StartAction', false)):
    class UmbrellaRestoreV5StartAction implements UmbrellaRestoreV5RunnerAction
    {
        const STREAM_TOKEN_PATTERN = '/^[0-9a-f]{64}$/D';
        const PLAN_STEP_PATTERN = '/^[A-Z][A-Z_]{0,31}$/D';
        const MAX_PLAN_STEPS = 16;
        const MAX_KEY_SOURCE_BYTES = 4096;

        /**
         * @param UmbrellaRestoreV5RequestContext $context
         * @param array $body
         * @return UmbrellaRestoreV5ActionResult
         */
        public function handle(UmbrellaRestoreV5RunContext $context, array $body)
        {
            if (!self::validBody($body)) {
                return UmbrellaRestoreV5ActionResult::fail('INVALID_BODY');
            }

            if (!self::pluginKeyMatches($context)) {
                return UmbrellaRestoreV5ActionResult::fail('PLUGIN_KEY_MISSING');
            }

            if (!UmbrellaRestoreV5Scope::isAllowedMirror($body['mirror'], $context->allowedMirrors())) {
                return UmbrellaRestoreV5ActionResult::fail('MIRROR_NOT_ALLOWED');
            }

            if (isset($body['database'])) {
                $context->database($body['database']);
            }

            $journal = $context->journal();
            $current = $journal->get('run.runId');

            if ($current === $body['runId']) {
                $journal->set('start.streamToken', $body['streamToken']);

                return UmbrellaRestoreV5ActionResult::ok(['token' => $context->token()]);
            }

            if ($current !== null) {
                $leaseRunning = (int) $context->value('previousLease', 0) >= $context->now();

                if ($leaseRunning && $journal->get('run.mode') !== $body['mode']) {
                    return UmbrellaRestoreV5ActionResult::fail('RUN_MODE_CONFLICT');
                }

                if ($leaseRunning && $journal->get('commitState') === 'started') {
                    return UmbrellaRestoreV5ActionResult::fail('RUN_COMMIT_STARTED');
                }

                if ($journal->get('commitState') !== null) {
                    return UmbrellaRestoreV5ActionResult::fail('RUN_NOT_CLEANED');
                }

                $journal->clearExceptRun();
            }

            $key = $context->value('key');
            $journal->set('run', [
                'runId' => $body['runId'],
                'mode' => $body['mode'],
                'startedAt' => $context->now(),
                'lease' => $context->now() + UmbrellaRestoreV5Dispatcher::LEASE_SECONDS,
                'key' => ['keyId' => $key['keyId'], 'publicKey' => $key['publicKey']],
            ]);
            $journal->set('start', [
                'restorationId' => $body['restorationId'],
                'mirror' => $body['mirror'],
                'streamToken' => $body['streamToken'],
                'plan' => $body['plan'],
            ]);

            return UmbrellaRestoreV5ActionResult::ok(['token' => $context->token()]);
        }

        /**
         * The plugin key file must be there and hold the key of the runtime copy (same projectId, home, keyId and
         * publicKey): after a rotation or a re-pairing, the old copy no longer starts a run (V-3).
         *
         * @param UmbrellaRestoreV5RunContext $context
         * @return bool
         */
        protected static function pluginKeyMatches(UmbrellaRestoreV5RunContext $context)
        {
            $source = @file_get_contents(
                $context->runtimeDir() . '/' . UmbrellaRestoreV5Entry::RUNTIME_KEY_SOURCE,
                false,
                null,
                0,
                self::MAX_KEY_SOURCE_BYTES + 1
            );

            if (!is_string($source) || $source === '' || strlen($source) > self::MAX_KEY_SOURCE_BYTES
                || strpos($source, "\0") !== false
            ) {
                return false;
            }

            $plugin = UmbrellaRestoreV5KeyFile::read($source);
            $runtime = $context->value('key');

            if ($plugin === null || !is_array($runtime)) {
                return false;
            }

            foreach (['projectId', 'home', 'keyId', 'publicKey'] as $member) {
                if (!isset($runtime[$member]) || $plugin[$member] !== $runtime[$member]) {
                    return false;
                }
            }

            return true;
        }

        /**
         * @param array $body
         * @return bool
         */
        protected static function validBody(array $body)
        {
            if (!isset($body['mode']) || !in_array($body['mode'], UmbrellaRestoreV5RunMode::ALL, true)) {
                return false;
            }

            if (!isset($body['streamToken']) || !is_string($body['streamToken'])
                || preg_match(self::STREAM_TOKEN_PATTERN, $body['streamToken']) !== 1
            ) {
                return false;
            }

            if (!isset($body['plan']) || !self::isList($body['plan'])
                || count($body['plan']) < 1 || count($body['plan']) > self::MAX_PLAN_STEPS
            ) {
                return false;
            }

            foreach ($body['plan'] as $step) {
                if (!is_string($step) || preg_match(self::PLAN_STEP_PATTERN, $step) !== 1) {
                    return false;
                }
            }

            return !array_key_exists('database', $body) || UmbrellaRestoreV5DatabaseAccess::validFallback($body['database']);
        }

        /**
         * @param mixed $value
         * @return bool
         */
        protected static function isList($value)
        {
            return is_array($value) && array_values($value) === $value;
        }
    }
endif;

if (!class_exists('UmbrellaRestoreV5StatusAction', false)):
    class UmbrellaRestoreV5StatusAction implements UmbrellaRestoreV5RunnerAction
    {
        public function handle(UmbrellaRestoreV5RunContext $context, array $body)
        {
            $journal = $context->journal();

            return UmbrellaRestoreV5ActionResult::ok([
                'step' => $journal->get('step'),
                'cursor' => $journal->get('files.cursor'),
                'lease' => $journal->get('run.lease'),
            ]);
        }
    }
endif;

if (!class_exists('UmbrellaRestoreV5StreamAction', false)):
    class UmbrellaRestoreV5StreamAction implements UmbrellaRestoreV5RunnerAction
    {
        const IDLE_TIMEOUT_SECONDS = 30;
        const DEADLINE_MARGIN_SECONDS = 5;
        const CONNECT_TIMEOUT_SECONDS = 10;
        const CA_BUNDLE = 'wp-includes/certificates/ca-bundle.crt';
        const PLUGIN_CA_BUNDLE = 'wp-content/plugins/wp-health/certificates/cacert.pem';

        protected $options;

        /**
         * @param array $options
         */
        public function __construct(array $options = [])
        {
            $this->options = array_merge([
                'socket' => null,
                'idleSeconds' => self::IDLE_TIMEOUT_SECONDS,
                'marginSeconds' => self::DEADLINE_MARGIN_SECONDS,
            ], $options);
        }

        /**
         * @param UmbrellaRestoreV5RunContext $context
         * @param array $body
         * @return UmbrellaRestoreV5ActionResult
         */
        public function handle(UmbrellaRestoreV5RunContext $context, array $body)
        {
            $journal = $context->journal();
            $scope = $context->scope();
            $runId = $journal->get('run.runId');

            if (
                $runId === null || !isset($scope['runId'], $scope['restorationId']) || $scope['runId'] !== $runId
                || $scope['restorationId'] !== $journal->get('start.restorationId')
            ) {
                return UmbrellaRestoreV5ActionResult::fail('RUN_MISMATCH');
            }

            $mirror = $this->allowedMirror($scope, $context->allowedMirrors());

            if ($mirror === null) {
                return UmbrellaRestoreV5ActionResult::fail('MIRROR_NOT_ALLOWED');
            }

            $token = $journal->get('start.streamToken');

            if (!is_string($token) || preg_match('/^[0-9a-f]{64}$/D', $token) !== 1) {
                return UmbrellaRestoreV5ActionResult::fail('STREAM_TOKEN_REFUSED');
            }

            $staging = $context->stagingDir();

            if ((!is_dir($staging) && !@mkdir($staging, UmbrellaRestoreV5FileMode::RUNNER_DIR)) || !@chmod($staging, UmbrellaRestoreV5FileMode::RUNNER_DIR)) {
                return UmbrellaRestoreV5ActionResult::fail('WRITE_FAILED');
            }

            UmbrellaRestoreV5Runtime::protect($staging);

            $socket = $this->options['socket'] === null ? new UmbrellaRestoreV5MirrorSocket() : $this->options['socket'];
            $timeout = min(self::CONNECT_TIMEOUT_SECONDS, max(1, $context->deadline() - $context->now() - $this->options['marginSeconds']));

            try {
                $socket->connect($mirror, [$context->siteRoot() . '/' . self::CA_BUNDLE, $context->siteRoot() . '/' . self::PLUGIN_CA_BUNDLE], $timeout);
            } catch (UmbrellaRestoreV5RunnerFailure $failure) {
                return UmbrellaRestoreV5ActionResult::fail($failure->failureCode());
            }

            $headers = [
                'X-Restoration-Id' => $scope['restorationId'],
                'X-Run-Id' => $scope['runId'],
                'X-Mode' => $context->mode(),
                'X-Stream-Token' => $token,
            ];
            $cursor = $journal->get('files.cursor');

            if (is_array($cursor)) {
                $headers['X-Cursor'] = json_encode($cursor);
            }

            $startedAt = microtime(true);
            $status = $socket->upgrade($headers, $timeout);

            if ($status !== 101) {
                $socket->close(null);

                return UmbrellaRestoreV5ActionResult::fail($status === 401 ? 'STREAM_TOKEN_REFUSED' : 'WS_UPGRADE_FAILED');
            }

            $receiver = new UmbrellaRestoreV5StreamReceiver(
                $socket,
                $context,
                new UmbrellaRestoreV5SitePathGuard($context->siteRoot()),
                $this->options['idleSeconds'],
                $this->options['marginSeconds'],
                $startedAt
            );

            return $receiver->run();
        }

        protected function allowedMirror(array $scope, array $allowed)
        {
            if (!isset($scope['mirror']) || !is_array($scope['mirror'])) {
                return null;
            }

            $mirror = $scope['mirror'];

            if (
                !isset($mirror['host'], $mirror['port'], $mirror['transport'])
                || !is_string($mirror['host']) || !is_int($mirror['port']) || !is_string($mirror['transport'])
            ) {
                return null;
            }

            $mirror = ['host' => $mirror['host'], 'port' => $mirror['port'], 'transport' => $mirror['transport']];

            foreach ($allowed as $candidate) {
                if (
                    is_array($candidate) && isset($candidate['host'], $candidate['port'], $candidate['transport'])
                    && $candidate['host'] === $mirror['host'] && $candidate['port'] === $mirror['port']
                    && $candidate['transport'] === $mirror['transport']
                ) {
                    return $mirror;
                }
            }

            return null;
        }
    }
endif;

if (!class_exists('UmbrellaRestoreV5UpdateDisableAction', false)):
    /**
     * Renames plugins/<slug> to plugins/<slug>.umbrella-disabled: WordPress then skips it while it stays listed as
     * active, and loads it again once update.enable renames it back.
     */
    class UmbrellaRestoreV5UpdateDisableAction implements UmbrellaRestoreV5RunnerAction
    {
        /**
         * @param UmbrellaRestoreV5RequestContext $context
         * @param array $body
         * @return UmbrellaRestoreV5ActionResult
         */
        public function handle(UmbrellaRestoreV5RunContext $context, array $body)
        {
            $paths = UmbrellaRestoreV5UpdateSite::pluginPaths($context);

            if (is_dir($paths['live']) && is_dir($paths['disabled'])) {
                return UmbrellaRestoreV5ActionResult::fail('DISABLE_CONFLICT');
            }

            if (is_dir($paths['disabled'])) {
                return UmbrellaRestoreV5ActionResult::ok(['disabled' => true, 'already' => true]);
            }

            if (!is_dir($paths['live'])) {
                return UmbrellaRestoreV5ActionResult::fail('PLUGIN_NOT_FOUND');
            }

            if (!@rename($paths['live'], $paths['disabled'])) {
                return UmbrellaRestoreV5ActionResult::fail('RENAME_FAILED');
            }

            return UmbrellaRestoreV5ActionResult::ok(['disabled' => true]);
        }
    }
endif;

if (!class_exists('UmbrellaRestoreV5UpdateEnableAction', false)):
    /**
     * Renames plugins/<slug>.umbrella-disabled back to plugins/<slug>, never over a live directory.
     */
    class UmbrellaRestoreV5UpdateEnableAction implements UmbrellaRestoreV5RunnerAction
    {
        /**
         * @param UmbrellaRestoreV5RequestContext $context
         * @param array $body
         * @return UmbrellaRestoreV5ActionResult
         */
        public function handle(UmbrellaRestoreV5RunContext $context, array $body)
        {
            $paths = UmbrellaRestoreV5UpdateSite::pluginPaths($context);

            if (is_dir($paths['live']) && is_dir($paths['disabled'])) {
                return UmbrellaRestoreV5ActionResult::fail('ENABLE_CONFLICT');
            }

            if (is_dir($paths['live'])) {
                return UmbrellaRestoreV5ActionResult::ok(['enabled' => true, 'already' => true]);
            }

            if (!is_dir($paths['disabled'])) {
                return UmbrellaRestoreV5ActionResult::fail('PLUGIN_NOT_FOUND');
            }

            if (!@rename($paths['disabled'], $paths['live'])) {
                return UmbrellaRestoreV5ActionResult::fail('RENAME_FAILED');
            }

            return UmbrellaRestoreV5ActionResult::ok(['enabled' => true]);
        }
    }
endif;

if (!class_exists('UmbrellaRestoreV5UpdateRestoreTempBackupAction', false)):
    /**
     * Puts the temp backup of a plugin or a theme back in place with two renames, and keeps the replaced directory
     * next to the temp backups. Whatever stops it, one complete copy stays in place or next to it.
     */
    class UmbrellaRestoreV5UpdateRestoreTempBackupAction implements UmbrellaRestoreV5RunnerAction
    {
        /**
         * @param UmbrellaRestoreV5RequestContext $context
         * @param array $body
         * @return UmbrellaRestoreV5ActionResult
         */
        public function handle(UmbrellaRestoreV5RunContext $context, array $body)
        {
            if (UmbrellaRestoreV5UpdateSite::restorationRunning($context->siteRoot(), $context->now())) {
                return UmbrellaRestoreV5ActionResult::fail('RESTORATION_RUNNING');
            }

            $scope = $context->scope();
            $directory = UmbrellaRestoreV5Scope::UPDATE_TYPES[$scope['type']];
            $slug = $scope['slug'];
            $contentDir = UmbrellaRestoreV5UpdateSite::contentDir($context);
            $temp = UmbrellaRestoreV5UpdateSite::path($contentDir, [UmbrellaRestoreV5UpdateSite::TEMP_DIRECTORY, $directory, $slug]);
            $installed = UmbrellaRestoreV5UpdateSite::path($contentDir, [$directory, $slug]);
            $aside = UmbrellaRestoreV5UpdateSite::path(
                $contentDir,
                [UmbrellaRestoreV5UpdateSite::TEMP_DIRECTORY, $directory, $slug . UmbrellaRestoreV5UpdateSite::REPLACED_SUFFIX]
            );

            if (!is_dir($temp)) {
                return UmbrellaRestoreV5ActionResult::fail('TEMP_BACKUP_NOT_FOUND');
            }

            $reason = UmbrellaRestoreV5UpdateSite::backupIncompleteReason($temp);

            if ($reason !== null) {
                return UmbrellaRestoreV5ActionResult::fail('TEMP_BACKUP_INCOMPLETE', ['reason' => $reason]);
            }

            if (file_exists($installed) && !is_dir($installed)) {
                throw new UmbrellaRestoreV5RunnerFailure('PATH_REFUSED');
            }

            $manifest = UmbrellaRestoreV5UpdateSite::manifest($temp);
            $movedAside = false;

            if (is_dir($installed)) {
                if (file_exists($aside) && !UmbrellaRestoreV5Tree::remove($aside)) {
                    return UmbrellaRestoreV5ActionResult::fail('TEMP_BACKUP_MOVE_FAILED');
                }

                if (!@rename($installed, $aside)) {
                    return UmbrellaRestoreV5ActionResult::fail('TEMP_BACKUP_MOVE_FAILED');
                }

                $movedAside = true;
                $hook = $context->option('updateHook');

                if ($hook !== null) {
                    $hook->afterAside($installed, $aside);
                }
            }

            if (!@rename($temp, $installed)) {
                if ($movedAside && !file_exists($installed)) {
                    @rename($aside, $installed);
                }

                return UmbrellaRestoreV5ActionResult::fail('TEMP_BACKUP_MOVE_FAILED');
            }

            @unlink($installed . '/' . UmbrellaRestoreV5UpdateSite::MANIFEST);

            return UmbrellaRestoreV5ActionResult::ok([
                'restored' => true,
                'version' => isset($manifest['version']) && is_string($manifest['version']) ? $manifest['version'] : null,
                'replacedKept' => $movedAside,
            ]);
        }
    }
endif;

if (!class_exists('UmbrellaRestoreV5UpdateStatusAction', false)):
    /**
     * Reads only: the temp backups, the disabled plugins and the active lists of the site.
     */
    class UmbrellaRestoreV5UpdateStatusAction implements UmbrellaRestoreV5RunnerAction
    {
        /**
         * @param UmbrellaRestoreV5RequestContext $context
         * @param array $body
         * @return UmbrellaRestoreV5ActionResult
         */
        public function handle(UmbrellaRestoreV5RunContext $context, array $body)
        {
            $contentDir = UmbrellaRestoreV5UpdateSite::contentDir($context);
            $scope = $context->scope();
            $targets = isset($scope['slug']) ? [[$scope['type'], $scope['slug']]] : self::targets($contentDir);
            $lists = $targets === [] ? null : UmbrellaRestoreV5PluginState::activeLists($context->siteRoot());
            $items = [];

            foreach ($targets as $target) {
                $items[] = self::item($contentDir, $target[0], $target[1], $lists);
            }

            return UmbrellaRestoreV5ActionResult::ok([
                'gatewayVersion' => $context->value('version'),
                'restorationRunning' => UmbrellaRestoreV5UpdateSite::restorationRunning($context->siteRoot(), $context->now()),
                'items' => $items,
            ]);
        }

        /**
         * One target per temp backup and per disabled plugin directory.
         *
         * @param string $contentDir
         * @return array [type, slug] pairs, sorted
         */
        protected static function targets($contentDir)
        {
            $targets = [];

            foreach (UmbrellaRestoreV5Scope::UPDATE_TYPES as $type => $directory) {
                $parent = $contentDir . '/' . UmbrellaRestoreV5UpdateSite::TEMP_DIRECTORY . '/' . $directory;

                foreach (self::names($parent) as $name) {
                    if (strpos($name, UmbrellaRestoreV5UpdateSite::STAGING_MARKER) === false
                        && substr($name, -4) !== '.tmp'
                        && UmbrellaRestoreV5Scope::isSlug($name)
                    ) {
                        $targets[$type . '/' . $name] = [$type, $name];
                    }
                }
            }

            $suffix = UmbrellaRestoreV5UpdateSite::DISABLED_SUFFIX;

            foreach (self::names($contentDir . '/plugins') as $name) {
                $slug = substr($name, 0, -strlen($suffix));

                if (substr($name, -strlen($suffix)) === $suffix && UmbrellaRestoreV5Scope::isSlug($slug)) {
                    $targets['plugin/' . $slug] = ['plugin', $slug];
                }
            }

            ksort($targets, SORT_STRING);

            return array_values($targets);
        }

        /**
         * @param string $directory
         * @return string[] Names of the directories and links in it
         */
        protected static function names($directory)
        {
            $names = is_link($directory) ? false : @scandir($directory);
            $found = [];

            foreach ($names === false ? [] : $names as $name) {
                if ($name !== '.' && $name !== '..' && (is_dir($directory . '/' . $name) || is_link($directory . '/' . $name))) {
                    $found[] = $name;
                }
            }

            return $found;
        }

        /**
         * @param string $contentDir
         * @param string $type
         * @param string $slug
         * @param string[]|null $lists
         * @return array
         */
        protected static function item($contentDir, $type, $slug, $lists)
        {
            $directory = UmbrellaRestoreV5Scope::UPDATE_TYPES[$type];
            $isPlugin = $type === 'plugin';

            return [
                'type' => $type,
                'slug' => $slug,
                'installed' => is_dir($contentDir . '/' . $directory . '/' . $slug),
                'disabled' => $isPlugin && is_dir($contentDir . '/plugins/' . $slug . UmbrellaRestoreV5UpdateSite::DISABLED_SUFFIX),
                'active' => $isPlugin && $lists !== null && $lists !== [] ? UmbrellaRestoreV5PluginState::holds($lists, $slug) : null,
                'tempBackup' => self::tempBackup($contentDir, $directory, $slug),
            ];
        }

        /**
         * @param string $contentDir
         * @param string $directory
         * @param string $slug
         * @return array|null
         */
        protected static function tempBackup($contentDir, $directory, $slug)
        {
            $path = $contentDir . '/' . UmbrellaRestoreV5UpdateSite::TEMP_DIRECTORY . '/' . $directory . '/' . $slug;

            try {
                UmbrellaRestoreV5UpdateSite::path($contentDir, [UmbrellaRestoreV5UpdateSite::TEMP_DIRECTORY, $directory, $slug]);
            } catch (UmbrellaRestoreV5RunnerFailure $failure) {
                return ['complete' => false, 'reason' => 'link_refused', 'version' => null, 'createdAt' => null];
            }

            if (!is_dir($path)) {
                return null;
            }

            $reason = UmbrellaRestoreV5UpdateSite::backupIncompleteReason($path);
            $manifest = $reason === 'no_manifest' ? null : UmbrellaRestoreV5UpdateSite::manifest($path);

            return [
                'complete' => $reason === null,
                'reason' => $reason,
                'version' => isset($manifest['version']) && is_string($manifest['version']) ? $manifest['version'] : null,
                'createdAt' => isset($manifest['created_at']) && is_int($manifest['created_at']) ? $manifest['created_at'] : null,
            ];
        }
    }
endif;

if (!class_exists('UmbrellaRestoreV5VerifyDatabaseAction', false)):
    final class UmbrellaRestoreV5VerifyDatabaseAction implements UmbrellaRestoreV5RunnerAction
    {
        private $verifier;

        public function __construct(?UmbrellaRestoreV5ShadowVerifier $verifier = null)
        {
            $this->verifier = $verifier === null ? new UmbrellaRestoreV5ShadowVerifier() : $verifier;
        }

        public function handle(UmbrellaRestoreV5RunContext $context, array $body)
        {
            return $this->verifier->verify($context, UmbrellaRestoreV5DatabaseFallback::fromBody($body));
        }
    }
endif;

if (!class_exists('UmbrellaRestoreV5VerifyFilesAction', false)):
    class UmbrellaRestoreV5VerifyFilesAction implements UmbrellaRestoreV5RunnerAction
    {
        /**
         * Bytes hashed between two looks at the deadline.
         */
        const CHUNK_BYTES = 1048576;

        /**
         * Seconds kept before the deadline to save the journal and answer.
         */
        const HAND_BACK_SECONDS = 0.25;

        /**
         * Journal key of a verification handed back before the deadline: {fingerprint, next, files, bytes, mismatches},
         * plus recompute {next, length} until the fingerprint is recomputed and scanned once the staging scan began.
         */
        const PROGRESS_KEY = 'files.verify';

        /**
         * Journal entries, or staging names, between two looks at the deadline.
         */
        const STEP_ENTRIES = 1000;

        /**
         * File of the runtime directory that holds the hashed lines of the fingerprint recomputation between calls.
         */
        const FINGERPRINT_FILE = 'verify-fingerprint';

        /** @var UmbrellaRestoreV5RunContext */
        protected $context;
        /** @var UmbrellaRestoreV5Journal */
        protected $journal;
        /** @var float */
        protected $slowestStep = 0.0;
        /** @var float|null */
        protected $lastCheck;

        /**
         * @param UmbrellaRestoreV5RunContext $context
         * @param array $body {manifestFingerprint}
         * @return UmbrellaRestoreV5ActionResult
         */
        public function handle(UmbrellaRestoreV5RunContext $context, array $body)
        {
            $this->context = $context;
            $this->journal = $context->journal();
            $signed = isset($body['manifestFingerprint']) ? $body['manifestFingerprint'] : null;

            if (!is_string($signed) || preg_match('/^[0-9a-f]{64}$/D', $signed) !== 1) {
                return UmbrellaRestoreV5ActionResult::fail('INVALID_BODY');
            }

            $manifest = $this->journal->get('files.manifest');
            $cursor = $this->journal->get('files.cursor');

            if (
                !isset($manifest['fingerprint'], $manifest['total'], $cursor['manifestFingerprint']) || !is_int($manifest['total'])
                || $manifest['fingerprint'] !== $signed || $cursor['manifestFingerprint'] !== $signed
            ) {
                return UmbrellaRestoreV5ActionResult::fail('MANIFEST_FINGERPRINT_MISMATCH');
            }

            $progress = $this->journal->get(self::PROGRESS_KEY);

            if (!is_array($progress) || $progress['fingerprint'] !== $signed) {
                $progress = [
                    'fingerprint' => $signed,
                    'next' => 0,
                    'files' => 0,
                    'bytes' => 0,
                    'mismatches' => [],
                    'recompute' => ['next' => 0, 'length' => 0],
                ];
            }

            if (isset($progress['recompute'])) {
                $fingerprint = $this->recompute($progress, $manifest['total']);

                if ($fingerprint === false) {
                    return $this->handBack($progress);
                }

                @unlink($this->fingerprintFile());
                unset($progress['recompute']);

                if ($fingerprint !== $signed) {
                    $this->journal->remove(self::PROGRESS_KEY);
                    $this->journal->save();

                    return UmbrellaRestoreV5ActionResult::fail('MANIFEST_FINGERPRINT_MISMATCH');
                }
            }

            return $this->verify($progress, $manifest['total']);
        }

        /**
         * Appends the line of each journal entry to FINGERPRINT_FILE from where the last call stopped, then hashes the
         * file, which is the manifest fingerprint input.
         *
         * @param array $progress recompute {next, length} is moved forward
         * @param int $total
         * @return string|null|false the fingerprint of the journal entries 0 to total - 1, null when one is missing,
         *                           false when the deadline came first
         * @throws UmbrellaRestoreV5RunnerFailure WRITE_FAILED
         */
        protected function recompute(array &$progress, $total)
        {
            $start = $progress['recompute']['next'];
            $handle = $start > 0 ? $this->reopenFingerprintFile($progress['recompute']['length']) : false;

            if ($handle === false) {
                $start = 0;
                $handle = @fopen($this->fingerprintFile(), 'wb');

                if ($handle === false || @fwrite($handle, UmbrellaRestoreV5ManifestFingerprint::PREFIX) === false) {
                    throw new UmbrellaRestoreV5RunnerFailure('WRITE_FAILED');
                }

                @chmod($this->fingerprintFile(), UmbrellaRestoreV5FileMode::RUNNER_FILE);
            }

            for ($index = $start; $index < $total; $index++) {
                if ($index > $start && ($index - $start) % self::STEP_ENTRIES === 0 && $this->reachesDeadline()) {
                    return $this->pauseRecompute($progress, $handle, $index);
                }

                $entry = $this->journal->get('files.entries.' . $index);

                if (
                    !isset($entry['path'], $entry['size'], $entry['mode'], $entry['hash'], $entry['kind'])
                    || !is_string($entry['path']) || !is_int($entry['size']) || !is_int($entry['mode'])
                    || !is_string($entry['hash']) || !is_string($entry['kind'])
                ) {
                    fclose($handle);

                    return null;
                }

                if (@fwrite($handle, self::fingerprintLine($index, $entry)) === false) {
                    fclose($handle);

                    throw new UmbrellaRestoreV5RunnerFailure('WRITE_FAILED');
                }
            }

            if (!fflush($handle)) {
                fclose($handle);

                throw new UmbrellaRestoreV5RunnerFailure('WRITE_FAILED');
            }

            fclose($handle);
            $fingerprint = $this->hashBeforeDeadline($this->fingerprintFile(), false);

            if ($fingerprint === false) {
                $progress['recompute'] = ['next' => $total, 'length' => filesize($this->fingerprintFile())];
            }

            return $fingerprint;
        }

        /**
         * @param int $length bytes the journal saw written
         * @return resource|false at the end of the first length bytes, false when the file holds fewer
         */
        protected function reopenFingerprintFile($length)
        {
            $handle = @fopen($this->fingerprintFile(), 'r+b');

            if ($handle === false) {
                return false;
            }

            $stat = fstat($handle);

            if ($stat === false || $stat['size'] < $length || !ftruncate($handle, $length) || fseek($handle, $length) !== 0) {
                fclose($handle);

                return false;
            }

            return $handle;
        }

        /**
         * @param array $progress
         * @param resource $handle
         * @param int $next
         * @return false
         * @throws UmbrellaRestoreV5RunnerFailure WRITE_FAILED
         */
        protected function pauseRecompute(array &$progress, $handle, $next)
        {
            $length = fflush($handle) ? ftell($handle) : false;
            fclose($handle);

            if ($length === false) {
                throw new UmbrellaRestoreV5RunnerFailure('WRITE_FAILED');
            }

            $progress['recompute'] = ['next' => $next, 'length' => $length];

            return false;
        }

        /**
         * The line UmbrellaRestoreV5ManifestFingerprint::add hashes for the entry.
         *
         * @param int $index
         * @param array $entry {path, size, mode, hash, kind}
         * @return string
         */
        protected static function fingerprintLine($index, array $entry)
        {
            return implode("\0", [
                (string) $index,
                $entry['kind'],
                $entry['path'],
                (string) $entry['size'],
                (string) $entry['mode'],
                $entry['hash'],
            ]) . "\n";
        }

        /**
         * @return string
         */
        protected function fingerprintFile()
        {
            return $this->context->runtimeDir() . '/' . self::FINGERPRINT_FILE;
        }

        protected function verify(array $progress, $total)
        {
            while ($progress['next'] < $total) {
                if ($this->reachesDeadline()) {
                    return $this->handBack($progress);
                }

                $index = $progress['next'];
                $entry = $this->journal->get('files.entries.' . $index);

                if ($entry['kind'] !== 'sql') {
                    $reason = $this->mismatch($index, $entry);

                    if ($reason === false) {
                        return $this->handBack($progress);
                    }

                    $progress['files']++;
                    $progress['bytes'] += $entry['size'];

                    if ($reason !== null) {
                        $progress['mismatches'][] = ['index' => $index, 'path' => $entry['path'], 'reason' => $reason];
                    }
                }

                $progress['next']++;
            }

            $unexpected = false;

            if ($progress['mismatches'] === []) {
                $unexpected = $this->hasUnexpectedFile($progress, $total);

                if ($unexpected === null) {
                    return $this->handBack($progress);
                }
            }

            $this->journal->remove(self::PROGRESS_KEY);
            $this->journal->save();
            $data = ['files' => $progress['files'], 'bytes' => $progress['bytes'], 'mismatches' => $progress['mismatches']];

            if ($progress['mismatches'] !== [] || $unexpected) {
                return UmbrellaRestoreV5ActionResult::fail('FILES_MISMATCH', $data);
            }

            return UmbrellaRestoreV5ActionResult::ok($data);
        }

        /**
         * @return bool true when one more step as slow as the slowest one would leave no time to hand back
         */
        protected function reachesDeadline()
        {
            $now = $this->context->now();

            if ($this->lastCheck !== null) {
                $this->slowestStep = max($this->slowestStep, $now - $this->lastCheck);
            }

            $this->lastCheck = $now;

            return $now + $this->slowestStep + self::HAND_BACK_SECONDS >= $this->context->deadline();
        }

        protected function handBack(array $progress)
        {
            $this->journal->set(self::PROGRESS_KEY, $progress);
            $this->journal->save();

            return UmbrellaRestoreV5ActionResult::ok([], false, ['next' => $progress['next']]);
        }

        /**
         * @return string|null|false missing, size, hash, not_staged or not_a_file, false when the deadline came first
         */
        protected function mismatch($index, array $entry)
        {
            if ($entry['staged'] !== true) {
                return 'not_staged';
            }

            $file = $this->context->stagingDir() . '/' . $index . '.umbstage';
            $stat = @lstat($file);

            if ($stat === false) {
                return 'missing';
            }

            if (($stat['mode'] & 0170000) !== 0100000) {
                return 'not_a_file';
            }

            if ($stat['size'] !== $entry['size']) {
                return 'size';
            }

            $hash = $this->hashBeforeDeadline($file);

            if ($hash === false) {
                return false;
            }

            return $hash === $entry['hash'] ? null : 'hash';
        }

        /**
         * @param string $file
         * @param bool $lookFirst whether the deadline is looked at before the first chunk too
         * @return string|null|false the sha256, null when the file cannot be read, false when the deadline came first
         */
        protected function hashBeforeDeadline($file, $lookFirst = true)
        {
            $handle = @fopen($file, 'rb');

            if ($handle === false) {
                return null;
            }

            $hashing = hash_init('sha256');
            $look = $lookFirst;

            do {
                if ($look && $this->reachesDeadline()) {
                    fclose($handle);

                    return false;
                }

                $look = true;
                $read = hash_update_stream($hashing, $handle, self::CHUNK_BYTES);
            } while ($read === self::CHUNK_BYTES);

            fclose($handle);

            return hash_final($hashing);
        }

        /**
         * Reads the staging directory from the name the last call stopped at, which holds while the directory does not
         * change between the calls.
         *
         * @param array $progress scanned, names read so far, is moved forward
         * @param int $total
         * @return bool|null null when the deadline came first
         */
        protected function hasUnexpectedFile(array &$progress, $total)
        {
            $directory = @opendir($this->context->stagingDir());

            if ($directory === false) {
                return false;
            }

            $skip = isset($progress['scanned']) ? $progress['scanned'] : 0;
            $read = 0;

            while (($name = readdir($directory)) !== false) {
                $read++;

                if ($read <= $skip) {
                    continue;
                }

                if ($read > $skip + 1 && ($read - $skip - 1) % self::STEP_ENTRIES === 0 && $this->reachesDeadline()) {
                    closedir($directory);
                    $progress['scanned'] = $read - 1;

                    return null;
                }

                if ($name === '.' || $name === '..' || in_array($name, UmbrellaRestoreV5Runtime::PROTECT_FILES, true)) {
                    continue;
                }

                if (preg_match('/^(0|[1-9][0-9]*)\.umbstage$/D', $name, $match) !== 1 || (int) $match[1] >= $total) {
                    closedir($directory);

                    return true;
                }

                $entry = $this->journal->get('files.entries.' . $match[1]);

                if ($entry['kind'] === 'sql') {
                    closedir($directory);

                    return true;
                }
            }

            closedir($directory);

            return false;
        }
    }
endif;

if (!defined('UMBRELLA_RESTORE_V5_EMBEDDED')) {
    UmbrellaRestoreV5Entry::main(__FILE__);
}
