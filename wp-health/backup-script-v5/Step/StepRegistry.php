<?php

if (!class_exists('UmbrellaStepRegistry', false)):
    class UmbrellaStepRegistry
    {
        protected $handlers;

        /**
         * @param array|null $handlers Step type => handler class name
         */
        public function __construct($handlers = null)
        {
            $this->handlers = $handlers === null ? self::defaultHandlers() : $handlers;
        }

        /**
         * @return array
         */
        public static function defaultHandlers()
        {
            return [
                'SCAN_DICTIONARY' => 'UmbrellaScanDictionaryStep',
                'STREAM_DATABASE' => 'UmbrellaStreamDatabaseStep',
                'STREAM_FILES' => 'UmbrellaStreamFilesStep',
                'CHECK_DIRECTORIES' => 'UmbrellaCheckDirectoriesStep',
                'RECOVER_DIFFERENCES' => 'UmbrellaCheckDirectoriesStep',
                'CLEANUP' => 'UmbrellaCleanupStep',
                'SCAN_SIZE' => 'UmbrellaScanSizeStep',
                'SCAN_INTEGRITY' => 'UmbrellaScanIntegrityStep',
            ];
        }

        /**
         * @return array
         */
        public function types()
        {
            $types = array_keys($this->handlers);
            sort($types, SORT_STRING);

            return $types;
        }

        /**
         * @param string $type
         * @return string|null
         */
        public function handlerFor($type)
        {
            return isset($this->handlers[$type]) ? $this->handlers[$type] : null;
        }
    }
endif;
