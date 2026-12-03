<?php

declare(strict_types = 1);

namespace Flute\Core\Composer;

use Composer\Console\Application;
use Exception;
use GuzzleHttp\Client;
use Symfony\Component\Console\Exception\RuntimeException;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Throwable;

/**
 * Manages Composer package installation, removal, and retrieval.
 */
class ComposerManager
{
    private const DEFAULT_TIMEOUT = 600;

    private ?MaintenanceFlag $maintenanceFlag = null;

    private ?WorkspaceBackup $workspaceBackup = null;

    /**
     * @param string $package The name of the package to install.
     *
     * @throws Exception If the installation fails.
     * @return string The output of the Composer command.
     */
    public function installPackage(string $package)
    {
        return $this->runComposer('require', [
            'packages' => [$package],
        ]);
    }

    public function install(): string
    {
        return $this->runComposer('install', []);
    }

    public function update(): string
    {
        return $this->runComposer('update', []);
    }

    /**
     * Packages a composer.json requires that the lock file does not hold yet; `install` refuses to run until they are locked.
     * An unreadable lock holds nothing. `$withDev: false` for a vendor installed with --no-dev, as a release's is.
     *
     * @return list<string>
     */
    public static function unlockedRequirements(string $composerJsonPath, string $lockPath, bool $withDev = true): array
    {
        $require = json_decode((string) @file_get_contents($composerJsonPath), true)['require'] ?? [];
        $lock = json_decode((string) @file_get_contents($lockPath), true);
        $locked = array_map(static fn(array $package): string => strtolower((string) ( $package['name'] ?? '' )), [
            ...( $lock['packages'] ?? [] ),
            ...( $withDev ? $lock['packages-dev'] ?? [] : [] ),
        ]);

        return array_values(array_filter(
            is_array($require) ? array_map('strval', array_keys($require)) : [],
            static fn(string $name): bool => str_contains($name, '/') && !in_array(strtolower($name), $locked, true),
        ));
    }

    /**
     * Updates only the given packages (and their dependencies), refreshing composer.lock.
     *
     * @param list<string> $packages
     *
     * @throws Exception If the update fails.
     * @return string The output of the Composer command.
     */
    public function updatePackages(array $packages)
    {
        $packages = array_values(array_filter(array_map('strval', $packages)));

        if ($packages === []) {
            return $this->install();
        }

        return $this->runComposer('update', [
            'packages' => $packages,
            '--with-all-dependencies' => true,
        ]);
    }

    /**
     * @param string $package The name of the package to remove.
     *
     * @throws Exception If the removal fails.
     * @return string The output of the Composer command.
     */
    public function removePackage(string $package)
    {
        return $this->runComposer('remove', [
            'packages' => [$package],
        ]);
    }

    /**
     * Fetches package information from Packagist.
     *
     * @param int|null $page The page number for pagination.
     * @param string|null $search The search query.
     * @param int|null $length The number of results per page.
     *
     * @return array The array of package information.
     */
    public function getPackagistItems(?int $page, ?string $search, ?int $length)
    {
        set_time_limit(0);
        // Bounded: set_time_limit(0) above means a hung Packagist would pin the worker forever.
        $guzzle = new Client(['connect_timeout' => 5, 'timeout' => 15]);

        if (!empty($search)) {
            $res = $guzzle->get(
                'https://packagist.org/search.json?'
                    . http_build_query([
                        'q' => $search,
                        'per_page' => $length,
                        'page' => $page,
                    ]),
            );

            return json_decode($res->getBody()->getContents(), true);
        }
        $res = $guzzle->get("https://packagist.org/explore/popular.json?per_page={$length}&page={$page}");
        $content = json_decode($res->getBody()->getContents(), true);

        return [
            'results' => $content['packages'],
            'total' => $content['total'],
        ];
    }

    private function runComposer(string $command, array $extraInput = []): string
    {
        $this->bootstrapEnv();
        $this->assertWritableWorkspace();

        $app = new Application();
        $app->setAutoExit(false);

        $input = new ArrayInput(array_merge([
            'command' => $command,
            '--working-dir' => $this->workingDir(),
            '--no-interaction' => true,
            '--no-ansi' => true,
            '--no-progress' => true,
            '--optimize-autoloader' => true,
            '-v' => true,
            '--ignore-platform-reqs' => true,
            '--no-scripts' => true,
        ], $extraInput));

        $output = new BufferedOutput();

        try {
            return $this->runComposerSafely($app, $input, $output, $command);
        } catch (RuntimeException $e) {
            $message = $e->getMessage();
            if (str_contains($message, 'Could not delete')) {
                $message .= ' (check permissions/ownership for "vendor/" and "composer.lock")';
            }

            throw new Exception('Composer runtime error: ' . $message);
        } catch (Throwable $e) {
            throw new Exception('Error during composer "' . $command . '": ' . $e->getMessage());
        }
    }

