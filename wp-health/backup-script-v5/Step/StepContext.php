<?php

if (!class_exists('UmbrellaStepContext', false)):
    class UmbrellaStepContext
    {
        protected $stepId;
        protected $type;
        protected $generation;
        protected $cursor;
        protected $output;
        protected $batchBudgetSeconds;
        protected $contextMode;
        protected $intervalBetweenBatchMs;
        protected $maxLinesPerTable;
        protected $checkpointIntervalSeconds;
        protected $ackWindow;

        protected function __construct($data)
        {
            $this->stepId = $data['stepId'];
            $this->type = $data['type'];
            $this->generation = $data['generation'];
            $this->cursor = self::objectOr($data, 'cursor');
            $this->output = self::objectOr($data, 'output');
            $this->batchBudgetSeconds = self::nonNegativeIntegerOr($data, 'batchBudgetSeconds', null);
            $this->contextMode = isset($data['contextMode']) && $data['contextMode'] === UmbrellaStepProtocol::CONTEXT_MODE_FULL
                ? UmbrellaStepProtocol::CONTEXT_MODE_FULL
                : UmbrellaStepProtocol::CONTEXT_MODE_LIGHT;
            $this->intervalBetweenBatchMs = min(
                self::nonNegativeIntegerOr($data, 'intervalBetweenBatchMs', 0),
                UmbrellaStepProtocol::MAX_INTERVAL_BETWEEN_BATCH_MS
            );
            $this->maxLinesPerTable = self::nonNegativeIntegerOr($data, 'maxLinesPerTable', null);
            $this->checkpointIntervalSeconds = self::nonNegativeIntegerOr(
                $data,
                'checkpointIntervalSeconds',
                UmbrellaStepProtocol::DEFAULT_CHECKPOINT_INTERVAL_SECONDS
            );
            $ackWindow = self::nonNegativeIntegerOr($data, 'ackWindow', 0);
            $this->ackWindow = $ackWindow > 0 ? min($ackWindow, UmbrellaWebSocket::ACK_WINDOW_MAX) : null;
        }

        /**
         * @param string $frame
         * @param string $expectedStepId
         * @return UmbrellaStepContext|null
         */
        public static function fromFrame($frame, $expectedStepId)
        {
            $prefix = UmbrellaStepProtocol::MESSAGE_CONTEXT . ':';

            if (!is_string($frame) || strpos($frame, $prefix) !== 0) {
                return null;
            }

            $data = json_decode(substr($frame, strlen($prefix)), true);

            if (!is_array($data)) {
                return null;
            }

            foreach (['stepId', 'type', 'generation'] as $field) {
                if (!isset($data[$field]) || !is_string($data[$field]) || $data[$field] === '') {
                    return null;
                }
            }

            if ($data['stepId'] !== $expectedStepId) {
                return null;
            }

            return new self($data);
        }

        protected static function objectOr($data, $field)
        {
            return isset($data[$field]) && is_array($data[$field]) ? $data[$field] : [];
        }

        protected static function nonNegativeIntegerOr($data, $field, $default)
        {
            if (!isset($data[$field]) || !is_int($data[$field]) || $data[$field] < 0) {
                return $default;
            }

            return $data[$field];
        }

        /**
         * @param string $stepType
         * @param string $generation
         * @return bool
         */
        public function matches($stepType, $generation)
        {
            return $this->type === $stepType && $this->generation === $generation;
        }

        public function getStepId()
        {
            return $this->stepId;
        }

        public function getType()
        {
            return $this->type;
        }

        public function getGeneration()
        {
            return $this->generation;
        }

        public function getCursor()
        {
            return $this->cursor;
        }

        public function getOutput()
        {
            return $this->output;
        }

        public function getBatchBudgetSeconds()
        {
            return $this->batchBudgetSeconds;
        }

        public function getContextMode()
        {
            return $this->contextMode;
        }

        public function getIntervalBetweenBatchMs()
        {
            return $this->intervalBetweenBatchMs;
        }

        public function getMaxLinesPerTable()
        {
            return $this->maxLinesPerTable;
        }

        public function getCheckpointIntervalSeconds()
        {
            return $this->checkpointIntervalSeconds;
        }

        /**
         * @return int|null
         */
        public function getAckWindow()
        {
            return $this->ackWindow;
        }
    }
endif;
