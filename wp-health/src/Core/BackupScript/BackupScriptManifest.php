<?php

namespace WPUmbrella\Core\BackupScript;

/**
 * The file list of every compiled script generation.
 */
class BackupScriptManifest
{
    const GENERATION_V4 = 'v4';
    const GENERATION_V5 = 'v5';
    const GENERATION_RESTORE_V5 = 'restore-v5';
    const GENERATION_ROOT_ROUTER = 'root-router';

    const SHARED_SOURCE_PREFIX = '../backup-script/';

    const RESTORE_V5_SOURCE = 'restore-script-v5';
    const RESTORE_V5_ENTRY = 'entry.php';
    const RESTORE_V5_ALLOWED_MIRRORS = 'allowed-mirrors.json';
    const RESTORE_V5_VERSION_TOKEN = '[[UMBRELLA_RESTORE_V5_VERSION]]';
    const RESTORE_V5_MIRRORS_TOKEN = '[[UMBRELLA_RESTORE_V5_ALLOWED_MIRRORS]]';

    const ROOT_ROUTER_SOURCE = 'root-router';
    const ROOT_ROUTER_OUTPUT = 'umbrella-router.php';
    const ROOT_ROUTER_VERSION_TOKEN = '[[UMBRELLA_ROOT_ROUTER_VERSION]]';
    const ROOT_ROUTER_GATEWAY_SHA256_TOKEN = '[[UMBRELLA_ROOT_ROUTER_GATEWAY_SHA256]]';
    const ROOT_ROUTER_SHARED_PREFIX = '../restore-script-v5/';

    /**
     * @return array
     */
    public static function generations()
    {
        return [
            self::GENERATION_V4 => [
                'source' => 'backup-script',
                'output' => 'cloner.php',
                'ships_artifact' => true,
                'files' => self::firstGenerationFiles(),
            ],
            self::GENERATION_V5 => [
                'source' => 'backup-script-v5',
                'output' => 'cloner.php',
                'ships_artifact' => false,
                'tokens' => [
                    '[[UMBRELLA_SCRIPT_GENERATION]]' => self::GENERATION_V5,
                ],
                'files' => array_merge(
                    self::sharedFromFirstGeneration(),
                    [
                        'Step/ScriptGeneration.php',
                        'Step/StepProtocol.php',
                        'Step/StepContext.php',
                        'Step/StepRequestContext.php',
                        'Step/StepOutcome.php',
                        'Step/StepTlsProbe.php',
                        'Step/StepSocket.php',
                        'Step/AbstractStepHandler.php',
                        'Step/Handler/ScanStep.php',
                        'Step/Handler/ScanDictionaryStep.php',
                        'Step/Handler/ScanSizeStep.php',
                        'Step/Handler/ScanIntegrityStep.php',
                        'Step/SchemaOnlyTables.php',
                        'Step/MarkedRotatingFileHandle.php',
                        'Step/TablePartsDump.php',
                        'Step/Handler/StreamDatabaseStep.php',
                        'Step/Handler/StreamFilesStep.php',
                        'Step/Handler/CheckDirectoriesStep.php',
                        'Step/Handler/CleanupStep.php',
                        'Step/StepRegistry.php',
                        'script.php',
                    ]
                ),
            ],
            self::GENERATION_RESTORE_V5 => self::restoreV5Generation(),
            self::GENERATION_ROOT_ROUTER => self::rootRouterGeneration(),
        ];
    }

    /**
     * @return array
     */
    protected static function restoreV5Generation()
    {
        $files = self::restoreV5Files();

        return [
            'source' => self::RESTORE_V5_SOURCE,
            'output' => 'umbrella-gateway.php',
            'ships_artifact' => true,
            'tokens' => [
                self::RESTORE_V5_VERSION_TOKEN => self::restoreV5Version($files),
                self::RESTORE_V5_MIRRORS_TOKEN => self::restoreV5AllowedMirrors(),
            ],
            'files' => $files,
        ];
    }

