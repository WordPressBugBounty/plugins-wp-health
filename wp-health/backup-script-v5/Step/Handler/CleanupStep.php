<?php

if (!class_exists('UmbrellaCleanupStep', false)):
    class UmbrellaCleanupStep extends UmbrellaAbstractStepHandler
    {
        const CA_BUNDLE_PATH = UmbrellaStepTlsProbe::CA_BUNDLE_PATH;

        protected $scriptDirectory;

        public function __construct($params)
        {
            parent::__construct($params);

            $this->scriptDirectory = isset($params['script_directory']) ? $params['script_directory'] : dirname(__FILE__);
        }

        protected function execute($stepContext)
        {
            $cleanup = new UmbrellaCleanup(['context' => $this->context]);
            $cleanup->handleDatabase();

            if ($this->keepsDictionary($stepContext)) {
                $this->discard($this->context->getBaseDirectory() . DIRECTORY_SEPARATOR . 'cloner.php');
                $this->discard($this->context->getDictionaryPath());
            } else {
                $cleanup->handleChecksum();
                $cleanup->handleEndProcess();
            }

            $this->discard($this->scriptDirectory . DIRECTORY_SEPARATOR . 'cloner.php');

            foreach (['cloner_attempts', 'cloner_error_log', 'cloner_error_log.php'] as $file) {
                $path = $this->scriptDirectory . DIRECTORY_SEPARATOR . $file;
                if (file_exists($path)) {
                    @unlink($path);
                }
            }

            return UmbrellaStepOutcome::done($this->tlsProbeOutput($stepContext));
        }

        /**
         * @param UmbrellaStepContext $stepContext
         * @return array
         */
        protected function tlsProbeOutput($stepContext)
        {
            if ($this->socket === null || $this->keepsDictionary($stepContext)) {
                return [];
            }

            $probe = $this->socket->probeTls(
                $this->context->getBaseDirectory() . DIRECTORY_SEPARATOR . self::CA_BUNDLE_PATH
            );

            return $probe === null ? [] : ['tlsProbe' => $probe];
        }

        /**
         * @param UmbrellaStepContext $stepContext
         * @return bool
         */
        protected function keepsDictionary($stepContext)
        {
            $cursor = $stepContext->getCursor();

            return isset($cursor['keepDictionary']) && $cursor['keepDictionary'] === true;
        }

        protected function discard($path)
        {
            if (is_link($path)) {
                @unlink($path);

                return;
            }

            if (!file_exists($path)) {
                return;
            }

            $handle = @fopen($path, 'r+');
            if ($handle !== false) {
                @ftruncate($handle, 0);
                @fclose($handle);
            }

            @unlink($path);
        }

        protected function cursorAtSuspension($stepContext, $processorCursor)
        {
            return [];
        }
    }
endif;
