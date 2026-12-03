<?php

declare(strict_types = 1);

namespace Flute\Core\Update\Runner;

use FilesystemIterator;
use Flute\Core\App;
use Flute\Core\Composer\ComposerManager;
use Flute\Core\Database\CoreMigrations;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Seeders\SeederRunner;
use Flute\Core\ModulesManager\ModuleManager;
use Flute\Core\Storage\Backup\BackupExclusions;
use Flute\Core\Storage\Backup\DatabaseDumper;
use Flute\Core\Storage\Backup\DumpCursor;
use Flute\Core\Storage\Backup\PdoDumper;
use Flute\Core\Update\Exceptions\InvalidReleaseManifestException;
use Flute\Core\Update\Exceptions\ReleaseVerificationException;
use Flute\Core\Update\Package\ReleaseManifest;
use Flute\Core\Update\Package\SignedRelease;
use Flute\Core\Update\Security\ReleaseKeys;
use Flute\Core\Update\Updaters\CmsPackageRecord;
use Flute\Core\Update\Updaters\ConfigDefaultsMerger;
use FluteUpdateRunner;
use FluteUpdateSwitch;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;

/**
 * The update steps that need the application, behind the one callable `FluteUpdateRunner::tick()` calls.
 * Each takes the journal and returns it; errors are RuntimeExceptions whose message starts with a code.
 */
final class AppSteps
{
    private const BUDGET = 8.0;

    public const DUMPS = 'storage/backups/db';

    /**
     * @param array<string, mixed> $journal
     * @return array<string, mixed>
     */
    public static function run(string $phase, string $step, array $journal): array
    {
        $app = App::getInstance();

        return ( new self(\BASE_PATH, $app, new SignedRelease(new ReleaseKeys())) )->dispatch(
            $phase,
            $step,
            $journal,
            microtime(true) + self::BUDGET,
        );
    }

    public function __construct(
        private readonly string $basePath,
        private readonly App $app,
        private readonly SignedRelease $verifier,
        private ?PdoDumper $dumper = null,
    ) {
    }

    /**
     * @param array<string, mixed> $j
     * @return array<string, mixed>
     */
    public function dispatch(string $phase, string $step, array $j, float $deadline): array
    {
        $stager = new Stager($this->basePath, $this->verifier);

        return match ($phase . ':' . $step) {
            'prepare:check' => $this->check($j),
            'prepare:fetch' => $stager->fetch($j, $deadline),
            'prepare:verify' => $stager->verify($j),
            'prepare:extract' => $stager->extract($j, $deadline),
            'prepare:hashes' => $stager->hashes($j, $deadline),
            'prepare:modified' => $stager->modified($j, $deadline),
            'prepare:runner' => $stager->runner($j),
            'backup:dump' => $this->dumpConsistent($j),
            'switch:dump' => $this->dumpStep($j, $deadline),
            'migrate:config' => $this->mergeConfig($j),
            'migrate:site_copies' => $this->forgetSiteCopies($j),
            'migrate:migrations' => $this->migrate($j),
            'verify:smoke' => $this->smoke($j),
            'finish:finish' => ( new UpdateFinisher($this->basePath, $this->app) )->finish($j),
            'rollback:migrations' => $this->rollbackMigrations($j),
            default => throw new RuntimeException('unknown_step: ' . $phase . ':' . $step),
        };
    }

    /**
     * Ends the update with its findings when the server cannot take it; the issues stay in `preflight`.
     *
     * @param array<string, mixed> $j
     * @return array<string, mixed>
     */
    private function check(array $j): array
    {
        $archive = (string) ( $j['source']['archive'] ?? '' );
        try {
            $manifest = $this->verifier->verify($archive, (array) ( $j['source']['sidecar'] ?? [] ));
        } catch (ReleaseVerificationException $e) {
            throw new RuntimeException('verify_' . $e->reason . ': ' . $e->getMessage(), 0, $e);
        }

        $issues = $this->preflight($manifest, $archive, (bool) ( $j['from_cli'] ?? false ), !empty($j['skip_dump']));

        $j['preflight'] = array_map(static fn(PreflightIssue $issue): array => $issue->toArray(), $issues);
        foreach ($issues as $issue) {
            if ($issue->severity === IssueSeverity::Blocking) {
                $j['phase'] = 'failed';
                $j['error'] = ['code' => $issue->code, 'message' => 'The server cannot take this update.'];

                break;
            }
        }

        return $j;
    }