    /**
     * The contract first, then the shared sources, then each folder sorted,
     * then the entry point. Computed so that tracks adding files never edit
     * a shared list.
     *
     * @return array
     */
    protected static function restoreV5Files()
    {
        $files = array_merge(
            [
                'Core/RunnerFailure.php',
                'Core/ActionResult.php',
                'Core/Journal.php',
                'Core/RunContext.php',
                'Core/RunnerAction.php',
                'Files/PathGuard.php',
                'Database/DatabaseCommitter.php',
            ],
            self::restoreV5SharedFiles()
        );

        foreach (['Core', 'Files', 'Stream', 'Database', 'Commit', 'Action'] as $folder) {
            $found = glob(self::restoreV5Directory() . '/' . $folder . '/*.php');
            $names = [];

            foreach ($found === false ? [] : $found as $path) {
                if (is_file($path)) {
                    $names[] = $folder . '/' . basename($path);
                }
            }

            usort($names, 'strcmp');

            foreach ($names as $name) {
                if (!in_array($name, $files, true)) {
                    $files[] = $name;
                }
            }
        }

        $files[] = self::RESTORE_V5_ENTRY;

        return $files;
    }

    /**
     * @return array
     */
    protected static function restoreV5SharedFiles()
    {
        return [
            '../backup-script-v5/Step/StepTlsProbe.php',
        ];
    }

    /**
     * "v5-" and the first 12 hex of the sha256 of the sources as the compiler
     * concatenates them, before any token is replaced.
     *
     * @param array $files
     * @return string
     */
    protected static function restoreV5Version($files)
    {
        return 'v5-' . self::sourceHash(self::restoreV5Directory(), $files);
    }

    /**
     * The router served at the site root: the signed-call core of the gateway and a short list of actions, without
     * runtime, journal, run modes nor commit.
     *
     * @return array
     */
    protected static function rootRouterGeneration()
    {
        $files = self::rootRouterFiles();

        return [
            'source' => self::ROOT_ROUTER_SOURCE,
            'output' => self::ROOT_ROUTER_OUTPUT,
            'ships_artifact' => true,
            'tokens' => [
                self::ROOT_ROUTER_VERSION_TOKEN => 'router-' . self::sourceHash(self::rootRouterDirectory(), $files),
            ],
            // The sha256 of the gateway compiled from the same sources: the only file restore.deposit copies.
            'artifact_hashes' => [
                self::ROOT_ROUTER_GATEWAY_SHA256_TOKEN => self::GENERATION_RESTORE_V5,
            ],
            'files' => $files,
        ];
    }

    /**
     * @return array
     */
    protected static function rootRouterFiles()
    {
        $shared = [
            'Core/RunnerFailure.php',
            'Core/ActionResult.php',
            'Core/RunContext.php',
            'Core/RunnerAction.php',
            'Core/Base64.php',
            'Core/JsonBytes.php',
            'Core/Response.php',
            'Core/HeaderGate.php',
            'Core/Canonical.php',
            'Core/SignatureVerifier.php',
            'Core/KeyFile.php',
            'Core/FileMode.php',
            'Core/Runtime.php',
            'Core/Tree.php',
            'Core/NonceStore.php',
            'Core/SiteRoot.php',
            'Core/RootName.php',
            'Core/Scope.php',
            'Core/RequestContext.php',
            'Core/WpConfig.php',
            'Core/TableName.php',
            'Core/DatabaseAccess.php',
            'Core/PluginState.php',
            'Core/UpdateSite.php',
            'Action/DepositAction.php',
            'Action/UpdateStatusAction.php',
            'Action/UpdateRestoreTempBackupAction.php',
            'Action/UpdateDisableAction.php',
            'Action/UpdateEnableAction.php',
        ];

        return array_merge(
            array_map(function ($file) {
                return self::ROOT_ROUTER_SHARED_PREFIX . $file;
            }, $shared),
            [
                'RouterRegistry.php',
                'RouterEntry.php',
                'RouterStatusAction.php',
                'RouterRotateAction.php',
                'RouterDepositAction.php',
                'entry.php',
            ]
        );
    }

    /**
     * @return string
     */
    protected static function rootRouterDirectory()
    {
        return dirname(dirname(dirname(__DIR__))) . '/' . self::ROOT_ROUTER_SOURCE;
    }

    /**
     * The first 12 hex of the sha256 of the sources as the compiler concatenates them, before any token is replaced.
     *
     * @param string $directory
     * @param array $files
     * @return string
     */
    protected static function sourceHash($directory, $files)
    {
        $concatenated = '';

        foreach ($files as $relativePath) {
            $path = $directory . '/' . $relativePath;
            $content = is_readable($path) ? file_get_contents($path) : false;

            if ($content === false) {
                continue;
            }

            $firstLineBreak = strpos($content, "\n");
            $concatenated .= $firstLineBreak === false ? '' : substr($content, $firstLineBreak + 1);
        }

        return substr(hash('sha256', $concatenated), 0, 12);
    }

