<?php

declare(strict_types = 1);

namespace Flute\Core\Support\Concerns;

use Closure;
use Throwable;

/**
 * For a registry: an entry registered by class name or closure is built when the registry is first read,
 * and every entry is admitted in the order it was registered.
 */
trait DefersRegistration
{
    /** @var list<object|string> */
    private array $deferred = [];

    /**
     * @param object|class-string $entry
     * @param Closure $admit checks the built entry and stores it
     */
    private function defer(object|string $entry, Closure $admit): void
    {
        // A worker must build them at boot: built later, they would keep one visitor's services for the next.
        $now =
            defined('FLUTE_WORKER') && FLUTE_WORKER
            || $this->deferred === [] && is_object($entry) && !$entry instanceof Closure;

        if ($now) {
            $admit($this->built($entry));

            return;
        }

        $this->deferred[] = $entry;
    }

    private function settle(Closure $admit): void
    {
        while ($this->deferred !== []) {
            $entry = array_shift($this->deferred);

            try {
                $admit($this->built($entry));
            } catch (Throwable $e) {
                if (function_exists('logs')) {
                    $name = is_string($entry) ? $entry : $entry::class;
                    logs()->error("{$name} was not registered in " . self::class . ': ' . $e->getMessage());
                }
            }
        }
    }

    private function built(object|string $entry): mixed
    {
        return match (true) {
            is_string($entry) => app($entry),
            $entry instanceof Closure => $entry(),
            default => $entry,
        };
    }
}
