<?php

declare(strict_types = 1);

namespace Flute\Core\Console\Command;

use Flute\Core\Runtime\WorkerSweep;
use Flute\Core\Update\Package\IonCubePaths;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

class ServeCommand extends Command
{
    private bool $jobs = true;

    private const DEFAULT_HOST = '127.0.0.1';

    private const DEFAULT_PORT = 8088;

    /**
     * Each worker boots the whole CMS, so FrankenPHP's CPU-count default (33 threads here) takes 48s to answer.
     */
    private const DEFAULT_WORKERS = 4;

    private const CRON_EVERY = 60;

    private const QUEUE_RESTART_AFTER = 5;

    protected function configure(): void
    {
        $this
            ->setName('serve')
            ->setDescription('Run the local development server.')
            ->addOption('host', null, InputOption::VALUE_REQUIRED, 'Host to bind to.', self::DEFAULT_HOST)
            ->addOption('port', null, InputOption::VALUE_REQUIRED, 'Port to listen on.', (string) self::DEFAULT_PORT)
            ->addOption('watch', null, InputOption::VALUE_NONE, 'Restart on PHP file changes (FrankenPHP only).')
            ->addOption(
                'worker',
                null,
                InputOption::VALUE_NONE,
                'Serve from a resident worker: the app boots once per worker, not per request (FrankenPHP only).',
            )
            ->addOption(
                'workers',
                null,
                InputOption::VALUE_REQUIRED,
                'Resident workers to start.',
                (string) self::DEFAULT_WORKERS,
            )
            ->addOption(
                'no-jobs',
                null,
                InputOption::VALUE_NONE,
                'Do not run the scheduler (cron:run every minute) and the queue worker alongside the server.',
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $host = (string) $input->getOption('host');
        $port = (int) $input->getOption('port');
        $root = rtrim(BASE_PATH, DIRECTORY_SEPARATOR);

        if (!is_dir($root . DIRECTORY_SEPARATOR . 'public')) {
            $io->error('public/ not found — run this from the project root.');

            return Command::FAILURE;
        }

        @chdir($root);

        $this->jobs = !$input->getOption('no-jobs');

        $frankenphp = $this->findFrankenphp();

        if ($frankenphp === null) {
            if ($input->getOption('worker') || $input->getOption('watch')) {
                $io->error(
                    '--worker and --watch need FrankenPHP. Install it, then point FRANKENPHP_BINARY at the binary.',
                );

                return Command::FAILURE;
            }

            return $this->serveWithBuiltIn($io, $host, $port, max(1, (int) $input->getOption('workers')));
        }

        return $this->serveWithFrankenphp(
            $io,
            $frankenphp,
            $host,
            $port,
            (bool) $input->getOption('watch'),
            (bool) $input->getOption('worker'),
            max(1, (int) $input->getOption('workers')),
        );
    }

    private function serveWithFrankenphp(
        SymfonyStyle $io,
        string $binary,
        string $host,
        int $port,
        bool $watch,
        bool $worker,
        int $workers,
    ): int {
        // Builds without the brotli encoder (Homebrew) refuse to start otherwise; PHP compresses the pages itself.
        $args = ['php-server', '--root', 'public', '--listen', $host . ':' . $port, '--no-compress'];

        if ($watch) {
            $args[] = '--watch';
        }

        if ($worker) {
            // FrankenPHP dispatches to a worker by resolved script name, so the worker
            // has to BE the front controller; index.php switches on FLUTE_WORKER.
            putenv('FLUTE_WORKER=1');
            $listen = in_array($host, ['', '0.0.0.0', '::', '[::]'], true) ? '127.0.0.1' : $host;
            $listen = str_contains($listen, ':') && !str_starts_with($listen, '[') ? '[' . $listen . ']' : $listen;
            putenv(WorkerSweep::LISTEN_ENV . '=http://' . $listen . ':' . $port);
            $args[] = '--worker';
            $args[] = 'public/index.php,' . $workers;

            $io->warning(
                'Worker mode keeps the booted app in memory between requests. Providers that read user()/request() must do it in bootRequest(), not boot() — see RequestBootableInterface.',
            );
            $io->comment($workers
            . ' workers — each boots the whole app, so raise this only if requests actually queue.');
        }

        $this->roomyOpcache();
        $io->success('Flute dev server (FrankenPHP) — http://' . $host . ':' . $port);
        $this->announceJobs($io);
        $io->comment('Press Ctrl+C to stop.');

        return $this->run_($binary, $args);
    }

    /**
     * FrankenPHP reboots every PHP thread when opcache runs out of memory, and a request still running after 6 s
     * is killed (a streamed answer dies mid-way). The stock 128 MB fills within a few pages of this codebase, so the
     * dev server brings its own limits; a value set in the default scan directory still wins, it is read later.
     * Every saved lang file compiles the whole catalogue again (about 4 MB a language pair, the old copy stays as
     * waste), so a day of translation edits needs the room.
     */
    private function roomyOpcache(): void
    {
        // Worker threads fill the shared-memory cache only partially — the multi-megabyte translation
        // catalogues and the biggest compiled views never land in it, and without a file cache every
        // worker re-parses them on every request (~35 ms for the catalogues alone, measured). Pointing
        // opcache at a file cache directory changes that: includes of compiled artifacts rehydrate the
        // stored bytecode instead (~2 ms), while everything small keeps riding the shared memory.
        $fileCache = storage_path('app/serve-opcache');

        if (!is_dir($fileCache)) {
            @mkdir($fileCache, 0o775, true);
        }

        $ini =
            "memory_limit=768M\nopcache.memory_consumption=2048\nopcache.max_accelerated_files=40000\n"
            . "opcache.interned_strings_buffer=32\n";

        if (is_dir($fileCache)) {
            $ini .= 'opcache.file_cache=' . $fileCache . "\n";
        }
        $this->writeServeIni($ini);
    }

    private function writeServeIni(string $ini = ''): void
    {
        $dir = storage_path('app/serve-ini');
        if (!is_dir($dir) && !@mkdir($dir, 0o775, true) && !is_dir($dir)) {
            return;
        }
        $ini .= IonCubePaths::iniLine(path('app/Modules')) . "\n";

        file_put_contents($dir . '/flute-serve.ini', $ini);
        putenv('PHP_INI_SCAN_DIR=' . $dir . PATH_SEPARATOR . (string) getenv('PHP_INI_SCAN_DIR'));
    }

    /**
     * Fallback when FrankenPHP is absent. Single-threaded, so sub-requests will feel slow.
     */
    private function serveWithBuiltIn(SymfonyStyle $io, string $host, int $port, int $workers): int
    {
        $this->writeServeIni();
        $io->success('Flute dev server (PHP built-in) — http://' . $host . ':' . $port);
        $this->announceJobs($io);
        $io->comment('Install FrankenPHP and set FRANKENPHP_BINARY for a faster server.');

        // A single worker deadlocks when a request waits on another request (SSE stream and its POST).
        // An explicit PHP_CLI_SERVER_WORKERS value still wins.
        if (PHP_OS_FAMILY !== 'Windows' && getenv('PHP_CLI_SERVER_WORKERS') === false) {
            putenv('PHP_CLI_SERVER_WORKERS=' . $workers);
        }

        return $this->run_(PHP_BINARY, ['-S', $host . ':' . $port, '-t', 'public', 'public/index.php']);
    }

    private function run_(string $binary, array $args): int
    {
        $command = escapeshellarg($binary);

        foreach ($args as $arg) {
            $command .= ' ' . escapeshellarg((string) $arg);
        }

        if (!$this->jobs) {
            $status = 0;
            passthru($command, $status);

            return $status === 0 ? Command::SUCCESS : Command::FAILURE;
        }

        $server = proc_open($command, [STDIN, STDOUT, STDERR], $pipes);

        if (!is_resource($server)) {
            return Command::FAILURE;
        }

        $log = BASE_PATH . 'storage' . DIRECTORY_SEPARATOR . 'logs' . DIRECTORY_SEPARATOR . 'serve-jobs.log';
        $queue = null;
        $nextQueue = 0;
        $cron = null;
        $nextCron = 0;

        // Ctrl+C reaches the whole process group; a server killed alone still takes the jobs down with it.
        while (proc_get_status($server)['running']) {
            // The worker exits on its own once the install finishes, and a fresh one boots the installed site.
            if (is_resource($queue) && !proc_get_status($queue)['running']) {
                proc_close($queue);
                $queue = null;
            }

            if ($queue === null && time() >= $nextQueue) {
                $queue = $this->spawn(['queue:work'], $log);
                $nextQueue = time() + self::QUEUE_RESTART_AFTER;
            }

            if (is_resource($cron) && !proc_get_status($cron)['running']) {
                proc_close($cron);
                $cron = null;
            }

            if (time() >= $nextCron && $cron === null) {
                $cron = $this->spawn(['cron:run'], $log);
                $nextCron = time() + self::CRON_EVERY;
            }

            sleep(1);
        }

        foreach ([$queue, $cron] as $job) {
            if (is_resource($job)) {
                proc_terminate($job);
                proc_close($job);
            }
        }

        return proc_close($server) === 0 ? Command::SUCCESS : Command::FAILURE;
    }

    /**
     * @param list<string> $args
     *
     * @return resource|null
     */
    private function spawn(array $args, string $log)
    {
        $process = proc_open(
            [PHP_BINARY, BASE_PATH . 'flute', ...$args],
            [
                ['file', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null', 'r'],
                ['file', $log, 'a'],
                ['file', $log, 'a'],
            ],
            $pipes,
        );

        return is_resource($process) ? $process : null;
    }

    private function announceJobs(SymfonyStyle $io): void
    {
        if ($this->jobs) {
            $io->comment(
                'cron:run every minute and queue:work run alongside (storage/logs/serve-jobs.log); --no-jobs turns them off.',
            );
        }
    }

    private function findFrankenphp(): ?string
    {
        $configured = getenv('FRANKENPHP_BINARY');

        if (is_string($configured) && $configured !== '' && is_file($configured)) {
            return $configured;
        }

        $name = PHP_OS_FAMILY === 'Windows' ? 'frankenphp.exe' : 'frankenphp';

        $vendored = BASE_PATH . 'tools' . DIRECTORY_SEPARATOR . 'frankenphp' . DIRECTORY_SEPARATOR . $name;

        if (is_file($vendored)) {
            return $vendored;
        }

        $paths = (string) getenv('PATH');
        $separator = PHP_OS_FAMILY === 'Windows' ? ';' : ':';

        foreach (explode($separator, $paths) as $dir) {
            if ($dir === '') {
                continue;
            }

            $candidate = rtrim($dir, '\\/') . DIRECTORY_SEPARATOR . $name;

            if (is_file($candidate)) {
                return $candidate;
            }
        }

        return null;
    }
}
