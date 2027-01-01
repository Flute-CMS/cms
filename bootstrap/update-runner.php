<?php

declare(strict_types = 1);

/*
 * Runs an engine update in short journaled steps. Loaded before the autoloader from the copy the update staged
 * (storage/app/update/runner-<id>/), never from bootstrap/, which the update renames. Uses no app class, no
 * autoload and requires nothing but update-switch.php beside it. The journal format is the contract with the
 * code that started the update: read every key with a default.
 */

if (!class_exists('FluteUpdateRunner', false)) {
    final class FluteUpdateRunner
    {
        public const JOURNAL = 'storage/app/update/journal.json';

        public const FORMAT = 1;

        public const APPLYING = ['switch', 'migrate', 'verify', 'finish', 'rollback'];

        /** Phases during which the site answers with the maintenance page; `stuck` keeps it until a retried rollback goes through. */
        public const HOLDING = ['switch', 'migrate', 'verify', 'finish', 'rollback', 'stuck'];

        public const TERMINAL = ['done', 'failed', 'stuck'];

        public const STEPS = [
            'update' => [
                'prepare' => ['check', 'fetch', 'verify', 'extract', 'hashes', 'modified', 'runner'],
                'backup' => ['dump'],
                'switch' => ['drain', 'dump', 'dirs', 'files', 'trees', 'data', 'seed', 'opcache'],
                'migrate' => ['config', 'site_copies', 'migrations'],
                'verify' => ['smoke'],
                'finish' => ['finish'],
            ],
            'restore' => [
                'switch' => ['drain', 'dirs', 'files', 'trees', 'data', 'opcache'],
                'verify' => ['smoke'],
                'finish' => ['finish'],
            ],
        ];

        public const ROLLBACK = ['migrations', 'dirs', 'files', 'trees', 'data', 'opcache', 'close'];

        /** Steps done by this file and update-switch.php; every other step needs the application. */
        public const RUNNER_STEPS = [
            'switch' => ['drain', 'dirs', 'files', 'trees', 'data', 'seed', 'opcache'],
            'rollback' => ['dirs', 'files', 'trees', 'data', 'opcache', 'close'],
        ];

        /** A process holding application classes must not rename the code under them. */
        private const RENAMES = ['switch' => ['dirs', 'data'], 'rollback' => ['dirs', 'data']];

        public const STALE_HEARTBEAT = 60;

        public const MAINTENANCE_LIMIT = 600;

        public const ROLLBACK_LIMIT = 600;

        public const MAX_ATTEMPTS = 3;

        public const STEP_BUDGET = 8.0;

        /** How long a console process leaves the opcache step to a web request, which alone can reset the site's opcache. */
        private const OPCACHE_WAIT = 60;

        /** How often a stuck rollback is tried again: its cause (file permissions, disk space) is fixed outside the site. */
        private const STUCK_RETRY = 300;

        private const LOG_LINES = 50;

        /** @var resource|string|null flock handle, or the lock directory when flock is unsupported */
        private static $lock = null;

        private static ?string $holder = null;

        /** @var array{base: string, phase: string, step: string}|null the step this process started and did not finish */
        private static ?array $running = null;

        private static bool $shutdownHooked = false;

        private static bool $console = false;

        public static function read(string $base): ?array
        {
            $raw = @file_get_contents(self::file($base));
            if (!is_string($raw) || $raw === '') {
                return null;
            }

            $journal = json_decode($raw, true);
            if (!is_array($journal)) {
                return null;
            }

            if (( $journal['format'] ?? null ) !== self::FORMAT) {
                return ['format' => $journal['format'] ?? null, 'phase' => 'unknown'];
            }

            return $journal;
        }

        public static function write(string $base, array $journal): void
        {
            $journal['format'] = self::FORMAT;
            $journal['heartbeat_at'] = time();
            if (isset($journal['log']) && is_array($journal['log'])) {
                $journal['log'] = array_slice(array_values($journal['log']), -self::LOG_LINES);
            }

            $file = self::file($base);
            if (!is_dir(dirname($file))) {
                @mkdir(dirname($file), 0o775, true);
            }

            $json = json_encode($journal, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            $tmp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
            $handle = $json === false ? false : @fopen($tmp, 'wb');
            if ($handle === false) {
                throw new RuntimeException('journal_write_failed: the update journal cannot be written');
            }

            $written = fwrite($handle, (string) $json) === strlen((string) $json) && fflush($handle);
            if (function_exists('fsync')) {
                @fsync($handle);
            }
            fclose($handle);

            if (!$written || !@rename($tmp, $file)) {
                @unlink($tmp);

                throw new RuntimeException('journal_write_failed: the update journal cannot be written');
            }

            if (is_string(self::$lock)) {
                @touch(self::$lock . '/holder');
            }
        }

        public static function isApplying(string $base): bool
        {
            return self::holds(self::read($base));
        }

        public static function holds(?array $journal): bool
        {
            return $journal !== null && in_array($journal['phase'] ?? null, self::HOLDING, true);
        }

        public static function acquire(string $base): bool
        {
            if (self::$lock !== null) {
                return true;
            }

            $dir = dirname(self::file($base));
            if (!is_dir($dir)) {
                @mkdir($dir, 0o775, true);
            }

            $handle = @fopen($dir . '/journal.lock', 'c');
            if ($handle !== false) {
                $wouldBlock = 0;
                if (@flock($handle, LOCK_EX | LOCK_NB, $wouldBlock)) {
                    self::$lock = $handle;

                    return true;
                }
                fclose($handle);
                if ($wouldBlock === 1) {
                    return false;
                }
            }

            // Filesystems without flock: an exclusive mkdir, broken only once its holder stops beating.
            $lockDir = $dir . '/journal.lock.d';
            if (!@mkdir($lockDir)) {
                $beat = @filemtime($lockDir . '/holder');
                if ($beat !== false && time() - $beat <= self::STALE_HEARTBEAT) {
                    return false;
                }
                @unlink($lockDir . '/holder');
                @rmdir($lockDir);
                if (!@mkdir($lockDir)) {
                    return false;
                }
            }
            @file_put_contents($lockDir . '/holder', self::holder());
            self::$lock = $lockDir;

            return true;
        }

        public static function release(string $base): void
        {
            if (is_string(self::$lock)) {
                @unlink(self::$lock . '/holder');
                @rmdir(self::$lock);
            } elseif (self::$lock !== null) {
                flock(self::$lock, LOCK_UN);
                fclose(self::$lock);
            }
            self::$lock = null;
        }

        /**
         * Runs steps until the budget is spent or the next step must run in another process.
         *
         * @param null|callable(string, string, array): array $appSteps steps that need the application
         * @param null|callable(string, string, array, float): array $runnerSteps defaults to FluteUpdateSwitch
         */
        public static function tick(
            string $base,
            float $budget = self::STEP_BUDGET,
            ?callable $appSteps = null,
            ?callable $runnerSteps = null,
        ): array {
            $base = self::base($base);
            $deadline = microtime(true) + $budget;
            $appLoadedBefore = class_exists('Flute\\Core\\App', false);
            $ownsLock = self::$lock === null;
            if (!self::acquire($base)) {
                return self::read($base) ?? [];
            }

            try {
                while (true) {
                    $journal = self::read($base);
                    if ($journal === null || !self::isActive($journal)) {
                        return $journal ?? [];
                    }

                    $phase = (string) $journal['phase'];
                    $step = (string) ( $journal['step'] ?? '' );
                    $applying = in_array($phase, self::APPLYING, true);

                    if ($applying && $appLoadedBefore) {
                        return $journal;
                    }

                    $timedOut = self::timeout($journal);
                    if ($timedOut !== null) {
                        self::write($base, $timedOut);

                        continue;
                    }

                    if (!empty($journal['holder'])) {
                        if (time() - (int) ( $journal['heartbeat_at'] ?? 0 ) <= self::STALE_HEARTBEAT) {
                            return $journal;
                        }
                        $journal['holder'] = null;
                    }

                    if (self::isRename($phase, $step) && class_exists('Flute\\Core\\App', false)) {
                        return $journal;
                    }

                    if (
                        $applying
                        && !self::isRunnerStep($phase, $step)
                        && (int) ( $journal['not_before'] ?? 0 ) > time()
                    ) {
                        return $journal;
                    }

                    if (self::leavesOpcacheToWeb($journal, $step)) {
                        return $journal;
                    }

                    if ($phase === 'rollback' && $step === 'migrations' && ( $journal['migrations_applied'] ?? [] ) === []) {
                        self::write($base, self::advance($journal));

                        continue;
                    }

                    $journal['attempt'] = (int) ( $journal['attempt'] ?? 0 ) + 1;
                    if ($journal['attempt'] > self::MAX_ATTEMPTS) {
                        self::write($base, self::failStep($base, $journal, 'attempts', 'The step did not finish after '
                            . self::MAX_ATTEMPTS . ' attempts.'));

                        continue;
                    }

                    $journal['holder'] = self::holder();
                    self::write($base, $journal);
                    self::$running = ['base' => $base, 'phase' => $phase, 'step' => $step];
                    self::hookShutdown();

                    try {
                        $result = self::isRunnerStep($phase, $step)
                            ? self::runRunnerStep($base, $journal, $deadline, $runnerSteps)
                            : self::runAppStep($base, $journal, $appSteps);
                    } catch (Throwable $e) {
                        self::$running = null;
                        [$code, $message] = self::errorOf($e);
                        if ($code === 'stale_code' && $journal['attempt'] < self::MAX_ATTEMPTS && self::resetOpcache()) {
                            $journal['holder'] = null;
                            $journal = self::log($journal, 'opcache_reset_again', $message);
                            self::write($base, $journal);

                            return $journal;
                        }
                        self::write($base, self::failStep($base, $journal, $code, $message));

                        continue;
                    }

                    self::fault($phase, $step);
                    self::$running = null;

                    $again = $result['next'] ?? null;
                    unset($result['next']);
                    $result['holder'] = null;

                    if ($again === 'more' || $again === 'wait') {
                        $result['attempt'] = 0;
                        self::write($base, $result);
                        if ($again === 'wait') {
                            return $result;
                        }
                    } elseif (in_array($result['phase'] ?? null, self::TERMINAL, true)) {
                        // A step may end the update itself, keeping what it found (preflight issues).
                        if ($result['phase'] === 'failed') {
                            self::discardStage($base, $result);
                        }
                        self::write($base, $result);

                        return $result;
                    } else {
                        $next = self::advance($result);
                        if ($next['phase'] === 'failed') {
                            self::discardStage($base, $next);
                        }
                        self::write($base, $next);
                        if (self::endsProcessTurn($phase, $next)) {
                            return $next;
                        }
                    }

                    if (microtime(true) >= $deadline) {
                        return self::read($base) ?? [];
                    }
                }
            } finally {
                if ($ownsLock) {
                    self::release($base);
                }
            }
        }

        /** Next step of the journal, phase boundaries and skipped steps included; `done` after the last. */
        public static function advance(array $journal): array
        {
            $journal['step_since'] = time();
            $journal['attempt'] = 0;
            $journal['holder'] = null;
            $phase = (string) $journal['phase'];
            $step = (string) ( $journal['step'] ?? '' );

            if ($phase === 'rollback') {
                $index = array_search($step, self::ROLLBACK, true);
                $journal['step'] = self::ROLLBACK[$index === false ? 0 : $index + 1] ?? null;
                if ($journal['step'] === null) {
                    $journal['phase'] = 'failed';
                }

                return $journal;
            }

            $plan = self::STEPS[$journal['mode'] ?? 'update'] ?? self::STEPS['update'];
            $flat = [];
            foreach ($plan as $planPhase => $steps) {
                foreach ($steps as $planStep) {
                    $flat[] = [$planPhase, $planStep];
                }
            }

            $position = array_search([$phase, $step], $flat, true);
            for ($i = $position === false ? 0 : $position + 1; isset($flat[$i]); $i++) {
                [$nextPhase, $nextStep] = $flat[$i];
                if (self::skips($journal, $nextPhase, $nextStep)) {
                    continue;
                }
                if ($nextPhase === 'switch' && $phase !== 'switch') {
                    $journal['maintenance_since'] = time();
                }
                $journal['phase'] = $nextPhase;
                $journal['step'] = $nextStep;

                return $journal;
            }

            $journal['phase'] = 'done';
            $journal['step'] = null;

            return $journal;
        }

        /** What the progress page shows: no token, paths or cursors. `eta` in seconds, from the steps done so far. */
        public static function status(array $journal): array
        {
            $flat = [];
            foreach (self::STEPS[$journal['mode'] ?? 'update'] ?? self::STEPS['update'] as $phase => $steps) {
                foreach ($steps as $step) {
                    if (!self::skips($journal, $phase, $step)) {
                        $flat[] = [$phase, $step];
                    }
                }
            }

            $total = count($flat);
            $position = array_search([$journal['phase'] ?? null, $journal['step'] ?? null], $flat, true);
            $done = ( $journal['phase'] ?? null ) === 'done' ? $total : ( $position === false ? null : $position );
            // Measured up to the start of the running step: a long one (drain) would otherwise push the estimate up.
            $elapsed = (int) ( $journal['step_since'] ?? time() ) - (int) ( $journal['started_at'] ?? time() );

            return [
                'mode' => $journal['mode'] ?? 'update',
                'from' => $journal['from'] ?? null,
                'to' => $journal['to'] ?? null,
                'phase' => $journal['phase'] ?? null,
                'step' => $journal['step'] ?? null,
                'attempt' => (int) ( $journal['attempt'] ?? 0 ),
                'started_at' => $journal['started_at'] ?? null,
                'heartbeat_at' => $journal['heartbeat_at'] ?? null,
                'error' => $journal['error'] ?? null,
                'preflight' => $journal['preflight'] ?? [],
                'log' => array_values(is_array($journal['log'] ?? null) ? $journal['log'] : []),
                'done' => $done,
                'total' => $total,
                'eta' => $done !== null && $done > 0 && $done < $total ? (int) ceil($elapsed / $done * ( $total - $done )) : null,
            ];
        }

        public static function log(array $journal, string $code, string $message = ''): array
        {
            $journal['log'] = is_array($journal['log'] ?? null) ? $journal['log'] : [];
            $journal['log'][] = [
                'at' => time(),
                'phase' => $journal['phase'] ?? null,
                'step' => $journal['step'] ?? null,
                'code' => $code,
                'message' => $message,
            ];

            return $journal;
        }

        public static function answerMaintenance(?string $base = null, bool $stuck = false): void
        {
            $page = $base === null ? false : @file_get_contents(self::base($base) . 'public/maintenance.html');
            $body = is_string($page) && $page !== '' ? $page : 'The site is being updated. Try again in a minute.';

            if (!headers_sent()) {
                http_response_code(503);
                header('Retry-After: ' . ( $stuck ? '300' : '5' ));
                header('Cache-Control: no-store');
                header('X-Flute-Update: ' . ( $stuck ? 'stuck' : 'applying' ));
                header('Content-Type: ' . ( is_string($page) && $page !== '' ? 'text/html' : 'text/plain' ) . '; charset=utf-8');
                header('Content-Length: ' . strlen($body));
            }

            if (( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) !== 'HEAD') {
                echo $body;
            }
        }

        /** True when it answered the request; the caller exits. The step runs after the answer is out. */
        public static function enterHttp(string $base): bool
        {
            $journal = self::read($base);
            if (!self::holds($journal)) {
                return false;
            }

            self::answerMaintenance($base, $journal['phase'] === 'stuck');
            self::finishResponse();

            if ($journal['phase'] !== 'stuck' || self::retryWhenDue($base, $journal)) {
                ignore_user_abort(true);
                self::tick($base);
            }

            return true;
        }

        /**
         * A worker booted during the update serves the maintenance page from its own loop and steps between
         * requests; FrankenPHP boots a fresh one once the loop ends.
         */
        public static function enterWorker(string $base): void
        {
            $answer = static function () use ($base): void {
                $journal = self::read($base);
                if (!self::holds($journal) && in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)) {
                    self::sendToFreshWorker();

                    return;
                }
                self::answerMaintenance($base, ( $journal['phase'] ?? null ) === 'stuck');
            };

            while (\frankenphp_handle_request($answer)) {
                $journal = self::read($base);
                if (!self::holds($journal)) {
                    break;
                }
                if ($journal['phase'] !== 'stuck' || self::retryWhenDue($base, $journal)) {
                    self::tick($base);
                }
                if (!self::isApplying($base) || class_exists('Flute\\Core\\App', false)) {
                    break;
                }
            }
        }

        /**
         * The update ended while this worker waited for a request: the same address again reaches a worker that
         * boots the new code, where the maintenance page would be stale.
         */
        private static function sendToFreshWorker(): void
        {
            $uri = (string) ( $_SERVER['REQUEST_URI'] ?? '/' );
            if (!str_starts_with($uri, '/') || str_starts_with($uri, '//') || str_starts_with($uri, '/\\')) {
                $uri = '/';
            }
            http_response_code(307);
            header('Location: ' . $uri);
            header('Cache-Control: no-store');
        }

        /** Null lets the command run; otherwise the exit code. Only the commands that drive the update run. */
        public static function enterCli(string $base, array $argv, ?callable $appSteps = null): ?int
        {
            $journal = self::read($base);
            if (!self::holds($journal)) {
                return null;
            }

            $command = (string) ( $argv[1] ?? '' );
            if (!in_array($command, ['update:core', 'cron:run'], true)) {
                fwrite(STDERR, 'An engine update is being applied (' . $journal['phase'] . '). Run `php flute update:core`'
                    . " to drive it, then try again.\n");

                return 75;
            }

            if ($journal['phase'] === 'stuck') {
                $retried = in_array('--retry-rollback', $argv, true)
                    ? self::retryRollback($base)
                    : $command === 'cron:run' && self::retryWhenDue($base, $journal);
                if (!$retried) {
                    fwrite(STDERR, self::stuckHelp($journal));

                    return 2;
                }
            }

            self::$console = true;
            $until = microtime(true) + 25;
            $seen = '';
            while (microtime(true) < $until) {
                $journal = self::tick($base, self::STEP_BUDGET, $appSteps);
                $at = ( $journal['phase'] ?? '' ) . ':' . ( $journal['step'] ?? '' );
                if ($at !== $seen && $command === 'update:core') {
                    fwrite(STDOUT, $at . "\n");
                    $seen = $at;
                }
                if (!self::holds($journal) || class_exists('Flute\\Core\\App', false)) {
                    break;
                }
                usleep(250_000);
            }

            return 0;
        }

        public static function stuckHelp(array $journal): string
        {
            $error = is_array($journal['rollback_error'] ?? null) ? $journal['rollback_error'] : (array) ( $journal['error'] ?? [] );

            return 'The engine update could not be rolled back (' . ( $error['code'] ?? 'unknown' ) . ': '
                . ( $error['message'] ?? '' ) . '). The site stays in maintenance. Fix the cause (file permissions,'
                . " disk space): the site retries on its own, `php flute update:core --retry-rollback` retries now.\n";
        }

        /** Sends a stuck update back into its rollback, from the step that failed: rollback steps are safe to repeat. */
        public static function retryRollback(string $base): bool
        {
            $ownsLock = self::$lock === null;
            if (!self::acquire($base)) {
                return false;
            }

            try {
                $journal = self::read($base);
                if ($journal === null || ( $journal['phase'] ?? null ) !== 'stuck') {
                    return false;
                }
                $journal = self::log($journal, 'rollback_retried', 'The rollback is retried.');
                $journal['phase'] = 'rollback';
                $journal['attempt'] = 0;
                $journal['holder'] = null;
                $journal['rollback_since'] = time();
                unset($journal['rollback_error']);
                self::write($base, $journal);

                return true;
            } finally {
                if ($ownsLock) {
                    self::release($base);
                }
            }
        }

        private static function retryWhenDue(string $base, array $journal): bool
        {
            return time() - (int) ( $journal['heartbeat_at'] ?? 0 ) >= self::STUCK_RETRY && self::retryRollback($base);
        }

        public static function removeTree(string $path): void
        {
            if (is_link($path) || is_file($path)) {
                @unlink($path);

                return;
            }
            if (!is_dir($path)) {
                return;
            }
            foreach (scandir($path) ?: [] as $entry) {
                if ($entry !== '.' && $entry !== '..') {
                    self::removeTree($path . '/' . $entry);
                }
            }
            @rmdir($path);
        }

        public static function base(string $base): string
        {
            return rtrim(str_replace('\\', '/', $base), '/') . '/';
        }

        private static function file(string $base): string
        {
            return self::base($base) . self::JOURNAL;
        }

        private static function holder(): string
        {
            return self::$holder ??= ( getmypid() ?: 0 ) . '-' . bin2hex(random_bytes(4));
        }

        private static function isActive(array $journal): bool
        {
            $phase = $journal['phase'] ?? null;

            return is_string($phase) && in_array($phase, ['prepare', 'backup', ...self::APPLYING], true);
        }

        private static function isRunnerStep(string $phase, string $step): bool
        {
            return in_array($step, self::RUNNER_STEPS[$phase] ?? [], true);
        }

        private static function isRename(string $phase, string $step): bool
        {
            return in_array($step, self::RENAMES[$phase] ?? [], true);
        }

        private static function skips(array $journal, string $phase, string $step): bool
        {
            $fromCli = ( $journal['from_cli'] ?? false ) === true;

            return (
                $phase === 'backup' && ( !$fromCli || ( $journal['skip_dump'] ?? false ) === true )
                || $phase === 'switch' && $step === 'dump' && ( $fromCli || ( $journal['skip_dump'] ?? false ) === true )
            );
        }

        /** opcache_reset() takes effect in the next request, and verify must load the new code from scratch. */
        private static function endsProcessTurn(string $finished, array $next): bool
        {
            $phase = $next['phase'] ?? null;

            return $phase !== $finished && in_array($finished, ['switch', 'migrate'], true);
        }

        /** PHP-FPM keeps its own opcache: reset from cron, it would go on running the old code. */
        private static function leavesOpcacheToWeb(array $journal, string $step): bool
        {
            return (
                self::$console
                && $step === 'opcache'
                && ( $journal['from_cli'] ?? false ) !== true
                && ( time() - (int) ( $journal['step_since'] ?? 0 ) ) < self::OPCACHE_WAIT
            );
        }

        private static function resetOpcache(): bool
        {
            self::loadSwitch();

            return FluteUpdateSwitch::resetOpcache();
        }

        private static function loadSwitch(): void
        {
            if (class_exists('FluteUpdateSwitch', false)) {
                return;
            }
            if (!is_file(__DIR__ . '/update-switch.php')) {
                throw new RuntimeException('runner_missing: update-switch.php is not beside the runner');
            }
            require_once __DIR__ . '/update-switch.php';
        }

        private static function timeout(array $journal): ?array
        {
            $phase = $journal['phase'];
            if (in_array($phase, ['switch', 'migrate', 'verify'], true)) {
                $since = (int) ( $journal['maintenance_since'] ?? 0 );
                if ($since > 0 && time() - $since > self::MAINTENANCE_LIMIT) {
                    return self::startRollback($journal, 'maintenance_timeout', 'Maintenance lasted longer than '
                        . self::MAINTENANCE_LIMIT . ' s.');
                }
            }

            if ($phase === 'rollback') {
                $since = (int) ( $journal['rollback_since'] ?? 0 );
                if ($since > 0 && time() - $since > self::ROLLBACK_LIMIT) {
                    $journal = self::log($journal, 'rollback_timeout', 'The rollback lasted longer than '
                        . self::ROLLBACK_LIMIT . ' s.');
                    $journal['phase'] = 'stuck';
                    $journal['holder'] = null;
                    $journal['error'] = ['code' => 'rollback_timeout', 'message' => 'The rollback did not finish in time.'];

                    return $journal;
                }
            }

            return null;
        }

        private static function failStep(string $base, array $journal, string $code, string $message): array
        {
            $journal['holder'] = null;
            $phase = $journal['phase'];
            $step = (string) ( $journal['step'] ?? '' );
            $journal = self::log($journal, $code, $message);

            if (in_array($phase, ['prepare', 'backup'], true)) {
                $journal['phase'] = 'failed';
                $journal['error'] = ['code' => $code, 'message' => $message];
                self::discardStage($base, $journal);

                return $journal;
            }

            if ($phase !== 'rollback') {
                return self::startRollback($journal, $code, $message);
            }

            if (!self::isRunnerStep($phase, $step)) {
                $journal = self::log($journal, 'schema_left_expanded', 'The migrations of this update stay applied.');

                return self::advance($journal);
            }

            $journal['phase'] = 'stuck';
            $journal['rollback_error'] = ['code' => $code, 'message' => $message];

            return $journal;
        }

        private static function startRollback(array $journal, string $code, string $message): array
        {
            $journal['error'] = ['code' => $code, 'message' => $message, 'phase' => $journal['phase'], 'step' => $journal['step'] ?? null];
            $journal['phase'] = 'rollback';
            $journal['step'] = self::ROLLBACK[0];
            $journal['attempt'] = 0;
            $journal['holder'] = null;
            $journal['rollback_since'] = time();
            $journal['step_since'] = time();

            return $journal;
        }

        private static function discardStage(string $base, array $journal): void
        {
            $id = (string) ( $journal['id'] ?? '' );
            if (preg_match('/^[A-Za-z0-9-]+$/', $id) !== 1) {
                return;
            }
            self::removeTree(self::base($base) . 'storage/app/update/stage/' . $id);
            self::removeTree(self::base($base) . 'storage/app/update/' . $id);
            self::removeTree(self::base($base) . 'storage/app/update/runner-' . $id);
        }

        /** @return array{string, string} */
        private static function errorOf(Throwable $e): array
        {
            if (preg_match('/^([a-z][a-z0-9_]*):\s*(.*)$/s', $e->getMessage(), $match) === 1) {
                return [$match[1], $match[2]];
            }

            return ['step_failed', $e::class . ': ' . $e->getMessage()];
        }

        private static function runRunnerStep(string $base, array $journal, float $deadline, ?callable $runnerSteps): array
        {
            $phase = (string) $journal['phase'];
            $step = (string) $journal['step'];

            if ($runnerSteps !== null) {
                return $runnerSteps($phase, $step, $journal, $deadline);
            }

            if ($phase === 'rollback' && $step === 'close') {
                return self::close($base, $journal);
            }

            self::loadSwitch();

            $switch = 'FluteUpdateSwitch';
            $method = $phase === 'rollback' && $step !== 'opcache' ? 'undo' . ucfirst($step) : $step;

            return $switch::$method($base, $journal, $deadline);
        }

        private static function runAppStep(string $base, array $journal, ?callable $appSteps): array
        {
            $appSteps ??= static function (string $phase, string $step, array $journal) use ($base): array {
                $bootstrap = $base . 'bootstrap/app.php';
                if (!is_file($bootstrap)) {
                    throw new RuntimeException('app_missing: bootstrap/app.php is not there');
                }
                if (!defined('BASE_PATH')) {
                    define('BASE_PATH', $base);
                }
                if (!defined('FLUTE_START')) {
                    define('FLUTE_START', microtime(true));
                }
                require_once $bootstrap;

                $steps = 'Flute\\Core\\Update\\Runner\\AppSteps';

                return $steps::run($phase, $step, $journal);
            };

            return $appSteps((string) $journal['phase'], (string) $journal['step'], $journal);
        }

        private static function close(string $base, array $journal): array
        {
            $generation = self::generationFile($base);
            @file_put_contents($generation, (string) hrtime(true), LOCK_EX);
            foreach (['storage/app/views', 'storage/app/translations', 'storage/app/di', 'storage/app/compiled'] as $cache) {
                self::removeTree(self::base($base) . $cache);
            }

            return self::log($journal, 'rolled_back', 'The site runs the version it ran before the update.');
        }

        /** Mirrors WorkerRuntime::generationFile(), which this file cannot load. */
        public static function generationFile(string $base): string
        {
            $own = (string) getenv('WORKER_GENERATION_FILE');
            $base = self::base($base);

            if ($own === '') {
                return $base . 'storage/app/worker_generation';
            }

            return str_starts_with($own, '/') || preg_match('~^[A-Za-z]:[\\\\/]~', $own) === 1
                ? $own
                : $base . ltrim($own, '/');
        }

        private static function fault(string $phase, string $step): void
        {
            if (getenv('FLUTE_UPDATE_LAB') === '1' && getenv('FLUTE_UPDATE_FAULT') === $phase . ':' . $step) {
                exit(70);
            }
        }

        private static function hookShutdown(): void
        {
            if (self::$shutdownHooked) {
                return;
            }
            self::$shutdownHooked = true;

            // A fatal error or a time limit ends the step without its catch: record it, so the retry need not wait
            // for the heartbeat to go stale.
            register_shutdown_function(static function (): void {
                $running = self::$running;
                if ($running === null) {
                    return;
                }
                $journal = self::read($running['base']);
                if (
                    $journal === null
                    || ( $journal['holder'] ?? null ) !== self::holder()
                    || $journal['phase'] !== $running['phase']
                    || ( $journal['step'] ?? null ) !== $running['step']
                ) {
                    return;
                }
                $error = error_get_last();
                // A warning silenced earlier in the step is still the last error after a plain exit.
                $fatal = is_array($error) && ( $error['type'] & ( E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR ) ) !== 0;
                $journal['holder'] = null;
                $journal['error'] = [
                    'code' => 'step_died',
                    'message' => $fatal ? $error['message'] . ' in ' . $error['file'] . ':' . $error['line'] : 'The process ended in the step.',
                ];
                try {
                    self::write($running['base'], self::log($journal, 'step_died', $journal['error']['message']));
                } catch (Throwable) {
                    // The journal keeps the holder: the retry waits for the heartbeat to go stale instead.
                }
            });
        }

        private static function finishResponse(): void
        {
            if (function_exists('fastcgi_finish_request')) {
                fastcgi_finish_request();

                return;
            }
            if (function_exists('litespeed_finish_request')) {
                litespeed_finish_request();

                return;
            }
            if (!headers_sent()) {
                header('Connection: close');
            }
            while (ob_get_level() > 0) {
                ob_end_flush();
            }
            flush();
        }
    }
}
