<?php
namespace WPUmbrella\Services\Forms;

use WPUmbrella\Actions\FormTestGate;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The single-use tokens of the active form journey, and what a test left behind.
 *
 * The plugin mints a token in the authenticated prepare call and keeps only its
 * hash. A token is bound to the integration, the form and the reference, lives
 * ten minutes and is claimed once, atomically, with an INSERT IGNORE on the
 * options table (the same technique as the request nonces). Every row carries
 * its own expiry and is purged when a new test is prepared.
 *
 * Rows, all under the prefix wp_umbrella_form_test_:
 * - t_<sha256 of the token>: what the token is bound to,
 * - p_<reference>: the prepared test, for the server run,
 * - u_<sha256 of the token>: the browser claim,
 * - s_<reference>: the server run claim,
 * - r_<reference>: the result of the browser submission, kept one hour,
 * - q_<reference>: the emails of the queued actions the submission left, kept one hour.
 *
 * A form key is a string, as the definitions write it (`12`, `3:abc12`). A token
 * minted in the generic mode is also listed in an autoloaded option, read by the
 * gate to notice a submission of the form that arrives without its token, and
 * the queued actions of a test are listed in another one, read by the gate when
 * Action Scheduler runs them.
 */
class FormTestTokens
{
    const PREFIX = 'wp_umbrella_form_test_';

    const TOKEN_TTL = 600;

    const RESULT_TTL = 3600;

    const REFERENCE_PATTERN = '/^[a-z0-9]{20}$/D';

    const TOKEN_PATTERN = '/^[A-Za-z0-9]{16,128}$/D';

    /** Printable ASCII without spaces, as long as an id the resolver keeps. */
    const FORM_KEY_PATTERN = '/^[\x21-\x7E]{1,120}$/D';

    const MODE_LEGACY = 'legacy';

    const MODE_GENERIC = 'generic';

    const MAX_PENDING = 20;

    const MAX_ACTIONS = 20;

    const MAX_QUEUED_MAILS = 20;

    /**
     * @return array{token: string, expiresAt: int}
     */
    public function mint($integration, $formId, $reference, $inboundAddress, $now = null, $mode = self::MODE_LEGACY)
    {
        $now = $now === null ? time() : (int) $now;
        $this->purge($now);

        $previous = $this->readRow(self::PREFIX . 'p_' . $reference);
        if ($previous !== null && isset($previous['tokenHash'])) {
            delete_option(self::PREFIX . 't_' . $previous['tokenHash']);
        }

        $token = bin2hex(random_bytes(32));
        $hash = hash('sha256', $token);
        $expiresAt = $now + self::TOKEN_TTL;
        $binding = [
            'integration' => (string) $integration,
            'id' => (string) $formId,
            'reference' => (string) $reference,
            'inbound' => (string) $inboundAddress,
            'expiresAt' => $expiresAt,
            'mode' => $mode === self::MODE_GENERIC ? self::MODE_GENERIC : self::MODE_LEGACY,
        ];

        $this->writeRow(self::PREFIX . 't_' . $hash, $binding);
        $this->writeRow(self::PREFIX . 'p_' . $reference, array_merge($binding, ['tokenHash' => $hash]));

        if ($binding['mode'] === self::MODE_GENERIC) {
            $this->addPending($binding);
        }

        return ['token' => $token, 'expiresAt' => $expiresAt];
    }

    /**
     * Claims the token of a browser submission. Null when it is unknown, expired,
     * bound to another form or another mode, or already used; a refused token
     * is not burnt. A token minted before modes existed is a legacy one.
     *
     * @return array|null The binding (integration, id, reference, inbound, mode).
     */
    public function claim($token, $integration, $formId, $now = null, $mode = self::MODE_LEGACY)
    {
        $now = $now === null ? time() : (int) $now;

        if (!$this->isWellFormed($token)) {
            return null;
        }

        $hash = hash('sha256', $token);
        $binding = $this->readRow(self::PREFIX . 't_' . $hash);

        if (!$this->isValidBinding($binding, $integration, $formId, $now) || $this->readMode($binding) !== $mode) {
            return null;
        }

        if (!$this->insertClaim(self::PREFIX . 'u_' . $hash, $binding['expiresAt'])) {
            return null;
        }

        $binding['mode'] = $mode;

        if ($mode === self::MODE_GENERIC) {
            $this->markPendingClaimed($binding['reference']);
        }

        return $binding;
    }

