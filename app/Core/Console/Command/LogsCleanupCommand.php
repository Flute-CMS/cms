<?php

declare(strict_types = 1);

namespace Flute\Core\Console\Command;

use Flute\Core\Services\LoggerService;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

class LogsCleanupCommand extends Command
{
    protected LoggerService $loggerService;

    public function __construct(LoggerService $loggerService)
    {
        parent::__construct();
        $this->loggerService = $loggerService;
    }

    protected function configure()
    {
        $this
            ->setName('logs:cleanup')
            ->setDescription('Clean up old log files and archive logs')
            ->setHelp('This command will clean up old log files and archive logs');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $output->writeln('<info>Cleaning up old log files...</info>');

        try {
            $freed = $this->loggerService->cleanupOldLogs();

            $output->writeln(
                $freed > 0
                    ? sprintf(
                        '<info>Freed %s (logs older than %d days removed, oversized ones trimmed).</info>',
                        LoggerService::formatBytes($freed),
                        LoggerService::retentionDays(),
                    )
                    : '<info>Nothing to do — every log is inside the retention window and under the size ceiling.</info>',
            );

            return Command::SUCCESS;
        } catch (Throwable $e) {
            $output->writeln('<error>Error cleaning up log files: ' . $e->getMessage() . '</error>');

            return Command::FAILURE;
        }
    }
}
