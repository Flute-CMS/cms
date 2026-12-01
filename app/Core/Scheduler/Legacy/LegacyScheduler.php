<?php

declare(strict_types = 1);

namespace Flute\Core\Scheduler\Legacy;

use Closure;
use Flute\Core\Scheduler\ScheduledTask;
use Flute\Core\Scheduler\TaskScheduler;
use ReflectionFunction;

/**
 * Legacy 1.x API kept so old modules boot; register new code on TaskScheduler.
 * Answers `scheduler()` and the container name `GO\Scheduler`.
 *
 * @method static clearJobs()
 * @method static resetRun()
 */
final class LegacyScheduler
{
    private bool $warned = false;

    public function __construct(
        private readonly TaskScheduler $tasks,
    ) {
    }

    public function call(callable $fn, array $args = [], ?string $id = null): LegacyJob
    {
        [$key, $label] = $id !== null ? [$id, $id] : self::fingerprint($fn);
        $fn = $fn(...);

        return new LegacyJob($this->tasks->add('legacy.' . $key, static fn() => $fn(...$args))->label($label));
    }

    /** `php flute cron:run` runs the registered tasks; nothing is left to run here. */
    public function run(mixed ...$args): array
    {
        return [];
    }

    /** Shell jobs never run in 2.0: the job takes its schedule and goes nowhere. */
    public function php(mixed ...$args): LegacyJob
    {
        $this->warn('php');

        return new LegacyJob(new ScheduledTask('legacy.ignored', static fn() => null));
    }

    public function raw(mixed ...$args): LegacyJob
    {
        $this->warn('raw');

        return new LegacyJob(new ScheduledTask('legacy.ignored', static fn() => null));
    }

    public function __call(string $name, array $args): static
    {
        $this->warn($name);

        return $this;
    }

    private function warn(string $method): void
    {
        if (!$this->warned) {
            $this->warned = true;
            logs('cron')->warning("A 1.x module called scheduler()->{$method}(), which 2.0 ignores.");
        }
    }

    /**
     * Task state is kept by name across processes, so the name must not depend on object ids.
     * Closures from one line differ by what they capture (a loop over tick names).
     *
     * @return array{string, string} name key, admin label
     */
    private static function fingerprint(callable $fn): array
    {
        if (!$fn instanceof Closure) {
            $callable = match (true) {
                is_string($fn) => $fn,
                is_array($fn) => ( is_object($fn[0]) ? $fn[0]::class : $fn[0] ) . '::' . $fn[1],
                default => get_debug_type($fn),
            };

            return [sha1($callable), $callable];
        }

        $ref = new ReflectionFunction($fn);
        $file = (string) $ref->getFileName();
        $file = defined('BASE_PATH') && str_starts_with($file, BASE_PATH) ? substr($file, strlen(BASE_PATH)) : $file;
        $site = $file . ':' . $ref->getStartLine();

        return [
            sha1($site . ':' . $ref->getEndLine() . ':' . serialize(self::shape($ref->getClosureUsedVariables()))),
            $site,
        ];
    }

    private static function shape(mixed $value): mixed
    {
        return match (true) {
            is_object($value) => $value::class,
            is_array($value) => array_map(self::shape(...), $value),
            default => $value,
        };
    }
}
