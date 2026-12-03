<?php

declare(strict_types = 1);

namespace Flute\Core\Console\Command;

use Flute\Core\Cache\SWRQueue;
use Flute\Core\Scheduler\TaskScheduler;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Crontab entry point: runs every due task of {@see TaskScheduler}.
 * Each task has its own lock and try/catch, so one failure never stops the others; the tick exits non-zero if any failed.
 */
class RunCronCommand extends Command
{
    public function __construct(
        private readonly TaskScheduler $tasks,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->setName('cron:run')
            ->setDescription('Runs all due scheduled tasks')
            ->setHelp('Runs every scheduled task that is due. Add to crontab: * * * * * php flute cron:run');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $results = $this->tasks->runDue();

        // A task that read a stale cache entry queued its refresh; only the end of a web
        // request and the queue worker run that queue, and this process ends here.
        if (SWRQueue::hasTasks()) {
            SWRQueue::run();
        }
        SWRQueue::flush();

        foreach ($results as $name => $status) {
            $tag = $status === TaskScheduler::STATUS_FAILED ? 'error' : 'info';
            $output->writeln("<{$tag}>{$name}: {$status}</{$tag}>");
        }

        $failed = array_keys($results, TaskScheduler::STATUS_FAILED, true);
        $output->writeln(sprintf('<info>%d task(s) run, %d failed.</info>', count($results), count($failed)));

        // Every task still ran; the exit code is what a cron monitor sees.
        return $failed === [] ? Command::SUCCESS : Command::FAILURE;
    }
}
