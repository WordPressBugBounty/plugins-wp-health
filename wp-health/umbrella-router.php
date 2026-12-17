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

if (!class_exists('UmbrellaRestoreV5RouterRegistry', false)):
    /**
     * The actions of the root router, by domain. A domain names the scope its body must hold and, for a domain that
     * writes the site, the lock file it takes next to the key file. Adding a domain adds a DOMAINS entry, its rows and
     * its classes: the entry point does not change.
     */
    class UmbrellaRestoreV5RouterRegistry
    {
        const DOMAIN_ROUTER = 'router';
        const DOMAIN_RESTORE = 'restore';
        const DOMAIN_UPDATE = 'update';

        const DOMAINS = [
            self::DOMAIN_ROUTER => ['scope' => UmbrellaRestoreV5Scope::KIND_CLOSED, 'lock' => 'router.lock', 'busy' => 'ROUTER_BUSY'],
            self::DOMAIN_RESTORE => ['scope' => UmbrellaRestoreV5Scope::KIND_RESTORE, 'lock' => null, 'busy' => null],
            self::DOMAIN_UPDATE => ['scope' => UmbrellaRestoreV5Scope::KIND_UPDATE, 'lock' => 'update.lock', 'busy' => 'UPDATE_BUSY'],
        ];

        const ACTIONS = [
            'router.status' => ['domain' => self::DOMAIN_ROUTER, 'locked' => false],
            'router.rotate' => ['domain' => self::DOMAIN_ROUTER, 'locked' => true],
            'restore.deposit' => ['domain' => self::DOMAIN_RESTORE, 'locked' => false],
            'update.status' => ['domain' => self::DOMAIN_UPDATE, 'locked' => false],
            'update.restore_temp_backup' => ['domain' => self::DOMAIN_UPDATE, 'locked' => true],
            'update.disable' => ['domain' => self::DOMAIN_UPDATE, 'locked' => true],
            'update.enable' => ['domain' => self::DOMAIN_UPDATE, 'locked' => true],
        ];

        /**
         * @var array name => {scope, lock, busy}
         */
        protected $domains;

        /**
         * @var array name => {domain, locked, handler}
         */
        protected $actions;

        /**
         * @param array $domains Extra domains from the tests, name => {scope, lock, busy}
         * @param array $actions Extra actions from the tests, name => {domain, locked, handler}
         */
        public function __construct(array $domains = [], array $actions = [])
        {
            $this->domains = $domains + self::DOMAINS;
            $this->actions = $actions + self::ACTIONS;
        }

        /**
         * @param string $action
         * @return array|null {domain, locked, scope, lock, busy}, null for an action this router does not serve
         */
        public function describe($action)
        {
            if (!is_string($action) || !isset($this->actions[$action])) {
                return null;
            }

            $row = $this->actions[$action];

            if (!isset($this->domains[$row['domain']])) {
                return null;
            }

            return $row + $this->domains[$row['domain']];
        }

        /**
         * @return string[]
         */
        public function names()
        {
            $names = [];

            foreach (array_keys($this->actions) as $name) {
                if ($this->describe($name) !== null) {
                    $names[] = $name;
                }
            }

            sort($names);

            return $names;
        }

        /**
         * @param string $action
         * @return UmbrellaRestoreV5RunnerAction|null
         */
        public function create($action)
        {
            if (isset($this->actions[$action]['handler'])) {
                return $this->actions[$action]['handler'];
            }

            switch ($action) {
                case 'router.status':
                    return new UmbrellaRestoreV5RouterStatusAction();
                case 'router.rotate':
                    return new UmbrellaRestoreV5RouterRotateAction();
                case 'restore.deposit':
                    return new UmbrellaRestoreV5RouterDepositAction();
                case 'update.status':
                    return new UmbrellaRestoreV5UpdateStatusAction();
                case 'update.restore_temp_backup':
                    return new UmbrellaRestoreV5UpdateRestoreTempBackupAction();
                case 'update.disable':
                    return new UmbrellaRestoreV5UpdateDisableAction();
                case 'update.enable':
                    return new UmbrellaRestoreV5UpdateEnableAction();
                default:
                    return null;
            }
        }
    }
endif;