    /**
     * What stops this release on this server; the admin page shows it before the update starts.
     *
     * @return list<PreflightIssue>
     */
    public function preflight(ReleaseManifest $manifest, string $archive, bool $fromCli, bool $skipDump): array
    {
        $forecast = $skipDump
            ? ['seconds' => 0, 'bytes' => 0, 'unkeyed_too_big' => false]
            : $this->dumper()->forecast();

        return ( new Preflight($this->basePath) )->check(
            $manifest,
            (int) @filesize($archive),
            $fromCli,
            $forecast,
            [],
            $this->modulePackages('zip://' . $archive . '#composer.lock'),
        );
    }

    /**
     * What stops bringing back a version an earlier update parked, checked against the vendor that would come back.
     *
     * @return list<PreflightIssue>
     */
    public function restorePreflight(string $version, string $restoreId, bool $fromCli): array
    {
        require_once \dirname(__DIR__, 4) . '/bootstrap/update-switch.php';
        try {
            $manifest = ReleaseManifest::fromJson((string) @file_get_contents(( new CmsPackageRecord($this->basePath) )->releaseFile(
                $version,
            )));
        } catch (InvalidReleaseManifestException) {
            return [new PreflightIssue('release_unreadable', IssueSeverity::Blocking)];
        }

        $vendor = FluteUpdateSwitch::parkedPath(
            FluteUpdateRunner::base($this->basePath),
            'vendor',
            $version,
            $restoreId,
        );

        return ( new Preflight($this->basePath) )->checkRestore(
            $manifest,
            2 * self::size($this->path(FluteUpdateSwitch::BACKUP . '/' . basename($restoreId))),
            $fromCli,
            $this->modulePackages($vendor . '/composer/installed.json'),
        );
    }

    /**
     * @param string $lock a composer.lock, or the installed.json of a vendor: both list `packages`
     * @return array<string, list<string>>
     */
    private function modulePackages(string $lock): array
    {
        if (!$this->app->has(ModuleManager::class) || !is_installed()) {
            return [];
        }

        $modules = $this->app->get(ModuleManager::class);
        $missing = [];
        foreach ($modules->getActive() as $module) {
            $packages = ComposerManager::unlockedRequirements(
                dirname($modules->getModuleJson($module->key)) . '/composer.json',
                $lock,
                withDev: false,
            );
            if ($packages !== []) {
                $missing[$module->key] = $packages;
            }
        }

        return $missing;
    }

    /**
     * @param array<string, mixed> $j
     * @return array<string, mixed>
     */
    private function dumpConsistent(array $j): array
    {
        $target = $this->dumpFile($j);
        $this->dumper()->dumpConsistent($target);
        $j['db_dump'] = ( new DumpCursor($target, [], done: true, bytes: (int) filesize($target)) )->toArray();

        return $j;
    }

    /**
     * On the web path the site is in maintenance, nothing writes: chunks of separate requests stay consistent.
     *
     * @param array<string, mixed> $j
     * @return array<string, mixed>
     */
    private function dumpStep(array $j, float $deadline): array
    {
        $cursor = is_array($j['db_dump'] ?? null) && ( $j['db_dump']['file'] ?? '' ) !== ''
            ? DumpCursor::fromArray($j['db_dump'])
            : $this->dumper()->start($this->dumpFile($j));
        $cursor = $this->dumper()->step($cursor, $deadline);
        $j['db_dump'] = $cursor->toArray();
        if (!$cursor->done) {
            $j['next'] = 'more';
        }

        return $j;
    }

    /**
     * @param array<string, mixed> $j
     * @return array<string, mixed>
     */
    private function mergeConfig(array $j): array
    {
        $stage = $this->path((string) ( $j['paths']['stage'] ?? '' ));
        if (is_dir($stage . '/config')) {
            ( new ConfigDefaultsMerger() )->merge(
                $stage . '/config',
                $this->path('config'),
                ( new CmsPackageRecord($this->basePath) )->previousConfig(),
            );
        }

        return $j;
    }

    /**
     * @param array<string, mixed> $j
     * @return array<string, mixed>
     */
    private function forgetSiteCopies(array $j): array
    {
        $names = array_map(basename(...), $this->stagedManifest($j)->migrations);
        $forgotten = CoreMigrations::forgetSiteCopies($this->basePath, $names);

        return $forgotten === [] ? $j : self::log($j, 'site_copies', implode(', ', $forgotten));
    }

