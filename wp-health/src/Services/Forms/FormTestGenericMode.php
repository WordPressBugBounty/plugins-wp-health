<?php
namespace WPUmbrella\Services\Forms;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The test mode of one request for any form plugin whose definition carries a
 * `testMode` (ADR-004, section 2). The Contact Form 7 test mode it extends
 * keeps the legacy path.
 *
 * enter() applies the operations of the definition (callbacks removed, then
 * filters forced), then the guards: every email of the request goes to the
 * inbound address only, outgoing HTTP calls outside an email are refused, the
 * single WP-Cron events it schedules are cancelled, the entries it creates in
 * the declared tables are recorded, and the actions it queues are bound to the
 * test. Nothing it creates is deleted. leave() undoes all of it in reverse
 * order.
 *
 * The same mode runs a queued action of a test, without operations nor
 * recorded entries.
 */
class FormTestGenericMode extends FormTestMode
{
    protected $operations = null;

    protected $entries = null;

    protected $testMode = [];

    protected $testEntries = [];

    protected $cancelledEvents = [];

    /**
     * @param string $reference
     * @param string $inboundAddress
     * @param array  $testMode The `testMode` of the definition, empty for a queued action
     * @param int|string|null $formId The form submitted, null for a queued action
     */
    public function enter($reference, $inboundAddress, $testMode = [], $formId = null)
    {
        if ($this->active) {
            return;
        }

        $this->active = true;
        $this->reference = (string) $reference;
        $this->inboundAddress = (string) $inboundAddress;
        $this->testMode = is_array($testMode) ? $testMode : [];
        $this->hooks = [];
        $this->mails = [];
        $this->posts = [];
        $this->testEntries = [];
        $this->cancelledEvents = [];
        $this->blockedHosts = [];
        $this->currentIsFormMail = false;
        $this->inMail = false;

        $this->operations = wp_umbrella_get_service('FormTestOperations');
        $this->operations->apply($this->testMode);

        $this->hook('wp_mail', 'onWpMail', PHP_INT_MAX, 1);
        $this->hook('phpmailer_init', 'onPhpMailerInit', PHP_INT_MAX, 1);
        $this->hook('pre_wp_mail', 'onPreWpMail', PHP_INT_MAX, 2);
        $this->hook('wp_mail_succeeded', 'onMailSucceeded', 10, 1);
        $this->hook('wp_mail_failed', 'onMailFailed', 10, 1);
        $this->hook('pre_http_request', 'onHttpRequest', -999999, 3);
        $this->hook('wp_umbrella_is_form_test', 'isFormTest', 10, 1);
        $this->hook('action_scheduler_stored_action', 'onActionStored', 10, 1);
        $this->hook('pre_schedule_event', 'onPreScheduleEvent', PHP_INT_MIN, 2);
        $this->hook('schedule_event', 'onScheduleEvent', PHP_INT_MAX, 1);

        if (!empty($this->testMode['entryTables']) && $formId !== null) {
            $this->entries = wp_umbrella_get_service('FormTestEntries');
            $this->entries->start($this->testMode['entryTables'], $formId);
        }
    }

    /**
     * Removes the callbacks registered since enter() under the same names.
     */
    public function removeLateCallbacks()
    {
        if ($this->active && $this->operations !== null && isset($this->testMode['removeCallbacks'])) {
            $this->operations->removeCallbacks($this->testMode['removeCallbacks']);
        }
    }

    /**
     * Removes the hooks of the test, then releases the forced filters and puts
     * the removed callbacks back. Calling it again does nothing.
     */
    public function leave()
    {
        if ($this->entries !== null) {
            $this->entries->finish();
            $this->entries = null;
        }

        parent::leave();

        if ($this->operations !== null) {
            $this->operations->restore();
        }
    }

    /**
     * Releases the operations and returns what the test recorded. The guards
     * stay until leave().
     */
    public function finish()
    {
        if ($this->operations !== null) {
            $this->operations->restore();
        }

        if ($this->entries !== null) {
            $this->testEntries = array_slice(array_merge($this->testEntries, $this->entries->finish()), 0, FormTestEntries::MAX_ROWS);
        }

        return [
            'reached' => true,
            'untokened' => false,
            'removedCallbacks' => $this->operations === null ? [] : $this->operations->getRemovedNames(),
            'mails' => $this->mails,
            'blockedHosts' => array_slice(array_values($this->blockedHosts), 0, self::MAX_REPORTED),
            'testEntries' => $this->testEntries,
            'cancelledEvents' => $this->cancelledEvents,
            'tokenReused' => false,
        ];
    }

    /**
     * Every email of the request is the test's.
     */
    public function onWpMail($args)
    {
        $this->inMail = true;
        $this->currentIsFormMail = true;

        if (!is_array($args)) {
            return $args;
        }

        $args['to'] = $this->inboundAddress;
        $args['headers'] = $this->clearHeaders(isset($args['headers']) ? $args['headers'] : '');

        return $args;
    }

    public function onPhpMailerInit($phpmailer)
    {
        $this->inMail = true;
        $this->currentIsFormMail = true;

        if (is_object($phpmailer)) {
            $this->readdress($phpmailer);
        }
    }

    public function onPreScheduleEvent($pre, $event = null)
    {
        if (is_object($event) && $this->cancelSingleEvent($event)) {
            return false;
        }

        return $pre;
    }

    /**
     * A single event is cancelled; so is anything that is not an event.
     */
    public function onScheduleEvent($event)
    {
        if (!is_object($event) || $this->cancelSingleEvent($event)) {
            return false;
        }

        return $event;
    }

    protected function cancelSingleEvent($event)
    {
        if (isset($event->schedule) && is_string($event->schedule) && $event->schedule !== '') {
            return false;
        }

        $hook = isset($event->hook) && is_string($event->hook) ? substr($event->hook, 0, 191) : '';

        if (!in_array($hook, $this->cancelledEvents, true) && count($this->cancelledEvents) < self::MAX_REPORTED) {
            $this->cancelledEvents[] = $hook;
        }

        return true;
    }

    public function onActionStored($actionId)
    {
        if (is_numeric($actionId)) {
            wp_umbrella_get_service('FormTestTokens')->bindAction((int) $actionId, $this->reference, $this->inboundAddress);
        }
    }
}
