<?php

declare(strict_types = 1);

use Flute\Core\Console\Command\QueueWorkCommand;
use Flute\Core\Modules\Installer\Services\InstallerConfig;
use Flute\Core\Services\ConfigurationService;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Input\ArgvInput;

define('BASE_PATH', (string) getenv('SITE_BASE'));

require dirname(__DIR__, 5) . '/vendor/autoload.php';

$worker = new class(new InstallerConfig(new ConfigurationService(__DIR__ . '/installed-site'))) extends
    QueueWorkCommand {
    private int $jobs = 0;

    protected function runNext(): bool
    {
        $this->jobs++;
        file_put_contents(BASE_PATH . 'jobs', (string) $this->jobs);
        if ($this->jobs === 2) {
            $signal = (string) getenv('SIGNAL_FILE');
            file_put_contents(BASE_PATH . $signal, (string) getenv('SIGNAL_BODY'));
        }

        return true;
    }
};

$console = new Application();
$console->addCommand($worker);
$console->setAutoExit(false);
exit($console->run(new ArgvInput(['flute', 'queue:work', '--max-time=5'])));
