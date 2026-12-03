<?php

declare(strict_types = 1);

namespace Flute\Core\Console\Command;

use Flute\Core\Cache\AbstractCacheDriver;
use Flute\Core\Cache\SWRQueue;
use Flute\Core\Modules\Installer\Services\InstallerConfig;
use Flute\Core\Queue\QueueService;
use Flute\Core\Runtime\UpdateGate;
use Flute\Core\Runtime\WorkerRuntime;
use Flute\Core\Support\RequestMemo;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Command\SignalableCommandInterface;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\SignalRegistry\SignalRegistry;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * SIGTERM and SIGINT end the worker with exit code 0 once the job in hand is done; an idle worker ends at once.
 * So do an engine update taking the site and a restart signal for the workers, between two jobs.
 * Before the site is installed the worker idles; once the install is done it exits for a fresh process to take over.
 */
class QueueWorkCommand extends Command implements SignalableCommandInterface
{
    private bool $stopping = false;

    private bool $installed = false;

    private bool $bootedBeforeInstall = false;

    public function __construct(
        private readonly InstallerConfig $installer,
    ) {
        parent::__construct();
    }

    /**
     * Empty without pcntl (Windows, a build without it): the worker then ends the way the system ends it.
     */
    public function getSubscribedSignals(): array
    {
        return SignalRegistry::isSupported() ? [\SIGTERM, \SIGINT] : [];
    }

    public function handleSignal(int $signal, int|false $previousExitCode = 0): int|false
    {
        $this->stopping = true;

        return false;
    }

    protected function configure(): void
    {
        $this
            ->setName('queue:work')
            ->setDescription('Process queued jobs.')
            ->addOption('once', null, InputOption::VALUE_NONE, 'Process a single job and exit.')
            ->addOption('sleep', null, InputOption::VALUE_REQUIRED, 'Seconds to sleep when idle.', '1')
            ->addOption(
                'max-time',
                null,
                InputOption::VALUE_REQUIRED,
                'Exit after this many seconds, once the job in hand is done; a supervisor starts a fresh process. 0 = no limit.',
                '0',
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $once = (bool) $input->getOption('once');
        $sleep = max(1, (int) $input->getOption('sleep'));
        $maxTime = (int) $input->getOption('max-time');
        $deadline = $maxTime > 0 ? time() + $maxTime : null;
        $generationFile = WorkerRuntime::generationFile(\BASE_PATH);
        $bootGeneration = (string) @file_get_contents($generationFile);

        do {
            // An engine update swaps code this process has not loaded yet and dumps the database; saved settings
            // left what it booted with behind. A supervisor or cron starts a fresh worker.
            if (
                UpdateGate::isApplying(\BASE_PATH)
                || (string) @file_get_contents($generationFile) !== $bootGeneration
            ) {
                break;
            }

            $worked = false;

            try {
                $worked = $this->siteInstalled($io) && $this->runNext();
            } catch (\Throwable $e) {
                $io->error($e->getMessage());
            }

            if (!$worked && !$once && !$this->stopping) {
                // A signal cuts the sleep short.
                sleep($sleep);
            }
        } while (!$once && !$this->stopping && ( $deadline === null || time() < $deadline ));

        return Command::SUCCESS;
    }

    private function siteInstalled(SymfonyStyle $io): bool
    {
        if ($this->installed || !$this->bootedBeforeInstall && $this->installer->isInstalled()) {
            return $this->installed = true;
        }

        $this->bootedBeforeInstall = true;
        $this->installer->refresh();
        // This process booted without the modules and the ORM schema; a fresh one loads them.
        if ($this->installer->isInstalled()) {
            $io->writeln('The site is now installed; exiting so a fresh worker can load it.');
            $this->stopping = true;
        }

        return false;
    }

    /**
     * Takes one job off the queue and runs it; false when the queue is empty.
     */
    protected function runNext(): bool
    {
        $this->forgetEarlierWork();

        try {
            return app(QueueService::class)->workOnce();
        } finally {
            // A long-lived worker never reaches the post-response SWR drain in
            // App::run(), so revalidation tasks queued by a job would pile up in
            // static state and leak into the next job — run and reset them here.
            if (SWRQueue::hasTasks()) {
                SWRQueue::run();
            }
            SWRQueue::flush();
        }
    }

    /**
     * Before every job, as {@see \Flute\Core\Runtime\RequestScope::reset()} before every request: the job must see
     * what other processes wrote since the boot or the last job (a site linked to the platform, a cache cleared),
     * and the worker must not grow with each job.
     */
    private function forgetEarlierWork(): void
    {
        RequestMemo::flush();
        orm_release();
        unset($GLOBALS['flute_cache_epoch']);
        $cache = cache();
        if ($cache instanceof AbstractCacheDriver) {
            $cache->flushMemory();
        }
    }
}
