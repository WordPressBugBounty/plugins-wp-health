<?php

if (!class_exists('UmbrellaStepSocket', false)):
    class UmbrellaStepSocket extends UmbrellaWebSocket
    {
        const DEVELOPMENT_HOSTS = ['127.0.0.1', 'host.docker.internal'];
        const MAX_FRAME_PAYLOAD = 16777216;
        const CODE_TLS_NOT_VERIFIED = 'tls_not_verified';
        const CODE_MIRROR_UNREACHABLE = 'mirror_unreachable';
        const CODE_TRANSPORT_NOT_ALLOWED = 'transport_not_allowed';
        const CODE_CONNECTION_LOST = 'connection_lost';
        const TLS_FAILURE_KINDS = ['untrusted_chain', 'bundle_missing', 'hostname_mismatch', 'expired_certificate', 'handshake'];

        protected $stepId;
        protected $stepType;
        protected $checkpointIntervalSeconds = UmbrellaStepProtocol::DEFAULT_CHECKPOINT_INTERVAL_SECONDS;
        protected $lastProgressCursor = null;
        protected $lastProgressAt = 0;
        protected $positionListener = null;
        protected $lastAcknowledgedFile = '';
        protected $awaitingAcknowledgement = [];
        protected $markerEpoch = 0;
        protected $markerFrozen = false;
        protected $filesSent = 0;
        protected $filesUnreadable = 0;
        protected $fileFramesWritten = 0;
        protected $tablesFailed = 0;
        protected $tablesConnectionLost = 0;
        protected $bytesSent = 0;
        protected $ackWaits = 0;
        protected $ackWaitSeconds = 0.0;
        protected $sendSeconds = 0.0;
        protected $caBundles;
        protected $verifiedWith = null;
        protected $connectionLost = false;

        public function __construct($params)
        {
            parent::__construct($params);

            $this->stepId = $params['step_id'];
            $this->stepType = $params['step_type'];
            $this->caBundles = isset($params['ca_bundles']) ? $params['ca_bundles'] : $this->defaultCaBundles();
        }

        /**
         * @param mixed $host
         * @return bool
         */
        public static function isDevelopmentHost($host)
        {
            if (in_array($host, self::DEVELOPMENT_HOSTS, true)) {
                return true;
            }

            return defined('WP_UMBRELLA_MIRROR_HOST') && is_string($host) && $host === WP_UMBRELLA_MIRROR_HOST;
        }

        /**
         * @return array
         */
        protected function defaultCaBundles()
        {
            $directories = [dirname(__FILE__)];

            if ($this->context !== null && $this->context->getBaseDirectory()) {
                array_unshift($directories, $this->context->getBaseDirectory());
            }

            $bundles = [];

            foreach (array_unique($directories) as $directory) {
                $bundles[] = rtrim($directory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . UmbrellaStepTlsProbe::CA_BUNDLE_PATH;
            }

            return $bundles;
        }

        public function connect()
        {
            if (self::isDevelopmentHost($this->host)) {
                try {
                    return parent::connect();
                } catch (UmbrellaSocketException $e) {
                    $this->connection = null;
                    throw $e;
                }
            }

            if ($this->transport !== 'ssl' || !function_exists('stream_socket_client')) {
                throw new UmbrellaSocketException(self::CODE_TRANSPORT_NOT_ALLOWED, self::CODE_TRANSPORT_NOT_ALLOWED);
            }

            $this->connection = $this->openVerifiedStream();

            stream_set_timeout($this->connection, $this->timeout);

            fwrite($this->connection, $this->buildHeaders());

            $response = $this->readHandshake();
            if (strpos($response, 'Unauthorized') !== false) {
                $this->close();
                throw new UmbrellaSocketException('connection_failed', 'Connection failed');
            }

            $this->configureAckWindow($response);
            $this->configureBatchEnd($response);

            return true;
        }

        /**
         * The system store first, then the bundle shipped with the plugin when the
         * system store does not know the chain.
         *
         * @return resource
         * @throws UmbrellaSocketException
         */
        protected function openVerifiedStream()
        {
            $probe = $this->connectionProbe(null);
            list($stream, $error) = $probe->openVerified(null, ['tcp_nodelay' => true]);

            if ($stream !== null) {
                $this->verifiedWith = 'system';

                return $stream;
            }

            $kind = $probe->errorKind($error);

            if ($kind === 'untrusted_chain') {
                $kind = 'bundle_missing';

                foreach ($this->caBundles as $bundle) {
                    $bundleProbe = $this->connectionProbe($bundle);

                    if ($bundleProbe->getBundle() === null) {
                        continue;
                    }

                    list($stream, $bundleError) = $bundleProbe->openVerified($bundle, ['tcp_nodelay' => true]);

                    if ($stream !== null) {
                        $this->verifiedWith = 'bundle';

                        return $stream;
                    }

                    $kind = $bundleProbe->errorKind($bundleError);
                    break;
                }
            }

            throw new UmbrellaSocketException(
                $kind === 'other' ? 'connection_failed' : $kind,
                in_array($kind, self::TLS_FAILURE_KINDS, true) ? self::CODE_TLS_NOT_VERIFIED : self::CODE_MIRROR_UNREACHABLE
            );
        }

        /**
         * The outcome the site answers when the mirror was never reached.
         *
         * @param UmbrellaSocketException $exception
         * @return UmbrellaStepOutcome
         */
        public static function connectionFailure($exception)
        {
            $code = $exception->getErrorStrWithCode();

            if ($code === self::CODE_TLS_NOT_VERIFIED || $code === self::CODE_TRANSPORT_NOT_ALLOWED) {
                return UmbrellaStepOutcome::failed($code, $exception->getError(), null, false);
            }

            if ($code === self::CODE_MIRROR_UNREACHABLE) {
                return UmbrellaStepOutcome::failed($code, $exception->getError(), null, true);
            }

            return UmbrellaStepOutcome::failed(self::CODE_MIRROR_UNREACHABLE, (string) $code, null, true);
        }

        /**
         * @param string|null $caBundle
         * @return UmbrellaStepTlsProbe
         */
        protected function connectionProbe($caBundle)
        {
            return new UmbrellaStepTlsProbe([
                'host' => $this->host,
                'port' => $this->port,
                'ca_bundle' => $caBundle,
                'timeout' => $this->timeout,
            ]);
        }

        /**
         * @return string|null
         */
        public function getVerifiedWith()
        {
            return $this->verifiedWith;
        }

        protected function buildHeaders()
        {
            $headers = [
                'GET / HTTP/1.1',
                'Host: ' . $this->host,
                'Upgrade: websocket',
                'Connection: Upgrade',
                'Origin: ' . $this->origin,
                'X-Request-Id: ' . $this->context->getRequestId(),
                'X-Internal-Request: ' . $this->context->getInternalRequest(),
                'X-Ack-Code: ' . $this->context->getAck(),
                UmbrellaStepProtocol::HEADER_GENERATION . ': ' . UmbrellaScriptGeneration::VALUE,
                UmbrellaStepProtocol::HEADER_STEP_ID . ': ' . $this->stepId,
                UmbrellaStepProtocol::HEADER_STEP_TYPE . ': ' . $this->stepType,
                'Sec-WebSocket-Key: ' . $this->key,
                'Sec-WebSocket-Version: ' . $this->wsVersion,
            ];

            foreach ($headers as $header) {
                if (strpbrk($header, "\r\n") !== false) {
                    throw new UmbrellaSocketException('invalid_header', 'invalid_header');
                }
            }

            return implode("\r\n", $headers) . "\r\n\r\n";
        }

        /**
         * @param int $timeoutSeconds
         * @return UmbrellaStepContext|null
         */
        public function readStepContext($timeoutSeconds)
        {
            $deadline = time() + $timeoutSeconds;

            try {
                while (time() < $deadline) {
                    $this->limitReadsTo($deadline - time());

                    $frame = $this->readMessage($deadline);

                    if ($frame === null) {
                        return null;
                    }

                    $stepContext = UmbrellaStepContext::fromFrame($frame, $this->stepId);

                    if ($stepContext !== null) {
                        $this->checkpointIntervalSeconds = $stepContext->getCheckpointIntervalSeconds();

                        return $stepContext;
                    }
                }

                return null;
            } finally {
                $this->limitReadsTo($this->timeout);
            }
        }

        protected function extractFrame()
        {
            if ($this->announcesAnUnreadableFrame()) {
                $this->readBuffer = '';

                if (is_resource($this->connection)) {
                    @fclose($this->connection);
                }

                return ['opcode' => 8, 'payload' => ''];
            }

            return parent::extractFrame();
        }

        /**
         * @return bool
         */
        protected function announcesAnUnreadableFrame()
        {
            if (strlen($this->readBuffer) < 10 || (ord($this->readBuffer[1]) & 0x7F) !== 127) {
                return false;
            }

            $length = unpack('J', substr($this->readBuffer, 2, 8))[1];

            return $length < 0 || $length > self::MAX_FRAME_PAYLOAD;
        }

        /**
         * @param int $seconds
         */
        protected function limitReadsTo($seconds)
        {
            if (is_resource($this->connection)) {
                stream_set_timeout($this->connection, $seconds);
            }
        }

        /**
         * @param array $cursor
         * @param array $counters
         * @return bool Whether a message was sent
         */
        public function sendStepProgress($cursor, $counters = [])
        {
            if (!$this->progressIsDue($cursor)) {
                return false;
            }

            $payload = [
                'stepId' => $this->stepId,
                'cursor' => $cursor,
                'observedAt' => time(),
            ];

            if (!empty($counters)) {
                $payload['counters'] = $counters;
            }

            $this->sendMessage(UmbrellaStepProtocol::MESSAGE_PROGRESS, $payload);

            $this->lastProgressCursor = $cursor;
            $this->lastProgressAt = time();

            return true;
        }

        /**
         * @param array $cursor
         * @param array $counters
         * @return bool Whether a message was sent
         */
        public function sendAcknowledgedStepProgress($cursor, $counters = [])
        {
            if (!$this->progressIsDue($cursor) || !$this->settleInFlight()) {
                return false;
            }

            return $this->sendStepProgress($cursor, $counters);
        }

        protected function progressIsDue($cursor)
        {
            return !empty($cursor)
                && $cursor !== $this->lastProgressCursor
                && time() - $this->lastProgressAt >= $this->checkpointIntervalSeconds;
        }

        /**
         * @param UmbrellaStepOutcome $outcome
         */
        public function sendStepOutcome($outcome)
        {
            $this->drainBeforeFinish();
            $this->sendMessage($outcome->getMessageName(), $outcome->toPayload($this->stepId));
        }

        /**
         * @param callable|null $listener function (string $kind, mixed $value)
         */
        public function setPositionListener($listener)
        {
            $this->positionListener = $listener;
        }

        protected function reportPosition($kind, $value)
        {
            if ($this->positionListener !== null) {
                call_user_func($this->positionListener, $kind, $value);
            }
        }

        public function sendFileCursor($cursor)
        {
            $this->reportPosition('file', $cursor);
        }

        public function sendScanCursor($cursor)
        {
            $this->reportPosition('scan', $cursor);
        }

        public function sendScanDirectoryCursor($cursor)
        {
            $this->reportPosition('scan_directory', $cursor);
        }

        public function sendDatabaseDumpCursor($cursor)
        {
            $this->reportPosition('database_dump', $cursor);
        }

        public function sendDatabaseErrorDump($tableName, $message)
        {
            $this->tablesFailed++;

            if ($this->isConnectionLoss($message)) {
                $this->tablesConnectionLost++;
            }

            parent::sendDatabaseErrorDump($tableName, $message);
        }

        /**
         * @param string $message
         * @return bool
         */
        protected function isConnectionLoss($message)
        {
            return stripos((string) $message, 'MySQL server has gone away') !== false
                || stripos((string) $message, 'Lost connection to MySQL server') !== false;
        }

        /**
         * Applied after the handshake, so the limit and the current window are
         * lowered too, not only the cap.
         *
         * @param int $files
         */
        public function capAckWindow($files)
        {
            $this->ackWindowCap = min($this->ackWindowCap, $files);
            $this->ackWindowLimit = min($this->ackWindowLimit, $files);
            $this->ackWindow = min($this->ackWindow, $files);
        }

        protected function drainAcks($keep = 0)
        {
            $waits = count($this->inFlight) > $keep
                || ($this->inFlightBytes >= self::ACK_WINDOW_BYTES && count($this->inFlight) > 0);
            $startedAt = microtime(true);

            $drained = parent::drainAcks($keep);

            if ($waits) {
                $this->ackWaits++;
                $this->ackWaitSeconds += microtime(true) - $startedAt;
            }

            return $drained;
        }

        public function send($filePath)
        {
            $startedAt = microtime(true);
            $existed = file_exists($filePath);
            $framesBefore = $this->fileFramesWritten;
            $result = parent::send($filePath);

            // The parent turns a failed write into a failed file and moves on.
            if ($this->connectionLost) {
                throw $this->connectionLostException();
            }

            // Read off what the send did rather than checked beforehand: a file
            // whose open fails returns before its first chunk, whatever the cause.
            $neverOpened = $existed && $result === false && $this->fileFramesWritten === $framesBefore;

            if ($neverOpened) {
                $this->filesUnreadable++;
            } elseif ($existed && $result !== false) {
                $this->awaitingAcknowledgement[] = [$this->streamName($filePath), $this->markerEpoch];
                $this->filesSent++;
            }

            // Nothing reached the mirror for a file that could not be opened, so no acknowledgement is lost.
            $this->settleAcknowledgements($result !== false || $neverOpened);
            $this->sendSeconds += microtime(true) - $startedAt;

            return $result;
        }

        public function writeFrame($message, $isBinary = false)
        {
            if (strpos($message, '{"type":"FILE_CHUNK"') === 0) {
                $this->fileFramesWritten++;
                $this->bytesSent += strlen($message);
            }

            return $this->transmitFrame($message, $isBinary);
        }

        /**
         * The parent reports a connection it can no longer write to as a budget
         * checkpoint; here it is a lost connection, kept apart from the budget.
         *
         * @throws UmbrellaSocketException
         */
        protected function transmitFrame($message, $isBinary)
        {
            if ($this->connectionLost) {
                throw $this->connectionLostException();
            }

            try {
                return parent::writeFrame($message, $isBinary);
            } catch (UmbrellaPreventMaxExecutionTime $e) {
                $this->connectionLost = true;

                throw $this->connectionLostException();
            }
        }

        /**
         * @return UmbrellaSocketException
         */
        protected function connectionLostException()
        {
            return new UmbrellaSocketException(self::CODE_CONNECTION_LOST, self::CODE_MIRROR_UNREACHABLE);
        }

        /**
         * @return bool
         */
        public function hasLostConnection()
        {
            return $this->connectionLost;
        }

        /**
         * Logs and telemetry are best effort: once the mirror is gone, they are
         * dropped rather than raised from wherever they were written.
         */
        public function sendLog($message, $internal = false)
        {
            if ($this->connectionLost) {
                return;
            }

            parent::sendLog($message, $internal);
        }

        public function sendTelemetryCounter($name, $attributes)
        {
            if ($this->connectionLost) {
                return;
            }

            parent::sendTelemetryCounter($name, $attributes);
        }

        public function endBatch($seconds)
        {
            if ($this->connectionLost) {
                return false;
            }

            return parent::endBatch($seconds);
        }

        protected function drainBeforeFinish()
        {
            $this->settleInFlight();
        }

        /**
         * @return bool
         */
        public function settleInFlight()
        {
            if (count($this->inFlight) === 0) {
                return !$this->markerFrozen;
            }

            $drained = $this->drainAcks();
            $this->settleAcknowledgements($drained);

            return $drained && !$this->markerFrozen;
        }

        /**
         * @param bool $drained
         */
        protected function settleAcknowledgements($drained)
        {
            if (!$drained) {
                $this->awaitingAcknowledgement = [];
                $this->markerFrozen = true;

                return;
            }

            if ($this->markerFrozen) {
                $this->awaitingAcknowledgement = [];

                return;
            }

            while (!empty($this->awaitingAcknowledgement) && !isset($this->inFlight[$this->awaitingAcknowledgement[0][0]])) {
                list($name, $epoch) = array_shift($this->awaitingAcknowledgement);

                if ($epoch === $this->markerEpoch) {
                    $this->lastAcknowledgedFile = $name;
                }
            }
        }

        protected function streamName($filePath)
        {
            $relativePath = $this->context->getStreamRelativePath($filePath);

            if (!UmbrellaUTF8::seemsUTF8($relativePath)) {
                $relativePath = UmbrellaUTF8::encodeNonUTF8($relativePath);
            }

            if ($relativePath !== '/') {
                $relativePath = str_replace('\\', '/', $relativePath);
            }

            return $relativePath;
        }

        public function getLastAcknowledgedFile()
        {
            return $this->lastAcknowledgedFile;
        }

        public function forgetLastAcknowledgedFile()
        {
            $this->lastAcknowledgedFile = '';
            $this->markerEpoch++;
        }

        /**
         * @return bool
         */
        public function hasLostAcknowledgement()
        {
            return $this->markerFrozen;
        }

        public function getFilesSent()
        {
            return $this->filesSent;
        }

        public function getFilesUnreadable()
        {
            return $this->filesUnreadable;
        }

        /**
         * What the ACKs cost during this attempt.
         *
         * @return array
         */
        public function getAckMeasurements()
        {
            return [
                'ack_window_cap' => $this->ackWindowLimit,
                'bytes_sent' => $this->bytesSent,
                'ack_wait_ms' => (int) round($this->ackWaitSeconds * 1000),
                'ack_waits' => $this->ackWaits,
                'send_ms' => (int) round($this->sendSeconds * 1000),
            ];
        }

        public function getTablesFailed()
        {
            return $this->tablesFailed;
        }

        public function getTablesConnectionLost()
        {
            return $this->tablesConnectionLost;
        }

        public function sendEndCheckupDirectory($directory)
        {
            parent::sendEndCheckupDirectory($directory);
            $this->reportPosition('checkup_directory_end', $directory);
        }

        /**
         * @param string|null $caBundle
         * @return array|null
         */
        public function probeTls($caBundle)
        {
            if ($this->transport !== 'ssl' || !function_exists('stream_socket_client')) {
                return null;
            }

            try {
                return $this->tlsProbe($caBundle)->run();
            } catch (\Throwable $e) {
                return null;
            }
        }

        /**
         * @param string|null $caBundle
         * @return UmbrellaStepTlsProbe
         */
        protected function tlsProbe($caBundle)
        {
            return new UmbrellaStepTlsProbe([
                'host' => $this->host,
                'port' => $this->port,
                'ca_bundle' => $caBundle,
            ]);
        }

        public function sendFileAndWait($filePath)
        {
            if ($this->send($filePath) === false) {
                return false;
            }

            return $this->settleInFlight();
        }
    }
endif;
