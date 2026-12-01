<?php

declare(strict_types = 1);

namespace Flute\Core\ServerQuery\Transport;

use Fiber;
use WeakMap;

/**
 * Asks many servers at once: each task runs in its own fiber, and a task that waits on a socket through wait()
 * hands the turn to the others, so N silent servers cost one timeout rather than N. Outside run() wait() is a
 * plain blocking select, so the same driver code serves a single query.
 */
final class Gather
{
    /** @var WeakMap<Fiber<mixed, mixed, mixed, mixed>, true>|null */
    private static ?WeakMap $own = null;

    /**
     * @template K of array-key
     * @template V
     * @param array<K, callable(): V> $tasks
     * @param float $window seconds a task may wait, counted from its own start
     * @return array<K, V> in the order of $tasks; a task the window cut short is missing: its answer is unknown
     */
    public static function run(array $tasks, float $window): array
    {
        $own = self::$own ??= new WeakMap();
        $done = [];
        $cut = [];
        $ends = [];
        /** @var array<K, array{0: list<resource>, 1: list<resource>, 2: float, 3: Fiber<mixed, mixed, mixed, mixed>}> $waiting */
        $waiting = [];

        foreach ($tasks as $key => $task) {
            $fiber = new Fiber($task);
            $own[$fiber] = true;
            $ends[$key] = microtime(true) + $window;
            self::settle($key, $fiber, $fiber->start(), $done, $waiting);
        }

        while ($waiting !== []) {
            $read = [];
            $write = [];
            $until = INF;
            foreach ($waiting as $key => [$r, $w, $d]) {
                array_push($read, ...$r);
                array_push($write, ...$w);
                $until = min($until, $d, $ends[$key]);
            }

            [$readyRead, $readyWrite] = self::select($read, $write, $until);
            $now = microtime(true);

            foreach ($waiting as $key => [$r, $w, $d, $fiber]) {
                $gotRead = self::among($r, $readyRead);
                $gotWrite = self::among($w, $readyWrite);
                if ($gotRead === [] && $gotWrite === []) {
                    if ($d > $now && $ends[$key] > $now) {
                        continue;
                    }
                    if ($d > $now) {
                        $cut[$key] = true;
                    }
                }

                unset($waiting[$key]);
                self::settle($key, $fiber, $fiber->resume([$gotRead, $gotWrite]), $done, $waiting);
            }
        }

        $ordered = [];
        foreach (array_keys($tasks) as $key) {
            if (!isset($cut[$key])) {
                $ordered[$key] = $done[$key];
            }
        }

        return $ordered;
    }

    /**
     * @param list<resource> $read
     * @param list<resource> $write
     * @return array{0: list<resource>, 1: list<resource>} the streams that became ready; both empty at the deadline
     */
    public static function wait(array $read, array $write, float $deadline): array
    {
        $fiber = Fiber::getCurrent();
        if ($fiber !== null && self::$own !== null && isset(self::$own[$fiber])) {
            /** @var array{0: list<resource>, 1: list<resource>} */
            return Fiber::suspend([$read, $write, $deadline]);
        }

        return self::select($read, $write, $deadline);
    }

    /**
     * @param list<resource> $read
     * @param list<resource> $write
     * @return array{0: list<resource>, 1: list<resource>}
     */
    private static function select(array $read, array $write, float $deadline): array
    {
        $left = max(0.0, $deadline - microtime(true));
        $r = $read !== [] ? $read : null;
        $w = $write !== [] ? $write : null;
        $e = null;

        $ready = @stream_select($r, $w, $e, (int) $left, (int) ( fmod($left, 1) * 1_000_000 ));

        if ($ready === false || $ready === 0) {
            return [[], []];
        }

        return [array_values($r ?? []), array_values($w ?? [])];
    }

    /**
     * @template K of array-key
     * @param K $key
     * @param Fiber<mixed, mixed, mixed, mixed> $fiber
     * @param array<K, mixed> $done
     * @param array<K, array{0: list<resource>, 1: list<resource>, 2: float, 3: Fiber<mixed, mixed, mixed, mixed>}> $waiting
     */
    private static function settle(int|string $key, Fiber $fiber, mixed $suspended, array &$done, array &$waiting): void
    {
        if ($fiber->isTerminated()) {
            $done[$key] = $fiber->getReturn();

            return;
        }

        /** @var array{0: list<resource>, 1: list<resource>, 2: float} $suspended */
        $waiting[$key] = [$suspended[0], $suspended[1], $suspended[2], $fiber];
    }

    /**
     * @param list<resource> $mine
     * @param list<resource> $ready
     * @return list<resource>
     */
    private static function among(array $mine, array $ready): array
    {
        return array_values(array_filter($mine, static fn($stream): bool => in_array($stream, $ready, true)));
    }
}
