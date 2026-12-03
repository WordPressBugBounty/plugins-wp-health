<?php
try {
    if (function_exists('header')) {
        @header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        @header('Pragma: no-cache');
        @header('Expires: 0');
    }

    if (function_exists('opcache_invalidate')) {
        @opcache_invalidate(__FILE__, true);

        // Invalidate cache for umb_checksum and umb_database directories
        $dirs = array_merge(
            [__DIR__ . DIRECTORY_SEPARATOR . 'umb_checksum', __DIR__ . DIRECTORY_SEPARATOR . 'umb_database'],
            (array) glob(__DIR__ . DIRECTORY_SEPARATOR . 'umb_checksum-*', GLOB_ONLYDIR),
            (array) glob(__DIR__ . DIRECTORY_SEPARATOR . 'umb_database-*', GLOB_ONLYDIR)
        );
        foreach ($dirs as $dir) {
            if (is_dir($dir)) {
                $files = new RecursiveIteratorIterator(
                    new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
                    RecursiveIteratorIterator::CHILD_FIRST
                );
                foreach ($files as $file) {
                    if ($file->isFile() && $file->getExtension() === 'php') {
                        @opcache_invalidate($file->getRealPath(), true);
                    }
                }
            }
        }
    }
} catch (\Throwable $e) {
}

define('UMBRELLA_BACKUP_KEY', '[[UMBRELLA_BACKUP_KEY]]');
define('UMBRELLA_DEPLOYED_AT', '[[UMBRELLA_DEPLOYED_AT]]');
define('UMBRELLA_DB_HOST', '[[UMBRELLA_DB_HOST]]');
define('UMBRELLA_DB_NAME', '[[UMBRELLA_DB_NAME]]');
define('UMBRELLA_DB_USER', '[[UMBRELLA_DB_USER]]');
define('UMBRELLA_DB_PASSWORD', '[[UMBRELLA_DB_PASSWORD]]');
define('UMBRELLA_DB_SSL', '[[UMBRELLA_DB_SSL]]');
define('UMBRELLA_ALLOWED_ROOTS', '[[UMBRELLA_ALLOWED_ROOTS]]');

if (!defined('UMBRELLA_BACKUP_KEY')) {
    die();
    return;
}

if (hash_equals(UMBRELLA_BACKUP_KEY, '[[UMBRELLA_BACKUP_KEY]]')) {
    die();
    return;
}

if (!function_exists('umbrellaDiscardFile')) {
    function umbrellaDiscardFile($path)
    {
        if (is_link($path)) {
            @unlink($path);
            return;
        }

        $handle = @fopen($path, 'r+');
        if ($handle !== false) {
            @ftruncate($handle, 0);
            @fclose($handle);
        }

        @unlink($path);
    }
}

if (!function_exists('removeScript')) {
    function removeScript()
    {
        umbrellaDiscardFile(__DIR__ . DIRECTORY_SEPARATOR . 'cloner.php');
        @unlink(__DIR__ . DIRECTORY_SEPARATOR . 'cloner_attempts');
        @unlink(__DIR__ . DIRECTORY_SEPARATOR . 'cloner_error_log');
        @unlink(__DIR__ . DIRECTORY_SEPARATOR . 'cloner_error_log.php');
    }
}

$deployedAt = is_numeric(UMBRELLA_DEPLOYED_AT) ? (int) UMBRELLA_DEPLOYED_AT : 0;
if ($deployedAt <= 0 || (time() - $deployedAt) > 36 * 3600) {
    removeScript();
    die();
}

$attemptsFile = __DIR__ . DIRECTORY_SEPARATOR . 'cloner_attempts';
$attempts = 0;
if (file_exists($attemptsFile)) {
    $rawAttempts = @file_get_contents($attemptsFile);
    if ($rawAttempts === false) {
        die();
    }
    $attempts = (int) $rawAttempts;
}
//[[REPLACE]]//