    /**
     * @return string JSON list of the mirrors a run may stream from, one mirror per line
     */
    protected static function restoreV5AllowedMirrors()
    {
        $path = self::restoreV5Directory() . '/' . self::RESTORE_V5_ALLOWED_MIRRORS;
        $decoded = is_readable($path) ? json_decode((string) file_get_contents($path), true) : null;

        if (!is_array($decoded) || $decoded === []) {
            return '[]';
        }

        $lines = array_map(function ($mirror) {
            return json_encode($mirror, JSON_UNESCAPED_SLASHES);
        }, $decoded);

        return "[\n" . implode(",\n", $lines) . "\n]";
    }

    /**
     * @return string
     */
    protected static function restoreV5Directory()
    {
        return dirname(dirname(dirname(__DIR__))) . '/' . self::RESTORE_V5_SOURCE;
    }

    /**
     * @return array
     */
    protected static function firstGenerationFiles()
    {
        return [
            'Exception/DefaultException.php',
            'Exception/UmbrellaException.php',
            'Exception/UmbrellaInternalRequestException.php',
            'Exception/UmbrellaSocketException.php',
            'Backup/ProcessCapacityTrait.php',
            'Exception/UmbrellaPreventMaxExecutionTime.php',
            'Exception/UmbrellaDatabasePreventMaxExecutionTime.php',
            'Database/Model/ConnectionInterface.php',
            'Database/Model/DatabaseStatementInterface.php',
            'Backup/ChecksumDictionaryGenerator.php',
            'Backup/SiteChecksumDirectoryGenerator.php',
            'Backup/AbstractProcessBackup.php',
            'Context.php',
            'Backup/BackupLogCode.php',
            'Backup/CheckupDirectories.php',
            'Backup/DatabaseBackup.php',
            'Backup/FileBackup.php',
            'Backup/ScanBackup.php',
            'Cleanup.php',
            'Database/Connection/MySQLConnection.php',
            'Database/Connection/MySQLiConnection.php',
            'Database/Connection/PDOConnection.php',
            'Database/DatabaseConfiguration.php',
            'Database/DatabaseFunction.php',
            'Database/Dump/SqlInstruction.php',
            'Database/Import/CharsetFixer.php',
            'Database/Import/DatabaseImportTable.php',
            'Database/Import/DumpScanner.php',
            'Database/Import/ImportDump.php',
            'Database/Import/ImportState.php',
            'Database/Model/TableType.php',
            'Database/Statement/MySQLStatement.php',
            'Database/Statement/MySQLiStatement.php',
            'Database/Statement/PDOStatement.php',
            'Database/Table/Column.php',
            'Database/Table/Table.php',
            'Encryption/UTF8.php',
            'ErrorHandler/ErrorHandler.php',
            'FileHandle.php',
            'Filesystem/RotatingFileHandle.php',
            'HTMLSynchronize.php',
            'Helper/DirectoryExclusion.php',
            'Helper/FileExclusion.php',
            'Helper/RelativePath.php',
            'Helper/StatInfo.php',
            'Helper/UmbrellaDirectoryIterator.php',
            'Stream/WebSocket.php',
            'script.php',
        ];
    }

    /**
     * Every source of the first generation but its entry point, in its order.
     *
     * @return array
     */
    protected static function sharedFromFirstGeneration()
    {
        $shared = [];

        foreach (self::firstGenerationFiles() as $file) {
            if ($file === 'script.php') {
                continue;
            }

            $shared[] = self::SHARED_SOURCE_PREFIX . $file;
        }

        return $shared;
    }

    /**
     * @param string $generation
     * @return array
     * @throws \InvalidArgumentException
     */
    public static function generation($generation)
    {
        $generations = self::generations();

        if (!isset($generations[$generation])) {
            throw new \InvalidArgumentException(sprintf(
                'Unknown script generation "%s". Known generations: %s.',
                $generation,
                implode(', ', array_keys($generations))
            ));
        }

        return $generations[$generation];
    }
}
