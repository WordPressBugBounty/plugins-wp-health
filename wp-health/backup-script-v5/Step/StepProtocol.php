<?php

if (!class_exists('UmbrellaStepProtocol', false)):
    class UmbrellaStepProtocol
    {
        const MESSAGE_CONTEXT = 'STEP_CONTEXT';
        const MESSAGE_PROGRESS = 'STEP_PROGRESS';
        const MESSAGE_DONE = 'STEP_DONE';
        const MESSAGE_SUSPENDED = 'STEP_SUSPENDED';
        const MESSAGE_FAILED = 'STEP_FAILED';

        const HEADER_GENERATION = 'X-Generation';
        const HEADER_STEP_ID = 'X-Step-Id';
        const HEADER_STEP_TYPE = 'X-Step-Type';

        const STATUS_DONE = 'DONE';
        const STATUS_SUSPENDED = 'SUSPENDED';
        const STATUS_FAILED = 'FAILED';

        const CONTEXT_MODE_LIGHT = 'LIGHT';
        const CONTEXT_MODE_FULL = 'FULL';

        const REASON_BUDGET_EXHAUSTED = 'budget_exhausted';
        const REASON_MAX_EXECUTION_TIME = 'max_execution_time';
        const REASON_MEMORY_PRESSURE = 'memory_pressure';
        const REASON_HOST_LIMIT = 'host_limit';

        const CODE_STEP_CONTEXT_MISSING = 'step_context_missing';
        const CODE_UNKNOWN_STEP_TYPE = 'unknown_step_type';
        const CODE_STEP_REQUEST_INVALID = 'step_request_invalid';
        const CODE_ACKNOWLEDGEMENT_LOST = 'acknowledgement_lost';

        const DEFAULT_CHECKPOINT_INTERVAL_SECONDS = 10;
        const DEFAULT_CONTEXT_TIMEOUT_SECONDS = 10;

        const MAX_INTERVAL_BETWEEN_BATCH_MS = 10000;
    }
endif;