if (function_exists('set_time_limit')) {
    set_time_limit(3600);
}

if (function_exists('error_reporting')) {
    error_reporting(E_ALL);
}
if (function_exists('ini_set')) {
    ini_set('display_errors', 0);
    ini_set('log_errors', 0);
    ini_set('memory_limit', '512M');
}

if (function_exists('date_default_timezone_set')) {
    date_default_timezone_set('UTC');
}

if (function_exists('ignore_user_abort')) {
    ignore_user_abort(true);
}

$request = [];
try {
    if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST') {
        global $HTTP_RAW_POST_DATA;
        $requestBody = $HTTP_RAW_POST_DATA;

        if ($requestBody === null || strlen($requestBody) === 0) {
            $requestBody = file_get_contents('php://input');
        }
        if (strlen($requestBody) === 0 && defined('STDIN')) {
            $requestBody = stream_get_contents(STDIN);
        }

        $request = json_decode($requestBody, true);
    } elseif (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['data'])) {
        $callback = 'base64_decode';
        $request = json_decode($callback($_GET['data']), true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new Exception('Invalid JSON');
        }
    }
} catch (\Throwable $e) {
    die;
}

$providedKey = '';
if (is_array($request) && isset($request['umbrella_backup_key']) && is_string($request['umbrella_backup_key'])) {
    $providedKey = $request['umbrella_backup_key'];
} elseif (isset($_GET['umbrella-backup-key']) && is_string($_GET['umbrella-backup-key'])) {
    $providedKey = $_GET['umbrella-backup-key'];
}

if ($providedKey === '') {
    die();
}

$html = new UmbrellaHTMLSynchronize();

$action = '';
if (isset($_GET['action']) && is_string($_GET['action']) && strlen($_GET['action'])) {
    $action = $_GET['action'];
}

if (!hash_equals(UMBRELLA_BACKUP_KEY, $providedKey)) {
    if ($attempts >= 50) {
        die();
    }

    $written = @file_put_contents($attemptsFile, (string) ($attempts + 1), LOCK_EX);
    if ($written === false) {
        die();
    }
    $html->render('hash-not-equal');
    return;
}

if (file_exists($attemptsFile)) {
    $reset = @file_put_contents($attemptsFile, '0', LOCK_EX);
    if ($reset === false) {
        die();
    }
}

$key = $providedKey;

// Below the key check, above the action switch: the routing strategies read this
// cookie from the check-communication response to detect the host and seed their
// jar, so it has to go out on that answer, and only for a caller that proved it
// holds the key.
if (defined('WPE_APIKEY')) {
    $cookieValue = hash('sha256', 'wpe_auth_salty_dog|' . WPE_APIKEY);
    setcookie('wpe-auth', $cookieValue, 0, '/');
}

switch ($action) {
    case '':
    case 'check-communication':
        $html->render('check-communication');
        return;
}

if (!isset($request['host']) || !isset($request['port'])) {
    $html->render('host-or-port-not-set');
    // removeScript();
    return;
}

if (!isset($request['request_id']) || !isset($request['database_prefix'])) {
    $html->render('request-id-or-base-directory-or-database-prefix-not-set');
    // removeScript();
    return;
}

if (!UmbrellaStepRequestContext::isValidRequestId($request['request_id'])) {
    $html->render('request-id-not-valid');
    return;
}

if ($action !== 'step') {
    $html->render('action-not-available');
    return;
}

$step = isset($request['step']) && is_array($request['step']) ? $request['step'] : [];
$stepId = isset($step['id']) && is_string($step['id']) ? $step['id'] : '';
$stepType = isset($step['type']) && is_string($step['type']) ? $step['type'] : '';

if ($stepId === '' || $stepType === '') {
    $html->render('step-not-set');
    return;
}

if (!UmbrellaStepRequestContext::isValidStepValue($stepId) || !UmbrellaStepRequestContext::isValidStepValue($stepType)) {
    $html->render('step-not-valid');
    return;
}

