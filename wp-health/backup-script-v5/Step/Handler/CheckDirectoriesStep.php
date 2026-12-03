<?php

if (!class_exists('UmbrellaCheckDirectoriesStep', false)):
    class UmbrellaCheckDirectoriesStep extends UmbrellaAbstractStepHandler
    {
        protected $resumeDirectory = 0;
        protected $resumeMarker = '';
        protected $nextDirectory = 0;
        protected $directoriesChecked = 0;
        protected $directories = [];

        protected function execute($stepContext)
        {
            $this->resumeAt($stepContext->getCursor());

            $context = $this->contextAt([
                'checkupDirectoriesCursor' => $this->resumeDirectory,
                'last_processed_filename' => $this->resumeMarker,
            ]);
            $this->directories = $context->getCheckupDirectories();
            $this->nextDirectory = $this->resumeDirectory;

            $this->socket->setPositionListener(function ($kind, $value) {
                $this->recordPosition($kind, $value);
            });

            $checkup = new UmbrellaCheckupDirectories([
                'context' => $context,
                'socket' => $this->socket,
            ]);
            $checkup->check();

            return UmbrellaStepOutcome::done([], $this->countersSoFar());
        }

        protected function resumeAt($cursor)
        {
            $this->resumeDirectory = isset($cursor['directory']) && is_int($cursor['directory'])
                ? max(0, $cursor['directory'])
                : 0;
            $this->resumeMarker = isset($cursor['lastFile']) && is_string($cursor['lastFile'])
                ? $cursor['lastFile']
                : '';

            if ($this->resumeMarker === '') {
                return;
            }

            $directories = $this->context->getCheckupDirectories();

            if (!isset($directories[$this->resumeDirectory])) {
                return;
            }

            $markerPath = $this->context->getBaseDirectory()
                . DIRECTORY_SEPARATOR . $directories[$this->resumeDirectory]
                . DIRECTORY_SEPARATOR . basename($this->resumeMarker);

            if (!is_file($markerPath)) {
                $this->resumeMarker = '';
            }
        }

        protected function recordPosition($kind, $directory)
        {
            if ($kind !== 'checkup_directory_end') {
                return;
            }

            foreach ($this->directories as $index => $name) {
                if ($index >= $this->nextDirectory && $name === $directory) {
                    $this->nextDirectory = $index + 1;
                    break;
                }
            }

            $this->directoriesChecked++;
            $this->socket->forgetLastAcknowledgedFile();
            $this->socket->sendAcknowledgedStepProgress(['directory' => $this->nextDirectory, 'lastFile' => '']);
        }

        protected function countersSoFar()
        {
            return [
                'directories' => $this->directoriesChecked,
                'files' => $this->socket->getFilesSent(),
            ];
        }

        protected function cursorAtSuspension($stepContext, $processorCursor)
        {
            $directory = max($processorCursor, $this->nextDirectory);
            $lastFile = $this->socket->getLastAcknowledgedFile();

            if ($lastFile === '' && $directory === $this->resumeDirectory) {
                $lastFile = $this->resumeMarker;
            }

            return ['directory' => $directory, 'lastFile' => $lastFile];
        }
    }
endif;