if (!class_exists('UmbrellaRestoreV5RouterEntry', false)):
    /**
     * The router the plugin keeps at the site root under wp-umbrella-router-<32 hex>.php. It answers the signed calls
     * of its registry only, with the key file of the plugin, and an empty 403 to anything else.
     */
    class UmbrellaRestoreV5RouterEntry
    {
        const VERSION = 'router-35c3b2bda3dd';
        const ROLE = 'router';
        const PREFIX = 'wp-umbrella-router-';
        const PATTERN = '/^wp-umbrella-router-[0-9a-f]{32}\.php$/D';
        const NAME_BYTES = 16;
        const CONTENT_DIRECTORY = 'wp-content';
        const BEDROCK_CORE_DIRECTORY = 'wp';
        const BEDROCK_CONTENT_DIRECTORY = 'app';
        const KEY_PATH = '/wp-umbrella-runner/key.json';
        const PLUGIN_FILE = '/plugins/wp-health/wp-health.php';
        const GATEWAY_FILE = '/plugins/wp-health/umbrella-gateway.php';
        const SODIUM_COMPAT = '/wp-includes/sodium_compat/autoload.php';
        const REFUSAL_MICROSECONDS = 20000;

        /**
         * @var array Test seams: now, randomBytes, sodiumExtension, sodiumCompat, depositHook, domains, actions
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
            return self::PREFIX . bin2hex($bytes === null ? random_bytes(self::NAME_BYTES) : $bytes) . '.php';
        }

        /**
         * Reads the real request, answers and ends the process.
         *
         * @param string $routerFile
         */
        public static function main($routerFile)
        {
            $response = (new self())->serve(self::currentRequest(), $routerFile);

            http_response_code($response['status']);

            foreach ($response['headers'] as $name => $value) {
                header($name . ': ' . $value);
            }

            echo $response['body'];
            exit;
        }

        /**
         * @param array $request method, path, query, headers (lower case names), body
         * @param string $routerFile
         * @return array {status, headers, body}
         */
        public function serve(array $request, $routerFile)
        {
            $start = self::clock();

            try {
                $response = $this->answer($request, $routerFile);
            } catch (Throwable $error) {
                $response = UmbrellaRestoreV5Response::refusal();
            }

            if ($response === UmbrellaRestoreV5Response::refusal()) {
                $left = self::REFUSAL_MICROSECONDS - (int) ((self::clock() - $start) / 1000);

                if ($left > 0) {
                    usleep($left);
                }
            }

            return $response;
        }

        /**
         * @return int Nanoseconds
         */
        protected static function clock()
        {
            return function_exists('hrtime') ? hrtime(true) : (int) (microtime(true) * 1000000000);
        }

        /**
         * @param array $request
         * @param string $routerFile
         * @return array
         */
        protected function answer(array $request, $routerFile)
        {
            $now = (int) $this->option('now', time());

            if (!self::isName(basename($routerFile)) || !UmbrellaRestoreV5HeaderGate::admits($request, $now)) {
                return UmbrellaRestoreV5Response::refusal();
            }

            $siteRoot = UmbrellaRestoreV5SiteRoot::find(dirname($routerFile));
            $contentDir = $siteRoot === null ? null : self::contentDirectory($siteRoot);

            if ($contentDir === null || !is_file($contentDir . self::PLUGIN_FILE)) {
                return UmbrellaRestoreV5Response::refusal();
            }

            $keyPath = $contentDir . self::KEY_PATH;
            $key = UmbrellaRestoreV5KeyFile::read($keyPath);

            if ($key === null || !$this->verifier($siteRoot)->verify($request, $key, $now)) {
                return UmbrellaRestoreV5Response::refusal();
            }

            $registry = new UmbrellaRestoreV5RouterRegistry($this->option('domains', []), $this->option('actions', []));
            $action = $request['headers']['x-action'];
            $row = $registry->describe($action);
            $body = is_object(json_decode($request['body'])) ? json_decode($request['body'], true) : null;
            $scope = $row === null || $body === null ? null : UmbrellaRestoreV5Scope::check($action, $body, $key, $row['scope']);
            $nonce = $request['headers']['x-umbrella-nonce'];
            $timestamp = (int) $request['headers']['x-umbrella-timestamp'];

            if ($scope === null || UmbrellaRestoreV5NonceStore::retired($siteRoot, $nonce)
                || !UmbrellaRestoreV5NonceStore::consumeNextToKey($keyPath, $nonce, $now, $timestamp)
            ) {
                return UmbrellaRestoreV5Response::refusal();
            }

            $context = new UmbrellaRestoreV5RequestContext([
                'siteRoot' => $siteRoot,
                'runtimeDir' => '',
                'token' => '',
                'now' => $now,
                'entryPoint' => self::ROLE,
                'version' => self::VERSION,
                'scope' => $scope,
                'runnerFile' => $routerFile,
                'gatewayFile' => $contentDir . self::GATEWAY_FILE,
                'actions' => $registry->names(),
                'key' => $key,
                'keyPath' => $keyPath,
                'timestamp' => $timestamp,
                'options' => $this->options,
            ]);

            return UmbrellaRestoreV5Response::fromResult($this->dispatch($row, $registry->create($action), $context, $body));
        }

        /**
         * A domain that writes the site takes its lock file next to the key file, the one the gateway takes for it.
         *
         * @param array $row
         * @param UmbrellaRestoreV5RunnerAction|null $handler
         * @param UmbrellaRestoreV5RequestContext $context
         * @param array $body
         * @return UmbrellaRestoreV5ActionResult
         */
        protected function dispatch(array $row, $handler, UmbrellaRestoreV5RequestContext $context, array $body)
        {
            if ($handler === null) {
                return UmbrellaRestoreV5ActionResult::fail('NOT_IMPLEMENTED');
            }

            if (!$row['locked'] || $row['lock'] === null) {
                return self::run($handler, $context, $body);
            }

            $path = dirname($context->value('keyPath')) . '/' . $row['lock'];
            $lock = is_link($path) ? false : @fopen($path, 'c');

            if ($lock === false) {
                return UmbrellaRestoreV5ActionResult::fail('RUNTIME_UNAVAILABLE');
            }

            @chmod($path, UmbrellaRestoreV5FileMode::RUNNER_FILE);

            if (!flock($lock, LOCK_EX | LOCK_NB)) {
                fclose($lock);

                return UmbrellaRestoreV5ActionResult::fail($row['busy']);
            }

            try {
                return self::run($handler, $context, $body);
            } finally {
                flock($lock, LOCK_UN);
                fclose($lock);
            }
        }

        /**
         * @param UmbrellaRestoreV5RunnerAction $handler
         * @param UmbrellaRestoreV5RequestContext $context
         * @param array $body
         * @return UmbrellaRestoreV5ActionResult
         */
        protected static function run($handler, UmbrellaRestoreV5RequestContext $context, array $body)
        {
            try {
                return $handler->handle($context, $body);
            } catch (UmbrellaRestoreV5RunnerFailure $failure) {
                return UmbrellaRestoreV5ActionResult::fail($failure->failureCode(), $failure->failureData());
            } catch (Throwable $error) {
                return UmbrellaRestoreV5ActionResult::fail('ACTION_FAILED');
            }
        }

        /**
         * The WP_CONTENT_DIR of wp-config.php when it is an absolute string literal, else wp-content of the site root,
         * else app next to a site root named wp (Bedrock: web/wp and web/app): the first of them that holds the key
         * file of the plugin. A WP_CONTENT_DIR computed by code is not followed.
         *
         * @param string $siteRoot
         * @return string|null Real path without trailing slash
         */
        public static function contentDirectory($siteRoot)
        {
            $defines = UmbrellaRestoreV5WpConfig::read($siteRoot)['defines'];
            $candidates = [];

            if (isset($defines['WP_CONTENT_DIR']) && is_string($defines['WP_CONTENT_DIR'])
                && strpos($defines['WP_CONTENT_DIR'], '/') === 0
            ) {
                $candidates[] = $defines['WP_CONTENT_DIR'];
            }

            $candidates[] = $siteRoot . '/' . self::CONTENT_DIRECTORY;

            if (basename($siteRoot) === self::BEDROCK_CORE_DIRECTORY) {
                $candidates[] = dirname($siteRoot) . '/' . self::BEDROCK_CONTENT_DIRECTORY;
            }

            foreach ($candidates as $candidate) {
                $real = realpath($candidate);

                if ($real !== false && is_dir($real) && is_file($real . self::KEY_PATH)) {
                    return rtrim($real, '/');
                }
            }

            return null;
        }

        /**
         * @param string $siteRoot
         * @return UmbrellaRestoreV5SignatureVerifier
         */
        protected function verifier($siteRoot)
        {
            return new UmbrellaRestoreV5SignatureVerifier(
                $this->option('sodiumCompat', $siteRoot . self::SODIUM_COMPAT),
                $this->option('sodiumExtension', true)
            );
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
        /**
         * @param string $name
         * @param mixed $default
         * @return mixed
         */
        protected function option($name, $default = null)
        {
            return array_key_exists($name, $this->options) ? $this->options[$name] : $default;
        }
    }
endif;

if (!class_exists('UmbrellaRestoreV5RouterStatusAction', false)):
    /**
     * Reads only: the name and version of the router and the actions it serves.
     */
    class UmbrellaRestoreV5RouterStatusAction implements UmbrellaRestoreV5RunnerAction
    {
        /**
         * @param UmbrellaRestoreV5RequestContext $context
         * @param array $body
         * @return UmbrellaRestoreV5ActionResult
         */
        public function handle(UmbrellaRestoreV5RunContext $context, array $body)
        {
            return UmbrellaRestoreV5ActionResult::ok([
                'router' => basename($context->value('runnerFile')),
                'version' => $context->value('version'),
                'actions' => $context->value('actions'),
            ]);
        }
    }
endif;

if (!class_exists('UmbrellaRestoreV5RouterRotateAction', false)):
    /**
     * Renames the router file to a new random name of the same pattern, in the same directory. The bytes do not
     * change, the old name stops answering.
     */
    class UmbrellaRestoreV5RouterRotateAction implements UmbrellaRestoreV5RunnerAction
    {
        /**
         * @param UmbrellaRestoreV5RequestContext $context
         * @param array $body
         * @return UmbrellaRestoreV5ActionResult
         */
        public function handle(UmbrellaRestoreV5RunContext $context, array $body)
        {
            $source = $context->value('runnerFile');
            $previous = basename($source);
            $name = UmbrellaRestoreV5RouterEntry::newName($context->option('randomBytes'));
            $target = dirname($source) . '/' . $name;

            clearstatcache();

            if (is_link($source) || !is_file($source) || is_link($target) || file_exists($target) || !@rename($source, $target)) {
                return UmbrellaRestoreV5ActionResult::fail('ROTATE_FAILED');
            }

            return UmbrellaRestoreV5ActionResult::ok(['router' => $name, 'previous' => $previous]);
        }
    }
endif;

if (!class_exists('UmbrellaRestoreV5RouterDepositAction', false)):
    /**
     * restore.deposit served by the router: the umbrella-gateway.php of the plugin, unchanged, is copied to the site
     * root under a wp-umbrella-restore-<32 hex>.php name, and the key file into the runtime directory, as the gateway
     * does. The runtime directory is found or created here; its journal is not written, the first call to the
     * deposited runner opens it.
     */
    class UmbrellaRestoreV5RouterDepositAction extends UmbrellaRestoreV5DepositAction
    {
        const LOCK_FILE = 'run.lock';
        const GATEWAY_SHA256 = 'aa3ff6a6f647a649c431af9e24f86859092b2dc14875691ee5b11ac9b359a99f';

        /**
         * @param UmbrellaRestoreV5RequestContext $context
         * @param array $body
         * @return UmbrellaRestoreV5ActionResult
         */
        public function handle(UmbrellaRestoreV5RunContext $context, array $body)
        {
            if (static::source($context) === null) {
                return UmbrellaRestoreV5ActionResult::fail('DEPOSIT_FAILED');
            }

            $siteRoot = $context->siteRoot();
            $runtimeDir = UmbrellaRestoreV5Runtime::discover($siteRoot);

            if ($runtimeDir === null) {
                $runtimeDir = UmbrellaRestoreV5Runtime::create(
                    $siteRoot,
                    UmbrellaRestoreV5Runtime::newToken($context->option('randomBytes')),
                    $context->now()
                );
            }

            $context->remember('runtimeDir', $runtimeDir);
            $context->remember('token', UmbrellaRestoreV5Runtime::tokenOf($runtimeDir));

            $path = $runtimeDir . '/' . self::LOCK_FILE;
            $lock = is_link($path) ? false : @fopen($path, 'c');

            if ($lock === false) {
                return UmbrellaRestoreV5ActionResult::fail('RUNTIME_UNAVAILABLE');
            }

            @chmod($path, UmbrellaRestoreV5FileMode::RUNNER_FILE);

            if (!flock($lock, LOCK_EX | LOCK_NB)) {
                fclose($lock);

                return UmbrellaRestoreV5ActionResult::fail('RUN_BUSY');
            }

            try {
                return parent::handle($context, $body);
            } finally {
                flock($lock, LOCK_UN);
                fclose($lock);
            }
        }

        /**
         * @param UmbrellaRestoreV5RequestContext $context
         * @return string|null
         */
        protected static function source(UmbrellaRestoreV5RequestContext $context)
        {
            $gateway = $context->value('gatewayFile');

            return is_string($gateway) && !is_link($gateway) && is_file($gateway) ? $gateway : null;
        }

        /**
         * @param string $source
         * @return string|false
         */
        protected static function expectedHash($source)
        {
            $actual = @hash_file('sha256', $source);

            return is_string($actual) && hash_equals(static::GATEWAY_SHA256, $actual) ? $actual : false;
        }

        /**
         * A run holds the lease of the runtime journal: its key copy is kept.
         *
         * @param UmbrellaRestoreV5RequestContext $context
         * @return bool
         */
        protected static function runActive(UmbrellaRestoreV5RequestContext $context)
        {
            $raw = @file_get_contents($context->runtimeDir() . '/' . UmbrellaRestoreV5Runtime::STATE_FILE);
            $state = $raw === false ? null : json_decode($raw, true);

            return isset($state['run']['runId'], $state['run']['lease'])
                && (int) $state['run']['lease'] >= $context->now();
        }
    }
endif;

if (!defined('UMBRELLA_RESTORE_V5_EMBEDDED')) {
    UmbrellaRestoreV5RouterEntry::main(__FILE__);
}