    /**
     * Whether a token was minted here, whatever its state.
     */
    public function isKnown($token)
    {
        return $this->isWellFormed($token) && $this->readRow(self::PREFIX . 't_' . hash('sha256', $token)) !== null;
    }

    /**
     * The binding of a token this site minted, whatever its form, mode or use,
     * while the result of its test can still be read.
     *
     * @return array|null ['reference' => string, 'inbound' => string]
     */
    public function findMinted($token, $now = null)
    {
        if (!is_string($token) || !preg_match(self::TOKEN_PATTERN, $token)) {
            return null;
        }

        $now = $now === null ? time() : (int) $now;
        $binding = $this->readRow(self::PREFIX . 't_' . hash('sha256', $token));

        if ($binding === null || !isset($binding['reference'], $binding['inbound'], $binding['expiresAt'])
            || (int) $binding['expiresAt'] + self::RESULT_TTL < $now
            || !is_string($binding['reference']) || !preg_match(self::REFERENCE_PATTERN, $binding['reference'])
            || !is_string($binding['inbound']) || $binding['inbound'] === ''
        ) {
            return null;
        }

        return ['reference' => $binding['reference'], 'inbound' => $binding['inbound']];
    }

    /**
     * The prepared test of a reference, when it is still valid and bound to the form.
     *
     * @return array|null
     */
    public function findPrepared($reference, $integration, $formId, $now = null)
    {
        $now = $now === null ? time() : (int) $now;

        if (!is_string($reference) || !preg_match(self::REFERENCE_PATTERN, $reference)) {
            return null;
        }

        $prepared = $this->readRow(self::PREFIX . 'p_' . $reference);

        return $this->isValidBinding($prepared, $integration, $formId, $now) ? $prepared : null;
    }

    /**
     * Claims the one server run a prepared test allows. Only a legacy test has one.
     */
    public function claimServerRun($reference, $integration, $formId, $now = null)
    {
        $prepared = $this->findPrepared($reference, $integration, $formId, $now);

        if ($prepared === null || $this->readMode($prepared) !== self::MODE_LEGACY) {
            return false;
        }

        return $this->insertClaim(self::PREFIX . 's_' . $reference, $prepared['expiresAt']);
    }

    public function storeResult($reference, array $result, $now = null)
    {
        $now = $now === null ? time() : (int) $now;

        $this->writeRow(self::PREFIX . 'r_' . $reference, [
            'expiresAt' => $now + self::RESULT_TTL,
            'result' => $result,
        ]);
    }

    /**
     * Adds the record of a request that carried an already used token to the
     * result of its test, flagged `tokenReused`.
     */
    public function mergeResult($reference, array $result, $now = null)
    {
        $now = $now === null ? time() : (int) $now;

        if (!is_string($reference) || !preg_match(self::REFERENCE_PATTERN, $reference)) {
            return;
        }

        $stored = $this->readUnexpired(self::PREFIX . 'r_' . $reference, 'result', $now);

        if ($stored !== null) {
            foreach (['mails' => self::MAX_QUEUED_MAILS, 'testEntries' => 50, 'blockedHosts' => 20, 'cancelledEvents' => 20] as $key => $max) {
                $before = isset($stored[$key]) && is_array($stored[$key]) ? $stored[$key] : [];
                $added = isset($result[$key]) && is_array($result[$key]) ? $result[$key] : [];
                $stored[$key] = array_slice(array_merge($before, $added), 0, $max);
            }

            $result = $stored;
        }

        $result['tokenReused'] = true;
        $this->storeResult($reference, $result, $now);
    }

