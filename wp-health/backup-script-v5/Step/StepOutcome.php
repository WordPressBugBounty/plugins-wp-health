<?php

if (!class_exists('UmbrellaStepOutcome', false)):
    class UmbrellaStepOutcome
    {
        protected $status;
        protected $fields;

        protected function __construct($status, $fields)
        {
            $this->status = $status;
            $this->fields = $fields;
        }

        public static function done($output = [], $counters = [])
        {
            return new self(UmbrellaStepProtocol::STATUS_DONE, [
                'output' => $output,
                'counters' => $counters,
            ]);
        }

        /**
         * @param array $cursor
         */
        public static function suspended($cursor, $reason = UmbrellaStepProtocol::REASON_BUDGET_EXHAUSTED, $counters = [])
        {
            return new self(UmbrellaStepProtocol::STATUS_SUSPENDED, [
                'cursor' => empty($cursor) ? new stdClass() : $cursor,
                'reason' => $reason,
                'counters' => $counters,
            ]);
        }

        /**
         * @param string $code
         */
        public static function failed($code, $message = null, $cursor = null, $retryable = true)
        {
            return new self(UmbrellaStepProtocol::STATUS_FAILED, [
                'code' => $code,
                'message' => $message,
                'cursor' => $cursor,
                'retryable' => $retryable,
            ]);
        }

        /**
         * @param array $counters
         * @return UmbrellaStepOutcome
         */
        public function withCounters($counters)
        {
            $outcome = clone $this;
            $outcome->fields['counters'] = $counters;

            return $outcome;
        }

        public function getStatus()
        {
            return $this->status;
        }

        public function getMessageName()
        {
            switch ($this->status) {
                case UmbrellaStepProtocol::STATUS_DONE:
                    return UmbrellaStepProtocol::MESSAGE_DONE;
                case UmbrellaStepProtocol::STATUS_SUSPENDED:
                    return UmbrellaStepProtocol::MESSAGE_SUSPENDED;
                default:
                    return UmbrellaStepProtocol::MESSAGE_FAILED;
            }
        }

        /**
         * @param string $stepId
         * @return array
         */
        public function toPayload($stepId)
        {
            $payload = ['stepId' => $stepId];

            foreach ($this->fields as $name => $value) {
                if ($value === null || $value === []) {
                    continue;
                }

                $payload[$name] = $value;
            }

            return $payload;
        }
    }
endif;
