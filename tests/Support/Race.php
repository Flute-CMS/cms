<?php

declare(strict_types = 1);

namespace Flute\Tests\Support;

use RuntimeException;
use Throwable;

/**
 * Worker scripts that start their work at one moment. Each worker boots in its own process, calls
 * `Race::await($argv[1])` once it is ready, and blocks there until every worker is ready too.
 *
 * `start()` instead keeps each worker behind a gate of its own: the test lets them go in the order it
 * sets and watches each reach its point (`ended()`, a `flag()` it raised, the database) before the next.
 */
final class Race
{
    private const BOOT_SECONDS = 60;

    /** @var array<array-key, resource> */
    private array $procs = [];

    /** @var array<array-key, array<int, resource>> */
    private array $pipes = [];

    /** @var array<array-key, resource> */
    private array $gates = [];

    private function __construct(
        public readonly string $dir,
    ) {
    }

    /**
     * @param array<array-key, list<scalar>> $jobs arguments of each worker, after the gate it receives first
     * @param list<string> $php interpreter options, e.g. ['-d', 'opcache.enable_cli=0']
     * @return array<array-key, string> what each worker printed, or `no output: <stderr>`
     */
    public static function run(string $worker, array $jobs, array $php = []): array
    {
        $gate = sys_get_temp_dir() . '/flute-race-' . bin2hex(random_bytes(8));
        mkdir($gate);
        $lock = fopen($gate . '/gate', 'c');
        if ($lock === false || !flock($lock, LOCK_EX)) {
            throw new RuntimeException('The race gate cannot be locked.');
        }

        $procs = $pipes = $out = [];
        try {
            foreach ($jobs as $key => $args) {
                $proc = proc_open(
                    [PHP_BINARY, ...$php, $worker, $gate, ...array_map('strval', $args)],
                    [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                    $pipes[$key],
                );
                if ($proc === false) {
                    throw new RuntimeException("Worker {$key} did not start.");
                }
                $procs[$key] = $proc;
            }
            self::waitReady($gate, $procs, $pipes);
        } finally {
            // Children inherit this descriptor: only an explicit unlock opens the gate for them.
            flock($lock, LOCK_UN);
            fclose($lock);
            foreach ($procs as $key => $proc) {
                $out[$key] = trim((string) stream_get_contents($pipes[$key][1]))
                ?: 'no output: ' . trim((string) stream_get_contents($pipes[$key][2]));
                proc_close($proc);
            }
            array_map(unlink(...), glob($gate . '/*') ?: []);
            rmdir($gate);
        }

        return $out;
    }

    /**
     * @param array<array-key, list<scalar>> $jobs arguments of each worker, after the gate it receives first
     * @param list<string> $php interpreter options
     */
    public static function start(string $worker, array $jobs, array $php = []): self
    {
        $race = new self(sys_get_temp_dir() . '/flute-race-' . bin2hex(random_bytes(8)));
        mkdir($race->dir);
        try {
            foreach ($jobs as $key => $args) {
                $gate = $race->dir . '/gate.' . $key;
                $lock = fopen($gate, 'c');
                if ($lock === false || !flock($lock, LOCK_EX)) {
                    throw new RuntimeException("The gate of worker {$key} cannot be locked.");
                }
                $race->gates[$key] = $lock;
                $proc = proc_open(
                    [PHP_BINARY, ...$php, $worker, $gate, ...array_map('strval', $args)],
                    [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                    $race->pipes[$key],
                );
                if ($proc === false) {
                    throw new RuntimeException("Worker {$key} did not start.");
                }
                $race->procs[$key] = $proc;
            }
            self::waitReady($race->dir, $race->procs, $race->pipes);
        } catch (Throwable $e) {
            $race->finish();

            throw $e;
        }

        return $race;
    }

    public function release(int|string ...$keys): void
    {
        foreach ($keys as $key) {
            flock($this->gates[$key], LOCK_UN);
            fclose($this->gates[$key]);
            unset($this->gates[$key]);
        }
    }

    public function ended(int|string $key): bool
    {
        return !proc_get_status($this->procs[$key])['running'];
    }

    /** Waits for what the test watches for, without guessing how long it takes. */
    public function until(callable $done, string $what): void
    {
        $deadline = microtime(true) + self::BOOT_SECONDS;
        while (!$done()) {
            if (microtime(true) >= $deadline) {
                throw new RuntimeException("Waited for {$what} in vain for " . self::BOOT_SECONDS . ' s.');
            }
            usleep(2000);
        }
    }

    /**
     * Lets every worker still held go and waits for all of them.
     *
     * @return array<array-key, string> what each worker printed, or `no output: <stderr>`
     */
    public function finish(): array
    {
        $this->release(...array_keys($this->gates));
        $out = [];
        foreach ($this->procs as $key => $proc) {
            $out[$key] = trim((string) stream_get_contents($this->pipes[$key][1]))
            ?: 'no output: ' . trim((string) stream_get_contents($this->pipes[$key][2]));
            proc_close($proc);
        }
        $this->procs = [];
        array_map(unlink(...), glob($this->dir . '/*') ?: []);
        @rmdir($this->dir);

        return $out;
    }

    /** A sign one side leaves for the other, by name; a worker passes the gate it received. */
    public static function flag(string $gate, string $name): void
    {
        touch(self::home($gate) . '/flag.' . $name);
    }

    public static function flagged(string $gate, string $name): bool
    {
        clearstatcache(true, self::home($gate) . '/flag.' . $name);

        return is_file(self::home($gate) . '/flag.' . $name);
    }

    public static function await(string $gate): void
    {
        $lock = fopen(is_dir($gate) ? $gate . '/gate' : $gate, 'r');
        if ($lock === false) {
            throw new RuntimeException('The race gate is gone.');
        }
        touch(self::home($gate) . '/ready.' . getmypid());
        flock($lock, LOCK_SH);
        flock($lock, LOCK_UN);
        fclose($lock);
    }

    private static function home(string $gate): string
    {
        return is_dir($gate) ? $gate : dirname($gate);
    }

    /**
     * @param array<array-key, resource> $procs
     * @param array<array-key, array<int, resource>> $pipes
     */
    private static function waitReady(string $gate, array $procs, array $pipes): void
    {
        $deadline = microtime(true) + self::BOOT_SECONDS;
        do {
            $waiting = 0;
            foreach ($procs as $key => $proc) {
                $status = proc_get_status($proc);
                if (is_file($gate . '/ready.' . $status['pid'])) {
                    continue;
                }
                if (!$status['running']) {
                    throw new RuntimeException(
                        "Worker {$key} ended before the start: "
                            . trim((string) stream_get_contents($pipes[$key][1]))
                            . ' '
                            . trim((string) stream_get_contents($pipes[$key][2])),
                    );
                }
                $waiting++;
            }
            if ($waiting === 0) {
                return;
            }
            usleep(2000);
        } while (microtime(true) < $deadline);

        throw new RuntimeException('Workers did not get ready in ' . self::BOOT_SECONDS . ' s.');
    }
}