    /**
     * One migration per call, so a slow one has a whole step and every name is in the journal before the next.
     *
     * @param array<string, mixed> $j
     * @return array<string, mixed>
     */
    private function migrate(array $j): array
    {
        $connection = $this->app->get(DatabaseConnection::class);
        $next = $connection->getPendingMigrations()[0] ?? null;
        if ($next === null) {
            $this->app->get(SeederRunner::class)->run();

            return $j;
        }

        // A process that dies between up() and the end of the step must still leave the name for the rollback.
        $j['migrations_applied'] = array_values(array_unique([
            ...( (array) ( $j['migrations_applied'] ?? [] ) ),
            $next,
        ]));
        $this->writeOwnJournal($j);
        $applied = $connection->runMigrations(null, 1);
        $j['migrations_applied'] = array_values(array_unique([...$j['migrations_applied'], ...$applied]));
        $j['next'] = 'more';

        return $j;
    }

    /** @param array<string, mixed> $j */
    private function writeOwnJournal(array $j): void
    {
        require_once \dirname(__DIR__, 4) . '/bootstrap/update-runner.php';
        if (( FluteUpdateRunner::read($this->basePath)['id'] ?? null ) === ( $j['id'] ?? false )) {
            FluteUpdateRunner::write($this->basePath, $j);
        }
    }

    /**
     * @param array<string, mixed> $j
     * @return array<string, mixed>
     */
    private function smoke(array $j): array
    {
        if (App::VERSION !== (string) ( $j['to'] ?? '' )) {
            throw new RuntimeException('stale_code: the site runs ' . App::VERSION . ', not ' . (string) $j['to']);
        }

        // The DBAL exists only once the ORM has connected; a freshly booted app has not yet.
        $connection = $this->app->get(DatabaseConnection::class);
        $connection->getOrm();
        $connection->getDbal()->database()->query('SELECT 1')->fetchAll();

        return $j;
    }

    /**
     * @param array<string, mixed> $j
     * @return array<string, mixed>
     */
    private function rollbackMigrations(array $j): array
    {
        $names = array_values(array_map(strval(...), (array) ( $j['migrations_applied'] ?? [] )));
        $undone = $this->app->get(DatabaseConnection::class)->rollbackMigrationsNamed(CoreMigrations::DIR, $names);
        $j['migrations_applied'] = array_values(array_diff($names, $undone));

        return $j;
    }

    /**
     * Same entry shape as FluteUpdateRunner::log(), which may not be loaded in this process.
     *
     * @param array<string, mixed> $j
     * @return array<string, mixed>
     */
    public static function log(array $j, string $code, string $message): array
    {
        $log = is_array($j['log'] ?? null) ? $j['log'] : [];
        $log[] = [
            'at' => time(),
            'phase' => $j['phase'] ?? null,
            'step' => $j['step'] ?? null,
            'code' => $code,
            'message' => $message,
        ];
        $j['log'] = array_slice($log, -50);

        return $j;
    }

    /** @param array<string, mixed> $j */
    private function stagedManifest(array $j): ReleaseManifest
    {
        $file = $this->path((string) ( $j['paths']['stage'] ?? '' ) . '/' . ReleaseManifest::FILE);
        try {
            return ReleaseManifest::fromJson((string) @file_get_contents($file));
        } catch (InvalidReleaseManifestException $e) {
            throw new RuntimeException('stage_missing: ' . $e->getMessage(), 0, $e);
        }
    }

    /** @param array<string, mixed> $j */
    private function dumpFile(array $j): string
    {
        return $this->path(self::DUMPS . '/' . (string) $j['id'] . '.sql.gz');
    }

    private function dumper(): PdoDumper
    {
        if ($this->dumper === null) {
            $prefix = (string) config('database.databases.default.prefix', '');
            $exclusions = $this->app->has(ModuleManager::class)
                ? BackupExclusions::fromModules($this->app->get(ModuleManager::class), $prefix)
                : new BackupExclusions();
            $this->dumper = new PdoDumper(( new DatabaseDumper() )->pdo(), $exclusions);
        }

        return $this->dumper;
    }

    private static function size(string $dir): int
    {
        if (!is_dir($dir)) {
            return 0;
        }

        $bytes = 0;
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(
            $dir,
            FilesystemIterator::SKIP_DOTS,
        )) as $file) {
            $bytes += $file instanceof SplFileInfo && $file->isFile() ? (int) $file->getSize() : 0;
        }

        return $bytes;
    }

    private function path(string $relative): string
    {
        return rtrim($this->basePath, '/') . '/' . $relative;
    }
}