    /**
     * The result of the submission, with the emails its queued actions sent
     * since. Without a result, a generic test whose form was submitted without
     * the token answers `reached: false, untokened: true`.
     *
     * @return array|null
     */
    public function getResult($reference, $now = null)
    {
        $now = $now === null ? time() : (int) $now;

        if (!is_string($reference) || !preg_match(self::REFERENCE_PATTERN, $reference)) {
            return null;
        }

        $result = $this->readUnexpired(self::PREFIX . 'r_' . $reference, 'result', $now);

        if ($result === null) {
            $prepared = $this->readRow(self::PREFIX . 'p_' . $reference);

            return $prepared !== null && !empty($prepared['untokened']) ? ['reached' => false, 'untokened' => true] : null;
        }

        $queued = $this->readUnexpired(self::PREFIX . 'q_' . $reference, 'mails', $now);

        if ($queued !== null && isset($result['mails']) && is_array($result['mails'])) {
            $result['mails'] = array_merge($result['mails'], $queued);
        }

        return $result;
    }

    /**
     * A submission of the form arrived without a token while a generic test of
     * the form was pending: noted on each such prepared test.
     */
    public function markUntokened($integration, $formId, $now = null)
    {
        $now = $now === null ? time() : (int) $now;

        foreach ($this->readPending() as $reference => $pending) {
            if (!empty($pending['claimed']) || !$this->isValidBinding($pending, $integration, $formId, $now)) {
                continue;
            }

            $prepared = $this->readRow(self::PREFIX . 'p_' . $reference);

            if ($prepared !== null && $this->isValidBinding($prepared, $integration, $formId, $now) && empty($prepared['untokened'])) {
                $prepared['untokened'] = true;
                $this->writeRow(self::PREFIX . 'p_' . $reference, $prepared);
            }
        }
    }

    /**
     * Binds an action queued by a test submission to the test, so that its
     * emails reach the inbound address when Action Scheduler runs it.
     */
    public function bindAction($actionId, $reference, $inboundAddress, $now = null)
    {
        $now = $now === null ? time() : (int) $now;
        $actionId = (int) $actionId;

        if ($actionId < 1 || !is_string($reference) || !preg_match(self::REFERENCE_PATTERN, $reference)) {
            return false;
        }

        $actions = $this->dropExpired($this->readOption(FormTestGate::ACTIONS_OPTION), $now);

        if (count($actions) >= self::MAX_ACTIONS) {
            return false;
        }

        $actions[$actionId] = ['reference' => $reference, 'inbound' => (string) $inboundAddress, 'expiresAt' => $now + self::RESULT_TTL];
        update_option(FormTestGate::ACTIONS_OPTION, $actions, 'yes');

        return true;
    }

    /**
     * @return array|null ['reference' => string, 'inbound' => string]
     */
    public function findAction($actionId, $now = null)
    {
        $now = $now === null ? time() : (int) $now;
        $actions = $this->readOption(FormTestGate::ACTIONS_OPTION);
        $action = isset($actions[(int) $actionId]) ? $actions[(int) $actionId] : null;

        if (!is_array($action) || !isset($action['reference'], $action['inbound'], $action['expiresAt']) || $action['expiresAt'] < $now) {
            return null;
        }

        return ['reference' => (string) $action['reference'], 'inbound' => (string) $action['inbound']];
    }

    public function unbindAction($actionId, $now = null)
    {
        $now = $now === null ? time() : (int) $now;
        $actions = $this->readOption(FormTestGate::ACTIONS_OPTION);
        unset($actions[(int) $actionId]);
        $this->writeOption(FormTestGate::ACTIONS_OPTION, $this->dropExpired($actions, $now));
    }

    /**
     * Adds the emails of a queued action to the test.
     */
    public function storeActionMails($reference, array $mails, $now = null)
    {
        $now = $now === null ? time() : (int) $now;

        if (empty($mails) || !is_string($reference) || !preg_match(self::REFERENCE_PATTERN, $reference)) {
            return;
        }

        $stored = $this->readUnexpired(self::PREFIX . 'q_' . $reference, 'mails', $now);
        $all = array_slice(array_merge($stored === null ? [] : $stored, array_values($mails)), 0, self::MAX_QUEUED_MAILS);

        $this->writeRow(self::PREFIX . 'q_' . $reference, ['expiresAt' => $now + self::RESULT_TTL, 'mails' => $all]);
    }

