<?php

declare(strict_types = 1);

/**
 *   php tests/parallel.php unit [workers] [-- phpunit options]
 *
 * A process per file means no test can lean on what another file left behind (a helper stub, a constant).
 * Each slot carries TEST_TOKEN, which tests/Bootstrap.php turns into its own cache directory, Studio files
 * directory and (TEST_DB_PER_WORKER=1) database.
 */
$root = dirname(__DIR__);
chdir($root);

// A test that starts this script again would multiply the run without end.
if (getenv('FLUTE_PARALLEL_RUN') !== false) {
    fwrite(STDERR, "tests/parallel.php is already running above this process.\n");
    exit(1);
}

putenv('FLUTE_PARALLEL_RUN=1');

$args = array_slice($argv, 1);
$pass = [];

if (( $cut = array_search('--', $args, true) ) !== false) {
    $pass = array_slice($args, $cut + 1);
    $args = array_slice($args, 0, $cut);
}

// One report per file: every process would otherwise write the same one.
$coverageDir = getenv('TEST_COVERAGE_DIR');
$coverage = static fn(string $file): array => (
    $coverageDir === false ? [] : ['--coverage-php', $coverageDir . '/' . md5($file) . '.cov']
);

$suite = $args[0] ?? 'unit';
if ($suite === 'integration') {
    $integrationWorkers = $args[1] ?? getenv('TEST_INTEGRATION_WORKERS');

    if ($integrationWorkers === false) {
        passthru(
            escapeshellarg(PHP_BINARY)
                . ' vendor/bin/phpunit --testsuite integration --do-not-fail-on-empty-test-suite '
                . implode(' ', array_map('escapeshellarg', $pass)),
            $code,
        );
        exit($code);
    }

    $args[1] = $integrationWorkers;
    putenv('TEST_DB_PER_WORKER=1');
}

if ($suite === 'unit') {
    $args[1] ??= getenv('TEST_UNIT_WORKERS') ?: null;
}

$workers = max(1, (int) ( $args[1] ?? min(12, (int) shell_exec('getconf _NPROCESSORS_ONLN')) ));

exec(
    escapeshellarg(PHP_BINARY) . ' vendor/bin/phpunit --list-test-files --testsuite ' . escapeshellarg($suite),
    $listed,
);
$queue = [];

foreach ($listed as $line) {
    $file = ltrim(trim($line), '- ');

    if (str_ends_with($file, 'Test.php')) {
        $queue[] = $file;
    }
}

// #[Group('solo')] files write into shared trees (a fixture module under app/Modules) that every boot scans:
// they run alone, after everything else.
exec(
    escapeshellarg(PHP_BINARY) . ' vendor/bin/phpunit --list-test-files --group solo --testsuite '
        . escapeshellarg($suite),
    $soloListed,
);
$solo = [];

foreach ($soloListed as $line) {
    $file = ltrim(trim($line), '- ');

    if (str_ends_with($file, 'Test.php')) {
        $solo[] = $file;
    }
}

$queue = array_values(array_diff($queue, $solo));

if ($queue === [] && $solo === []) {
    fwrite(STDERR, "No test files in suite {$suite}.\n");
    exit(1);
}

// Slowest first, so a long file never starts last and holds the tail; an unknown file counts as slow.
@mkdir($root . '/storage/framework/phpunit', 0o775, true);
$timingFile = "{$root}/storage/framework/phpunit/timings-{$suite}.json";
$known = is_file($timingFile) ? (array) json_decode((string) file_get_contents($timingFile), true) : [];
usort($queue, static fn(string $a, string $b): int => ( $known[$b] ?? 60.0 ) <=> ( $known[$a] ?? 60.0 ));

$fork = function_exists('pcntl_fork') && getenv('TEST_NO_FORK') === false;
$loader = require $root . '/vendor/autoload.php';

$xml = ( new PHPUnit\TextUI\XmlConfiguration\Loader() )->load($root . '/phpunit.xml.dist');

