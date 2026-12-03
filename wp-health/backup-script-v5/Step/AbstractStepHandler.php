<?php

if (!class_exists('UmbrellaAbstractStepHandler', false)):
    abstract class UmbrellaAbstractStepHandler
    {
        /** @var UmbrellaContext */
        protected $context;

        /** @var UmbrellaStepSocket */
        protected $socket;

        /** @var array */
        protected $request;

        public function __construct($params)
        {
            $this->context = $params['context'];
            $this->socket = $params['socket'];
            $this->request = isset($params['request']) ? $params['request'] : [];
        }

        /**
         * @param array $positions See UmbrellaStepRequestContext::build()
         * @return UmbrellaContext
         */
        protected function contextAt($positions, $settings = [])
        {
            return UmbrellaStepRequestContext::build($this->request, $positions, $settings);
        }

        /**
         * @param UmbrellaStepContext $stepContext
         * @return UmbrellaStepOutcome
         */
        public function run($stepContext)
        {
            try {
                return $this->confirmed($stepContext, $this->execute($stepContext));
            } catch (UmbrellaPreventMaxExecutionTime $e) {
                return $this->suspend($stepContext, $e->getCursor());
            } catch (UmbrellaDatabasePreventMaxExecutionTime $e) {
                return $this->suspend($stepContext, $e->getCursor());
            } catch (UmbrellaException $e) {
                return UmbrellaStepOutcome::failed(
                    $e->getErrorStrWithCode(),
                    $e->getError(),
                    $this->cursorOnFailure($stepContext)
                );
            }
        }

        /**
         * @param UmbrellaStepContext $stepContext
         * @param UmbrellaStepOutcome $outcome
         * @return UmbrellaStepOutcome
         */
        protected function confirmed($stepContext, $outcome)
        {
            if ($outcome->getStatus() !== UmbrellaStepProtocol::STATUS_DONE
                || $this->socket === null
                || $this->socket->settleInFlight()
            ) {
                return $outcome;
            }

            return UmbrellaStepOutcome::failed(
                UmbrellaStepProtocol::CODE_ACKNOWLEDGEMENT_LOST,
                'A file sent during the step was not acknowledged',
                $this->cursorAfterLostAcknowledgement($stepContext)
            );
        }

        protected function suspend($stepContext, $processorCursor)
        {
            $settled = $this->socket === null || $this->socket->settleInFlight();

            $cursor = $settled
                ? $this->cursorAtSuspension($stepContext, $processorCursor)
                : $this->cursorAfterLostAcknowledgement($stepContext);

            return UmbrellaStepOutcome::suspended(
                $cursor,
                UmbrellaStepProtocol::REASON_BUDGET_EXHAUSTED,
                $this->countersSoFar()
            );
        }

        /**
         * @param UmbrellaStepContext $stepContext
         * @return array
         */
        protected function cursorAfterLostAcknowledgement($stepContext)
        {
            return $stepContext->getCursor();
        }

        /**
         * @return array
         */
        protected function countersSoFar()
        {
            return [];
        }

        /**
         * @param UmbrellaStepContext $stepContext
         * @return UmbrellaStepOutcome
         */
        abstract protected function execute($stepContext);

        /**
         * @param UmbrellaStepContext $stepContext
         * @param mixed $processorCursor
         * @return array
         */
        abstract protected function cursorAtSuspension($stepContext, $processorCursor);

        /**
         * @param UmbrellaStepContext $stepContext
         * @return array|null
         */
        protected function cursorOnFailure($stepContext)
        {
            return null;
        }
    }
endif;