if (isset($request['ack']) && $request['ack'] !== '' && !UmbrellaStepRequestContext::isValidStepValue($request['ack'])) {
    $html->render('ack-not-valid');
    return;
}

if (!isset($request['host'])) {
    $html->render('host-not-set');
    // removeScript();
    return;
}

$host = $request['host'];

// Allow override for local development (DDEV needs host.docker.internal)
if (defined('WP_UMBRELLA_MIRROR_HOST')) {
    $host = WP_UMBRELLA_MIRROR_HOST;
}

if (!function_exists('validHost')) {
    function validHost($host)
    {
        if (!is_string($host) || strpbrk($host, '/:@ ') !== false) {
            return false;
        }

        if ($host === 'host.docker.internal' || $host === '127.0.0.1') {
            return true;
        }

        return preg_match('/^[0-9a-z-]+\.mirror\.wp-umbrella\.com$/D', $host) === 1;
    }
}

if (!validHost($host)) {
    $html->render('host-not-valid');
    return;
}

$port = $request['port'];
if (is_string($port) && ctype_digit($port)) {
    $port = (int) $port;
}

if (!is_int($port) || $port < 1 || $port > 65535) {
    $html->render('port-not-valid');
    return;
}

$transport = isset($request['transport']) ? $request['transport'] : 'ssl';
if (!in_array($transport, ['ssl', 'tcp'], true)) {
    $html->render('transport-not-valid');
    return;
}

if ($transport !== 'ssl' && !UmbrellaStepSocket::isDevelopmentHost($host)) {
    $html->render('transport-not-valid');
    return;
}

register_shutdown_function(['UmbrellaStreamDatabaseStep', 'runPendingCleanup']);

$errorHandler = new UmbrellaErrorHandler(dirname(__FILE__) . '/cloner_error_log.php');
$errorHandler->register();

global $totalFilesSent;
$totalFilesSent = 0;

global $startTimer;
$startTimer = time();

global $safeTimeLimit;
$maxExecutionTime = ini_get('max_execution_time');
if ($maxExecutionTime === false || $maxExecutionTime === '' || (int) $maxExecutionTime < 1) {
    $maxExecutionTime = 30;
}

$preventTimeout = $request['seconds_prevent_timeout'] ?? 6;

$safeTimeLimit = $maxExecutionTime - $preventTimeout;

if (isset($request['max_batch_seconds']) && (int) $request['max_batch_seconds'] > 0) {
    $safeTimeLimit = min($safeTimeLimit, (int) $request['max_batch_seconds']);
}

if (!UmbrellaStepRequestContext::isAllowedBaseDirectory($request, UmbrellaStepRequestContext::allowedRoots(UMBRELLA_ALLOWED_ROOTS, dirname(__FILE__)))) {
    $html->render('base-directory-not-valid');
    return;
}

$context = UmbrellaStepRequestContext::build($request);

// The cleanup step removes these directories.
if ($stepType !== 'CLEANUP') {
    $context->createBackupDirectoryIfNotExists();
    $context->createChecksumDirectoryIfNotExists();
}


$contextTimeoutSeconds = isset($request['context_timeout_seconds']) && (int) $request['context_timeout_seconds'] > 0
    ? (int) $request['context_timeout_seconds']
    : UmbrellaStepProtocol::DEFAULT_CONTEXT_TIMEOUT_SECONDS;

$registry = new UmbrellaStepRegistry();
$outcomeSent = false;
$connected = false;
$connectionFailure = null;

