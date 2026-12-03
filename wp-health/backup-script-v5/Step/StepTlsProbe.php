<?php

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