    private function runComposerSafely(
        Application $app,
        ArrayInput $input,
        BufferedOutput $output,
        string $command,
    ): string {
        $lockHandle = null;
        $rollback = null;
        $hadMaintenanceFlag = false;
        $shouldDisableMaintenanceFlag = true;
        $maintenancePayload = [];
        $vendorBackup = null;

        try {
            $lockHandle = $this->acquireComposerLock();
            $hadMaintenanceFlag = $this->maintenanceFlag()->exists();
            $maintenancePayload = $this->maintenanceFlag()->enable();
            $rollback = $this->workspaceBackup()->createRollbackState();
            $vendorBackup = $this->workspaceBackup()->createVendorBackupIfEnabled();

            [$exitCode, $outputContent] = $this->suppressDeprecationsDuring(static function () use (
                $app,
                $input,
                $output,
            ) {
                $exitCode = $app->run($input, $output);

                return [$exitCode, $output->fetch()];
            });

            if ($exitCode !== 0) {
                throw new Exception(
                    'Composer command failed: "'
                    . $command
                    . '" (exit code '
                    . $exitCode
                    . '). Output: '
                    . $outputContent,
                );
            }

            $this->workspaceBackup()->cleanupRollbackState($rollback);

            return $outputContent;
        } catch (Throwable $e) {
            $vendorRestoreMessage = null;
            if (is_array($vendorBackup) && !empty($vendorBackup['path'])) {
                $vendorRestoreMessage = $this->workspaceBackup()->restoreVendorBackup($vendorBackup['path']);
                if ($vendorRestoreMessage !== 'vendor restored') {
                    $shouldDisableMaintenanceFlag = false;
                    $this->maintenanceFlag()->markAsForced($maintenancePayload, 'vendor rollback failed');
                }
            }

            if ($rollback !== null) {
                $restoreMessage = $this->workspaceBackup()->restoreRollbackState($rollback);
                $repairMessage = null;
                if ($vendorRestoreMessage === null || $vendorRestoreMessage !== 'vendor restored') {
                    $repairMessage = $this->attemptRepairInstall($rollback);
                }

                $message = $e->getMessage();
                if ($restoreMessage !== null) {
                    $message .= ' | rollback: ' . $restoreMessage;
                }
                if ($vendorRestoreMessage !== null) {
                    $message .= ' | vendor: ' . $vendorRestoreMessage;
                }
                if ($repairMessage !== null) {
                    $message .= ' | repair: ' . $repairMessage;
                }
                $message .= ' | backup: ' . $rollback['dir'];

                throw new Exception($message);
            }

            throw $e;
        } finally {
            // A run that never got the lock must not lift the flag of the run that holds it.
            if (
                is_resource($lockHandle)
                && $shouldDisableMaintenanceFlag
                && $this->maintenanceFlag()->shouldClearAfterComposerRun($hadMaintenanceFlag)
            ) {
                $this->maintenanceFlag()->disable();
            }

            if (is_resource($lockHandle)) {
                @flock($lockHandle, LOCK_UN);
                @fclose($lockHandle);
            }
        }
    }

    private function attemptRepairInstall(array $rollback): ?string
    {
        try {
            $this->bootstrapEnv();

            $app = new Application();
            $app->setAutoExit(false);

            $input = new ArrayInput([
                'command' => 'install',
                '--working-dir' => $this->workingDir(),
                '--no-interaction' => true,
                '--no-ansi' => true,
                '--no-progress' => true,
                '--optimize-autoloader' => true,
                '-v' => true,
                '--ignore-platform-reqs' => true,
                '--no-scripts' => true,
            ]);

            $output = new BufferedOutput();

            [$exitCode, $outputContent] = $this->suppressDeprecationsDuring(static function () use (
                $app,
                $input,
                $output,
            ) {
                $exitCode = $app->run($input, $output);

                return [$exitCode, $output->fetch()];
            });

            if ($exitCode !== 0) {
                return 'install exit code ' . $exitCode;
            }

            return 'install ok';
        } catch (Throwable $e) {
            return $e->getMessage();
        }
    }

