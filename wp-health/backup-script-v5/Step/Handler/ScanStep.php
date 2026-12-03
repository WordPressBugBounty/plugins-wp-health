<?php

if (!class_exists('UmbrellaScanStep', false)):
    abstract class UmbrellaScanStep extends UmbrellaAbstractStepHandler
    {
        protected $directories = 0;

        /**
         * @return array
         */
        abstract protected function scanOptions();

        protected function execute($stepContext)
        {
            $cursor = $stepContext->getCursor();
            $context = $this->contextAt([]);
            $dictionaryPath = $context->getDirectoryDictionaryPath();

            if (!empty($cursor['started']) && $this->hasScannedDirectory($dictionaryPath)) {
                $this->directories = isset($cursor['directories']) ? (int) $cursor['directories'] : 0;
                $context = $this->contextAt(['scanDirectoryCursor' => max(1, $this->directories)]);
            } elseif (file_exists($dictionaryPath)) {
                @unlink($dictionaryPath);
            }

            $context->createChecksumDirectoryIfNotExists();

            $this->socket->setPositionListener(function ($kind, $value) {
                $this->recordPosition($kind, $value);
            });

            $scanBackup = new UmbrellaScanBackup([
                'context' => $context,
                'socket' => $this->socket,
            ]);
            $scanBackup->scanAllDirectories($this->scanOptions());

            if (!$this->socket->sendFileAndWait($dictionaryPath)) {
                return UmbrellaStepOutcome::failed(
                    'dictionary_not_acknowledged',
                    'The mirror did not acknowledge the dictionary',
                    ['started' => true, 'directories' => $this->directories]
                );
            }

            return UmbrellaStepOutcome::done(
                ['dictionary' => str_replace('\\', '/', $context->getStreamRelativePath($dictionaryPath))],
                ['directories' => $this->directories]
            );
        }

        protected function hasScannedDirectory($dictionaryPath)
        {
            $handle = @fopen($dictionaryPath, 'r');
            if ($handle === false) {
                return false;
            }

            $found = false;
            while (($line = fgets($handle)) !== false) {
                $line = trim($line);
                if ($line !== '' && strpos($line, '<?php') === false) {
                    $found = true;
                    break;
                }
            }
            fclose($handle);

            return $found;
        }

        protected function recordPosition($kind, $value)
        {
            if ($kind !== 'scan_directory') {
                return;
            }

            $this->directories = $value;
            $this->socket->sendStepProgress($this->cursor());
        }

        protected function cursor()
        {
            return ['started' => true, 'directories' => $this->directories];
        }

        protected function cursorAtSuspension($stepContext, $processorCursor)
        {
            return $this->cursor();
        }
    }
endif;