try {
    $socket = new UmbrellaStepSocket([
        'host' => $host,
        'port' => $port,
        'transport' => $transport,
        'context' => $context,
        'ack_window' => $request['ack_window'] ?? null,
        'step_id' => $stepId,
        'step_type' => $stepType,
    ]);

    $socket->connect();
    $connected = true;
    $errorHandler->setSocket($socket);

    $socket->sendTelemetryCounter('backup.websocket.connected', [
        'request_id' => $context->getRequestId(),
        'transport' => $transport,
        'generation' => UmbrellaScriptGeneration::VALUE,
        'step_type' => $stepType,
        'php_version' => PHP_VERSION_ID,
        'safe_time_limit' => $safeTimeLimit,
        'origin' => 'plugin',
    ]);

    $stepContext = $socket->readStepContext($contextTimeoutSeconds);

    // Without a context the mirror does not speak the protocol, and there is
    // nothing this generation can fall back to: the step is reported and the
    // worker's liveness guard closes it if the report is not heard either.
    if ($stepContext === null) {
        $socket->sendLog('[step] no context received for step ' . $stepId, true);
        $outcome = UmbrellaStepOutcome::failed(UmbrellaStepProtocol::CODE_STEP_CONTEXT_MISSING);
    } elseif (!$stepContext->matches($stepType, UmbrellaScriptGeneration::VALUE)) {
        $socket->sendLog('[step] context does not match step ' . $stepId, true);
        $outcome = UmbrellaStepOutcome::failed(UmbrellaStepProtocol::CODE_STEP_REQUEST_INVALID);
    } else {
        if ($stepContext->getBatchBudgetSeconds() !== null && $stepContext->getBatchBudgetSeconds() > 0) {
            $safeTimeLimit = min($safeTimeLimit, $stepContext->getBatchBudgetSeconds());
        }

        if ($stepContext->getAckWindow() !== null) {
            $socket->capAckWindow($stepContext->getAckWindow());
        }

        $handlerClass = $registry->handlerFor($stepContext->getType());

        if ($handlerClass === null) {
            $outcome = UmbrellaStepOutcome::failed(
                UmbrellaStepProtocol::CODE_UNKNOWN_STEP_TYPE,
                $stepContext->getType(),
                null,
                false
            );
        } else {
            $handler = new $handlerClass([
                'context' => $context,
                'socket' => $socket,
                'request' => $request,
            ]);
            $outcome = $handler->run($stepContext);
        }
    }

    $socket->sendStepOutcome($outcome);
    $outcomeSent = true;
} catch (\UmbrellaSocketException $e) {
    if (!$connected || $socket->hasLostConnection()) {
        $connectionFailure = UmbrellaStepSocket::connectionFailure($e);
    }
} catch (\Throwable $e) {
    if (isset($socket) && !$outcomeSent) {
        try {
            $socket->sendLog('[error] Unknown Exception Error: ' . $e->getMessage(), true);
            $socket->sendStepOutcome(UmbrellaStepOutcome::failed('unknown_error', $e->getMessage()));
        } catch (\UmbrellaSocketException $lost) {
            $connectionFailure = UmbrellaStepSocket::connectionFailure($lost);
        }
    }
} finally {
    if (isset($socket) && $socket instanceof UmbrellaWebSocket) {
        try {
            $socket->sendTelemetryCounter('backup.websocket.disconnected', [
                'request_id' => $context->getRequestId(),
                'generation' => UmbrellaScriptGeneration::VALUE,
                'step_type' => $stepType,
                'origin' => 'plugin',
            ]);
            if ($socket->supportsBatchEnd()) {
                $socket->endBatch(max(3, min(30, $safeTimeLimit + $preventTimeout - (time() - $startTimer) - 1)));
            } elseif ($connected) {
                sleep(3);
            }
        } catch (\UmbrellaSocketException $closing) {
        }
        $socket->close();
    }

    $errorHandler->unregister();

    unset($totalFilesSent, $startTimer, $safeTimeLimit);

    if ($connectionFailure !== null) {
        $html->render($connectionFailure->getMessageName() . ':' . json_encode($connectionFailure->toPayload($stepId), JSON_HEX_TAG | JSON_HEX_AMP));
    }

    $html->render('in-progress');
}

die;