    private function suppressDeprecationsDuring(callable $callback): mixed
    {
        $oldDisplayErrors = ini_get('display_errors');
        $oldErrorReporting = error_reporting();

        if (function_exists('ini_set')) {
            @ini_set('display_errors', '0');
        }
        error_reporting($oldErrorReporting & ~E_DEPRECATED & ~E_USER_DEPRECATED);

        try {
            return $callback();
        } finally {
            if (function_exists('ini_set')) {
                @ini_set('display_errors', (string) $oldDisplayErrors);
            }
            error_reporting($oldErrorReporting);
        }
    }

    private function workingDir(): string
    {
        $base = rtrim(BASE_PATH, " \t\n\r\0\x0B");
        $real = realpath($base);

        return rtrim($real !== false ? $real : $base, DIRECTORY_SEPARATOR);
    }

    private function assertWritableWorkspace(): void
    {
        $workingDir = $this->workingDir();

        $composerJson = $workingDir . '/composer.json';
        if (file_exists($composerJson) && !is_writable($composerJson)) {
            throw new Exception('composer.json is not writable: ' . $composerJson);
        }

        $composerLock = $workingDir . '/composer.lock';
        if (file_exists($composerLock) && !is_writable($composerLock)) {
            throw new Exception('composer.lock is not writable: ' . $composerLock);
        }
        if (!file_exists($composerLock) && !is_writable($workingDir)) {
            throw new Exception('Project directory is not writable (composer.lock cannot be created): ' . $workingDir);
        }

        $vendorDir = $workingDir . '/vendor';
        if (is_dir($vendorDir) && !is_writable($vendorDir)) {
            throw new Exception('vendor directory is not writable: ' . $vendorDir);
        }
    }

    private function maintenanceFlag(): MaintenanceFlag
    {
        return $this->maintenanceFlag ??= new MaintenanceFlag($this->workingDir());
    }

    private function workspaceBackup(): WorkspaceBackup
    {
        return $this->workspaceBackup ??= new WorkspaceBackup($this->workingDir());
    }

    /** @return resource */
    private function acquireComposerLock()
    {
        $lockPath = storage_path('composer/lock');
        $handle = @fopen($lockPath, 'c+');
        // Two composer runs at once leave vendor/ half written: no lock, no run.
        if ($handle === false) {
            throw new Exception('Composer lock cannot be opened: ' . $lockPath);
        }

        $start = microtime(true);
        $timeout = 30.0;

        while (true) {
            if (@flock($handle, LOCK_EX | LOCK_NB)) {
                return $handle;
            }

            if (( microtime(true) - $start ) >= $timeout) {
                @fclose($handle);

                throw new Exception('Composer lock timeout (' . (int) $timeout . 's): ' . $lockPath);
            }

            usleep(200000);
        }
    }

    private function bootstrapEnv(): void
    {
        static $initialized = false;
        if ($initialized) {
            return;
        }
        $initialized = true;

        $base = $this->workingDir();

        @chdir($base);

        @set_time_limit(0);
        if (function_exists('ini_set')) {
            @ini_set('memory_limit', '-1');
        }

        $composerDir = storage_path('composer');
        $composerHome = $composerDir . '/home';
        $composerCache = $composerDir . '/cache';
        $tempDir = $composerDir . '/tmp';

        foreach ([$composerHome, $composerCache, $tempDir] as $dir) {
            if (!is_dir($dir)) {
                @mkdir($dir, 0o775, true);
            }
        }

        putenv('COMPOSER_HOME=' . $composerHome);
        putenv('COMPOSER_CACHE_DIR=' . $composerCache);
        putenv('COMPOSER_TMP_DIR=' . $tempDir);
        putenv('TMPDIR=' . $tempDir);
        putenv('HOME=' . $base);

        if (function_exists('ini_set') && is_writable($tempDir)) {
            @ini_set('sys_temp_dir', $tempDir);
        }

        putenv('COMPOSER_DISABLE_XDEBUG_WARN=1');
        putenv('COMPOSER_MEMORY_LIMIT=-1');
        putenv('COMPOSER_ALLOW_SUPERUSER=1');
        putenv('COMPOSER_NO_INTERACTION=1');
        putenv('COMPOSER_PROCESS_TIMEOUT=' . self::DEFAULT_TIMEOUT);
    }
}