// Without its own database a worker's tests fail one by one on boot, or land in a neighbour's copy.
if (getenv('TEST_DB_PER_WORKER') === '1') {
    $env = static fn(string $key, string $default): string => (string) ( getenv($key) ?: $default );
    $base = 'flute_test';

    foreach ($xml->php()->envVariables() as $variable) {
        if ($variable->name() === 'DB_DATABASE') {
            $base = (string) $variable->value();
        }
    }

    try {
        $existing = (new PDO(
            sprintf('mysql:host=%s;port=%d', $env('DB_HOST', 'db'), (int) $env('DB_PORT', '3306')),
            $env('DB_USERNAME', 'flute'),
            $env('DB_PASSWORD', ''),
            [PDO::ATTR_TIMEOUT => 3, PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        ))
            ->query('SHOW DATABASES')
            ->fetchAll(PDO::FETCH_COLUMN);
    } catch (PDOException $e) {
        fwrite(STDERR, "MySQL is unreachable ({$e->getMessage()}): set DB_HOST, DB_PORT, DB_USERNAME, DB_PASSWORD.\n");
        exit(1);
    }

    $missing = array_values(array_diff(
        array_map(static fn(int $n): string => "{$base}_{$n}", range(1, $workers)),
        $existing,
    ));

    if ($missing !== []) {
        fwrite(
            STDERR,
            "{$workers} workers need {$base}_1 … {$base}_{$workers}; missing: "
            . implode(', ', $missing)
            . ".\nCreate them: TEST_DB_WORKERS={$workers} sh tests/setup-test-db.sh && sh tests/prepare-module-dbs.sh"
            . " — or run with fewer workers.\n",
        );
        exit(1);
    }
}

// Built once here instead of in every file's process (tests/Support/SharedSourceMap.php).
$sourceMap = tempnam(sys_get_temp_dir(), 'flt-source');
PHPUnit\TextUI\Configuration\SourceMapper::saveTo($sourceMap, $xml->source());
putenv('PHPUNIT_SOURCE_MAP=' . $sourceMap);

if ($fork) {
    // vendor/bin/phpunit defines it; tests that run in a separate process find the autoloader through it.
    define('PHPUNIT_COMPOSER_INSTALL', $root . '/vendor/autoload.php');

    foreach (array_keys($loader->getClassMap()) as $class) {
        if (str_starts_with($class, 'PHPUnit\\') || str_starts_with($class, 'SebastianBergmann\\')) {
            class_exists($class);
        }
    }
}

$spawn = static function (string $file, int $slot, string $log) use ($pass, $coverage): int {
    $pid = pcntl_fork();

    if ($pid === -1) {
        fwrite(STDERR, "Cannot fork (process limit?). Run with TEST_NO_FORK=1 or fewer workers.\n");
        exit(1);
    }

    if ($pid !== 0) {
        return $pid;
    }

    foreach (['TEST_TOKEN' => (string) $slot] as $key => $value) {
        $_ENV[$key] = $_SERVER[$key] = $value;
        putenv("{$key}={$value}");
    }

    // Silent here (twelve forks share one terminal); a file that fails is run again on its own for the report.
    // Whatever happens, this process ends here: a fork that fell back into the loop below would start forking itself.
    $code = 255;

    try {
        $code = ( new PHPUnit\TextUI\Application() )->run(array_merge(
            [
                'phpunit',
                '--no-output',
                '--log-junit',
                $log,
                $file,
            ],
            $pass,
            $coverage($file),
        ));
    } finally {
        exit($code);
    }
};

$started = microtime(true);
$files = count($queue) + count($solo);
$slots = [];
$failed = [];
$tests = 0;
$skipped = 0;
$took = [];

while ($queue !== [] || $slots !== [] || $solo !== []) {
    if ($queue === [] && $slots === []) {
        $queue[] = array_shift($solo);
    }

    for ($slot = 1; $slot <= $workers && $queue !== []; $slot++) {
        if (isset($slots[$slot])) {
            continue;
        }

        $file = array_shift($queue);
        $log = tempnam(sys_get_temp_dir(), 'flt');
        $slots[$slot] = ['file' => $file, 'log' => $log, 'at' => microtime(true)];

        if ($fork) {
            $slots[$slot]['pid'] = $spawn($file, $slot, $log);

            continue;
        }

        $slots[$slot]['proc'] = proc_open(
            array_merge([PHP_BINARY, 'vendor/bin/phpunit', '--no-progress', $file], $pass, $coverage($file)),
            [1 => ['file', $log, 'w'], 2 => ['file', $log, 'a']],
            $pipes,
            $root,
            ['TEST_TOKEN' => (string) $slot] + getenv(),
        );
    }

    foreach ($slots as $slot => $run) {
        if ($fork) {
            if (pcntl_waitpid($run['pid'], $status, WNOHANG) === 0) {
                continue;
            }

            $code = pcntl_wifexited($status) ? pcntl_wexitstatus($status) : 255;
            $log = (string) file_get_contents($run['log']);
            $tests += substr_count($log, '<testcase ');
            $skipped += substr_count($log, '<skipped');
            $took[$run['file']] = microtime(true) - $run['at'];

            if ($code !== 0) {
                preg_match_all('~<(?:failure|error)\b[^>]*>(.*?)</(?:failure|error)>~s', $log, $faults);

                if ($faults[1] !== []) {
                    $log = implode("\n\n", array_map(static fn(string $fault): string => html_entity_decode(
                        $fault,
                        ENT_QUOTES | ENT_XML1,
                    ), $faults[1]));
                } else {
                    // PHPUnit's JUnit logger omits warnings and risky-test diagnostics.
                    exec(
                        'TEST_TOKEN='
                        . $slot
                        . ' '
                        . escapeshellarg(PHP_BINARY)
                        . ' vendor/bin/phpunit --no-progress '
                        . escapeshellarg($run['file'])
                        . ' '
                        . implode(' ', array_map('escapeshellarg', $pass))
                        . ' 2>&1',
                        $lines,
                        $again,
                    );
                    $log = implode("\n", $lines);

                    if ($again === 0) {
                        $log .= "\nThe original process exited {$code} without a JUnit error. The rerun passed.";
                    }

                    unset($lines);
                }
            }
        } else {
            $status = proc_get_status($run['proc']);

            if ($status['running']) {
                continue;
            }

            $code = $status['exitcode'];
            proc_close($run['proc']);
            $log = (string) file_get_contents($run['log']);
            $took[$run['file']] = microtime(true) - $run['at'];

            if (preg_match('~^(?:Tests: |OK \()(\d+)~m', $log, $m) === 1) {
                $tests += (int) $m[1];
            }

            if (preg_match('~^Tests: [^\n]*Skipped: (\d+)~m', $log, $m) === 1) {
                $skipped += (int) $m[1];
            }
        }

        @unlink($run['log']);
        unset($slots[$slot]);

        if ($code !== 0) {
            // Kept for the end: a fork made after this process has printed anything starts with
            // "headers already sent", and a test that sets session or header state fails for that alone.
            $failed[$run['file']] =
                "\n── "
                . str_replace($root . '/', '', $run['file'])
                . " (exit {$code}) ──\n"
                . preg_replace('~^PHPUnit.*?\n\n.*?\n\n~s', '', $log)
                . "\n";
        }
    }

    usleep(2000);
}

@unlink($sourceMap);

echo implode('', $failed);

printf(
    "%s: %d tests, %d skipped, %d files, %d workers, %.1f s — %s\n",
    $suite,
    $tests,
    $skipped,
    $files,
    $workers,
    microtime(true) - $started,
    $failed === [] ? 'OK' : count($failed) . ' file(s) failed',
);

foreach ($took as $file => $seconds) {
    $known[$file] = round($seconds, 3);
}

file_put_contents($timingFile, json_encode($known, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

if (getenv('TEST_SLOWEST') !== false) {
    arsort($took);

    foreach (array_slice($took, 0, (int) getenv('TEST_SLOWEST') ?: 10, true) as $file => $seconds) {
        printf("%6.2f s  %s\n", $seconds, str_replace($root . '/', '', $file));
    }

    printf("%6.2f s  all files together\n", array_sum($took));
}

exit($failed === [] ? 0 : 1);