    /**
     * Deletes every row whose expiry has passed.
     */
    public function purge($now = null)
    {
        global $wpdb;

        $now = $now === null ? time() : (int) $now;

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s",
            $wpdb->esc_like(self::PREFIX) . '%'
        ), ARRAY_A);

        foreach ((array) $rows as $row) {
            $decoded = json_decode((string) $row['option_value'], true);

            if (!is_array($decoded) || !isset($decoded['expiresAt']) || $decoded['expiresAt'] < $now) {
                delete_option($row['option_name']);
            }
        }

        $this->writeOption(FormTestGate::PENDING_OPTION, $this->dropExpired($this->readPending(), $now));
        $this->writeOption(FormTestGate::ACTIONS_OPTION, $this->dropExpired($this->readOption(FormTestGate::ACTIONS_OPTION), $now));
    }

    protected function isValidBinding($binding, $integration, $formId, $now)
    {
        return is_array($binding)
            && isset($binding['integration'], $binding['id'], $binding['expiresAt'])
            && is_scalar($binding['id'])
            && is_scalar($formId)
            && $binding['expiresAt'] >= $now
            && $binding['integration'] === $integration
            && (string) $binding['id'] === (string) $formId;
    }

    protected function readMode(array $binding)
    {
        return isset($binding['mode']) && $binding['mode'] === self::MODE_GENERIC ? self::MODE_GENERIC : self::MODE_LEGACY;
    }

    protected function addPending(array $binding)
    {
        $pending = $this->readPending();
        $pending[$binding['reference']] = [
            'integration' => $binding['integration'],
            'id' => $binding['id'],
            'expiresAt' => $binding['expiresAt'],
        ];

        update_option(FormTestGate::PENDING_OPTION, array_slice($pending, -self::MAX_PENDING, null, true), 'yes');
    }

    /**
     * A claimed test stays pending until it expires, so that a later
     * submission carrying its token is still looked at.
     */
    protected function markPendingClaimed($reference)
    {
        $pending = $this->readPending();

        if (isset($pending[$reference]) && is_array($pending[$reference]) && empty($pending[$reference]['claimed'])) {
            $pending[$reference]['claimed'] = true;
            $this->writeOption(FormTestGate::PENDING_OPTION, $pending);
        }
    }

    protected function readPending()
    {
        return $this->readOption(FormTestGate::PENDING_OPTION);
    }

    protected function readOption($name)
    {
        $value = get_option($name, []);

        return is_array($value) ? $value : [];
    }

    /**
     * Rewrites an autoloaded list, or deletes it once empty so the gate reads nothing.
     */
    protected function writeOption($name, array $value)
    {
        if (empty($value)) {
            if (get_option($name, null) !== null) {
                delete_option($name);
            }

            return;
        }

        if ($value !== get_option($name, null)) {
            update_option($name, $value, 'yes');
        }
    }

    protected function dropExpired(array $entries, $now)
    {
        return array_filter($entries, function ($entry) use ($now) {
            return is_array($entry) && isset($entry['expiresAt']) && $entry['expiresAt'] >= $now;
        });
    }

    protected function readUnexpired($name, $key, $now)
    {
        $row = $this->readRow($name);

        if ($row === null || !isset($row['expiresAt'], $row[$key]) || $row['expiresAt'] < $now || !is_array($row[$key])) {
            return null;
        }

        return $row[$key];
    }

    protected function isWellFormed($token)
    {
        return is_string($token) && preg_match(self::TOKEN_PATTERN, $token) === 1;
    }

    protected function readRow($name)
    {
        global $wpdb;

        $value = $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", $name));
        $decoded = is_string($value) ? json_decode($value, true) : null;

        return is_array($decoded) ? $decoded : null;
    }

    protected function writeRow($name, array $row)
    {
        update_option($name, json_encode($row), 'no');
    }

    protected function insertClaim($name, $expiresAt)
    {
        global $wpdb;

        $claimed = $wpdb->query(
            $wpdb->prepare(
                "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')",
                $name,
                json_encode(['expiresAt' => (int) $expiresAt])
            )
        );

        return $claimed === 1;
    }
}
