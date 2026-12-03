<?php

declare(strict_types = 1);

namespace Flute\Core\Console\Command;

use Flute\Core\App;
use Flute\Core\Services\AuditLogService;
use Flute\Core\Update\Exceptions\RestoreUnavailableException;
use Flute\Core\Update\Exceptions\UpdateInProgressException;
use Flute\Core\Update\Package\SignedRelease;
use Flute\Core\Update\Runner\AppSteps;
use Flute\Core\Update\Runner\IssueSeverity;
use Flute\Core\Update\Runner\LocalFeed;
use Flute\Core\Update\Runner\PlatformFeed;
use Flute\Core\Update\Runner\PreflightIssue;
use Flute\Core\Update\Runner\UpdateOutcome;
use Flute\Core\Update\Runner\UpdateStarter;
use Flute\Core\Update\Security\ReleaseKeys;
use FluteUpdateRunner;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Throwable;

final class UpdateCoreCommand extends Command
{
    private const DONE = 0;

    private const FAILED = 1;

    private const STUCK = 2;

    private const RUN_AGAIN = 3;

    private const DOWNLOAD_ATTEMPTS = 5;

    protected function configure(): void
    {
        $this
            ->setName('update:core')
            ->setDescription('Update the engine, restore a version an update kept, or drive the update in progress.')
            ->addOption(
                'feed',
                null,
                InputOption::VALUE_REQUIRED,
                'Release feed file (defaults to app.update_feed_file).',
            )
            ->addOption('to', null, InputOption::VALUE_REQUIRED, 'Install this version instead of the newest.')
            ->addOption('restore', null, InputOption::VALUE_REQUIRED, 'Bring back a version an earlier update kept.')
            ->addOption('skip-dump', null, InputOption::VALUE_NONE, 'Update without dumping the database first.')
            ->addOption('cancel', null, InputOption::VALUE_NONE, 'Cancel an update that has not touched the site yet.')
            ->addOption('step', null, InputOption::VALUE_NONE, 'Run one step and exit.')
            ->addOption(
                'retry-rollback',
                null,
                InputOption::VALUE_NONE,
                'Retry the rollback of an update that got stuck, once its cause is fixed.',
            )
            ->addOption(
                'continue',
                null,
                InputOption::VALUE_NONE,
                'Only drive the update in progress, never start one.',
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $starter = new UpdateStarter(\BASE_PATH);

        try {
            if ($input->getOption('cancel')) {
                if (!$this->isActive($starter->current())) {
                    $io->note('No engine update is running.');

                    return self::DONE;
                }
                $starter->cancel();
                $io->success('The update is cancelled; the site was not touched.');

                return self::DONE;
            }

            // A retry the entry already handled lands here once the rollback is over: report it, start nothing.
            if (
                !$this->isActive($starter->current())
                && !$input->getOption('continue')
                && !$input->getOption('retry-rollback')
            ) {
                $started = $this->begin($input, $io, $starter);
                if ($started !== null) {
                    return $started;
                }
            }
        } catch (UpdateInProgressException|RestoreUnavailableException $e) {
            $io->error($e->getMessage());

            return self::FAILED;
        }

        return $this->drive($io, $starter, (bool) $input->getOption('step'));
    }

    /** Null once a journal is written; otherwise the exit code. */
    private function begin(InputInterface $input, SymfonyStyle $io, UpdateStarter $starter): ?int
    {
        $restore = $input->getOption('restore');
        if (is_string($restore) && $restore !== '') {
            $id = $starter->restoreId($restore) ?? throw new RestoreUnavailableException($restore);
            $issues = ( new AppSteps(
                \BASE_PATH,
                App::getInstance(),
                new SignedRelease(new ReleaseKeys()),
            ) )->restorePreflight($restore, $id, fromCli: true);
            $blocking = array_filter(
                $issues,
                static fn(PreflightIssue $i): bool => $i->severity === IssueSeverity::Blocking,
            );
            if ($blocking !== []) {
                $io->error('The server cannot take this restore.');
                $this->listIssues($io, array_map(static fn(PreflightIssue $i): array => $i->toArray(), $blocking));

                return self::FAILED;
            }

            $starter->restore($restore, fromCli: true);
            $io->writeln('Restoring ' . $restore . '.');

            return null;
        }

        $feedFile = $input->getOption('feed');
        if (!is_string($feedFile) && !$this->fetch($io)) {
            return self::FAILED;
        }
        $feed = LocalFeed::configured(\BASE_PATH, is_string($feedFile) ? $feedFile : null);
        $version = $input->getOption('to');
        $release = is_string($version) && $version !== ''
            ? $feed->find($version)
            : $feed->latestFor((string) config('app.update_channel', 'stable'), App::VERSION);

        if ($release === null) {
            $io->writeln(
                is_string($version) && $version !== ''
                    ? 'Version ' . $version . ' is not in the update feed.'
                    : 'The engine is up to date (' . App::VERSION . ').',
            );

            return is_string($version) && $version !== '' ? self::FAILED : self::DONE;
        }

        $starter->start($release, fromCli: true, skipDump: (bool) $input->getOption('skip-dump'));
        $io->writeln('Updating ' . App::VERSION . ' → ' . $release->version . '.');

        return null;
    }

    /** Brings the platform's release into the local feed; false when its archive could not be downloaded. */
    private function fetch(SymfonyStyle $io): bool
    {
        $feed = app(PlatformFeed::class);
        $row = $feed->refresh((string) config('app.update_channel', 'stable'), maxAge: 0);
        $local = $row === null ? null : LocalFeed::configured(\BASE_PATH)->find((string) $row['version']);
        if ($row === null || $local !== null && is_file($local->archivePath)) {
            return true;
        }

        $io->writeln('Downloading Flute ' . $row['version'] . '.');
        for ($failures = 0; $failures < self::DOWNLOAD_ATTEMPTS;) {
            $before = $feed->received($row);
            try {
                if ($feed->advance($row, 5.0)) {
                    return true;
                }
                $failures = $feed->received($row) > $before ? 0 : $failures + 1;
            } catch (Throwable $e) {
                $failures++;
                $io->writeln($e->getMessage());
            }
            if ($failures > 0) {
                sleep($failures);
            }
            $io->writeln((int) floor(( $feed->received($row) / $row['sidecar']['size'] ) * 100) . ' %');
        }
        $io->error('The release was not downloaded. Run `php flute update:core` again to go on from this place.');

        return false;
    }

    /**
     * This process holds the classes of the version it booted: once the update renames them, a fresh process
     * goes on, through the runner the update staged.
     */
    private function drive(SymfonyStyle $io, UpdateStarter $starter, bool $once): int
    {
        $seen = '';
        $crossed = false;
        while (true) {
            $journal = $starter->current() ?? [];
            if (!$this->isActive($journal) && ( $journal['phase'] ?? null ) !== 'stuck') {
                if (!$crossed) {
                    return $this->report($io, $journal);
                }

                // The report records the outcome, an app write this process may no longer make.
                $this->continueInFreshProcess();

                return ( $journal['phase'] ?? null ) === 'failed' ? self::FAILED : self::DONE;
            }

            if (FluteUpdateRunner::holds($journal)) {
                if (( $journal['phase'] ?? null ) === 'stuck') {
                    $io->error(FluteUpdateRunner::stuckHelp($journal));

                    return self::STUCK;
                }
                if ($once || !function_exists('proc_open')) {
                    $io->writeln('Run `php flute update:core` again to continue.');

                    return self::RUN_AGAIN;
                }
                $this->continueInFreshProcess();
                $crossed = true;

                continue;
            }

            $before = $journal;
            $journal = FluteUpdateRunner::tick(\BASE_PATH);
            $at = ( $journal['phase'] ?? '' ) . ':' . ( $journal['step'] ?? '' );
            if ($at !== $seen) {
                $io->writeln($at);
                $seen = $at;
            }
            if ($once) {
                return self::DONE;
            }
            if ($journal === $before) {
                sleep(1);
            }
        }
    }

    private function continueInFreshProcess(): void
    {
        $process = proc_open(
            [\PHP_BINARY, \BASE_PATH . 'flute', 'update:core', '--continue'],
            [0 => ['pipe', 'r'], 1 => \STDOUT, 2 => \STDERR],
            $pipes,
            \BASE_PATH,
        );
        if ($process === false) {
            sleep(1);

            return;
        }
        fclose($pipes[0]);
        proc_close($process);
    }

    /** @param array<string, mixed> $journal */
    private function report(SymfonyStyle $io, array $journal): int
    {
        ( new UpdateOutcome(\BASE_PATH, app(AuditLogService::class)) )->record();
        $phase = $journal['phase'] ?? null;
        if ($phase === 'done') {
            $io->success('The site runs ' . (string) ( $journal['to'] ?? App::VERSION ) . '.');
            // A CLI process cannot clear the cache of the web server's PHP.
            $io->note('Restart PHP (PHP-FPM, the web server or its workers) so it drops the old code it has cached.');

            return self::DONE;
        }

        if ($phase === 'failed') {
            $error = is_array($journal['error'] ?? null) ? $journal['error'] : [];
            $io->error(sprintf(
                'The update did not go through: %s%s',
                (string) ( $error['code'] ?? 'unknown' ),
                isset($error['message']) ? '. ' . $error['message'] : '',
            ));
            $this->listIssues($io, (array) ( $journal['preflight'] ?? [] ));

            return self::FAILED;
        }

        $io->writeln('No engine update in progress.');

        return self::DONE;
    }

    /** @param array<array-key, mixed> $issues PreflightIssue::toArray() rows */
    private function listIssues(SymfonyStyle $io, array $issues): void
    {
        foreach ($issues as $issue) {
            $io->writeln(sprintf(
                '  %s %s %s',
                $issue['severity'] ?? '',
                $issue['code'] ?? '',
                json_encode($issue['params'] ?? [], \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE),
            ));
        }
    }

    /** @param array<string, mixed>|null $journal */
    private function isActive(?array $journal): bool
    {
        return in_array($journal['phase'] ?? null, ['prepare', 'backup', ...FluteUpdateRunner::APPLYING], true);
    }
}
