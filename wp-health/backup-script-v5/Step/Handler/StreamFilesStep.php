<?php

if (!class_exists('UmbrellaStreamFilesStep', false)):
    class UmbrellaStreamFilesStep extends UmbrellaAbstractStepHandler
    {
        const CODE_DICTIONARY_MISSING = 'dictionary_missing';

        /** @var int|null */
        protected $directory = null;

        /** @var string */
        protected $resumedAfter = '';

        /** @var int */
        protected $doneThrough = 1;

        /** @var array */
        protected $acknowledged;

        protected function execute($stepContext)
        {
            $this->startFrom($stepContext->getCursor());

            $context = $this->contextAt([
                'fileCursor' => $this->acknowledged['fileCursor'],
                'last_processed_filename' => $this->acknowledged['lastFile'],
            ]);

            $dictionaryPath = $context->getDirectoryDictionaryPath();
            if (!is_file($dictionaryPath) || filesize($dictionaryPath) === 0) {
                return UmbrellaStepOutcome::failed(self::CODE_DICTIONARY_MISSING, 'The directory dictionary does not exist', null, false);
            }

            $this->socket->setPositionListener(function ($kind, $value) {
                if ($kind === 'file') {
                    $this->enterDirectory($value);
                }
            });

            $this->fileBackup($context)->backup();

            return UmbrellaStepOutcome::done([], $this->countersSoFar());
        }

        protected function startFrom($cursor)
        {
            $fileCursor = isset($cursor['fileCursor']) && is_numeric($cursor['fileCursor']) ? max(1, (int) $cursor['fileCursor']) : 1;
            $lastFile = isset($cursor['lastFile']) && is_string($cursor['lastFile']) && $fileCursor > 1 ? $cursor['lastFile'] : '';

            if ($lastFile !== '') {
                $this->directory = $fileCursor;
                $this->resumedAfter = $lastFile;
            } else {
                $this->doneThrough = $fileCursor;
            }

            $this->acknowledged = $this->cursor($fileCursor, $lastFile);
        }

        /**
         * @param UmbrellaContext $context
         * @return UmbrellaFileBackup
         */
        protected function fileBackup($context)
        {
            $onDirectoryDone = function ($line) {
                $this->finishDirectory($line);
            };

            return new class(['context' => $context, 'socket' => $this->socket], $onDirectoryDone) extends UmbrellaFileBackup {
                protected $onDirectoryDone;

                public function __construct($params, $onDirectoryDone)
                {
                    parent::__construct($params);
                    $this->onDirectoryDone = $onDirectoryDone;
                }

                protected function streamDirectory($directoryPath, $lineNumber, $skipping, $lastProcessedFilename)
                {
                    if (UmbrellaStreamFilesStep::leavesTheBase($directoryPath, $this->context->getBaseDirectory())) {
                        return true;
                    }

                    return parent::streamDirectory($directoryPath, $lineNumber, $skipping, $lastProcessedFilename);
                }

                protected function sendDirectoryChecksum($directoryPath, $lineNumber)
                {
                    parent::sendDirectoryChecksum($directoryPath, $lineNumber);
                    call_user_func($this->onDirectoryDone, $lineNumber);
                }
            };
        }

        /**
         * @param string $directoryPath
         * @param string $baseDirectory
         * @return bool
         */
        public static function leavesTheBase($directoryPath, $baseDirectory)
        {
            $base = rtrim($baseDirectory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;

            if (strpos($directoryPath, $base) !== 0) {
                return rtrim($directoryPath, DIRECTORY_SEPARATOR) !== rtrim($baseDirectory, DIRECTORY_SEPARATOR);
            }

            $segments = preg_split('#[/\\\\]#', substr($directoryPath, strlen($base)));

            return in_array('..', $segments, true);
        }

        protected function enterDirectory($line)
        {
            $this->socket->sendStepProgress($this->acknowledged);
            $this->socket->forgetLastAcknowledgedFile();

            $this->directory = $line;
            $this->resumedAfter = '';
        }

        protected function finishDirectory($line)
        {
            $lastFile = $this->lastFileOfDirectory();
            if ($lastFile !== '') {
                $this->acknowledged = $this->cursor($line, $lastFile);
            }

            $this->directory = null;
            $this->resumedAfter = '';
            $this->doneThrough = $line;
        }

        protected function lastFileOfDirectory()
        {
            $acknowledged = $this->socket->getLastAcknowledgedFile();

            return $acknowledged !== '' ? $acknowledged : $this->resumedAfter;
        }

        protected function cursorAtSuspension($stepContext, $processorCursor)
        {
            if ($this->directory !== null && $processorCursor > $this->directory) {
                $this->directory = null;
            }

            if ($this->directory === null) {
                return $this->cursor(max($this->doneThrough, $processorCursor), '');
            }

            $lastFile = $this->lastFileOfDirectory();
            if ($lastFile === '') {
                return $this->cursor($this->directory - 1, '');
            }

            return $this->cursor($this->directory, $lastFile);
        }

        /**
         * The last window is drained after the step returns, so the counters are
         * read again once it is: otherwise its wait would be missing from a DONE.
         */
        protected function confirmed($stepContext, $outcome)
        {
            $confirmed = parent::confirmed($stepContext, $outcome);

            if ($confirmed !== $outcome || $outcome->getStatus() !== UmbrellaStepProtocol::STATUS_DONE) {
                return $confirmed;
            }

            return $outcome->withCounters($this->countersSoFar());
        }

        protected function countersSoFar()
        {
            return array_merge([
                'files' => $this->socket->getFilesSent(),
                'files_unreadable' => $this->socket->getFilesUnreadable(),
            ], $this->socket->getAckMeasurements());
        }

        protected function cursorAfterLostAcknowledgement($stepContext)
        {
            return $this->acknowledged;
        }

        protected function cursor($fileCursor, $lastFile)
        {
            return ['fileCursor' => $fileCursor, 'lastFile' => $lastFile];
        }
    }
endif;
