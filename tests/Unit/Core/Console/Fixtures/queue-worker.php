<?php

declare(strict_types = 1);

/**
 * `queue:work` with a stand-in queue: one job that takes JOB_SECONDS and leaves a file when it starts
 * and when it ends, then an empty queue. Arguments are passed on to the command.
 */

use Flute\Core\Console\Command\QueueWorkCommand;
use Flute\Core\Modules\Installer\Services\InstallerConfig;
use Flute\Core\Services\ConfigurationService;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Input\ArgvInput;

// A site of its own: no update journal, no restart signal.
define('BASE_PATH', sys_get_temp_dir() . '/flute-queue-worker-site/');

require dirname(__DIR__, 5) . '/vendor/autoload.php';

$worker = new class(new InstallerConfig(new ConfigurationService(__DIR__ . '/installed-site'))) extends
    QueueWorkCommand {
    private bool $done = false;

    protected function runNext(): bool
    {
        $marker = (string) getenv('JOB_MARKER');
        if ($this->done || $marker === '') {
            return false;
        }

        $this->done = true;
        touch($marker . '.started');

        // A signal ends usleep() early, as it ends a real job's blocking call; the job carries on.
        $end = microtime(true) + (float) getenv('JOB_SECONDS');
        while (microtime(true) < $end) {
            usleep(20_000);
        }

        touch($marker . '.finished');

        return true;
    }
};

$console = new Application();
$console->addCommand($worker);
$console->run(new ArgvInput(['flute', 'queue:work', ...array_slice($argv, 1)]));
