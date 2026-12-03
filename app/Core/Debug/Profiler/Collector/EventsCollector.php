<?php

declare(strict_types = 1);

namespace Flute\Core\Debug\Profiler\Collector;

use Flute\Core\Debug\Profiler\Contracts\AbstractDataCollector;
use Symfony\Component\EventDispatcher\EventDispatcherInterface as SymfonyEventDispatcher;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Events and listeners panel: the registered listener map in priority order, with lazy wrappers resolved to their real class.
 * No TraceableEventDispatcher here: calls are not traced, so the map shows every registered listener with traced=false.
 */
final class EventsCollector extends AbstractDataCollector
{
    public function collect(Request $request, Response $response): void
    {
        $events = [];
        $listenerCount = 0;

        try {
            $dispatcher = function_exists('events') ? events() : null;
        } catch (\Throwable) {
            $dispatcher = null;
        }

        if ($dispatcher instanceof SymfonyEventDispatcher) {
            foreach ($dispatcher->getListeners() as $eventName => $callables) {
                $rows = [];
                foreach ((array) $callables as $callable) {
                    $priority = 0;
                    try {
                        // ponytail: getListenerPriority is O(n) per listener inside
                        $priority = (int) ( $dispatcher->getListenerPriority($eventName, $callable) ?? 0 );
                    } catch (\Throwable) {
                        // @mago-expect lint:no-empty-catch-clause — a profiler collector must never throw into the kernel.
                    }
                    $rows[] = ['label' => $this->describe($callable), 'priority' => $priority];
                    $listenerCount++;
                }
                usort($rows, static fn(array $a, array $b): int => $b['priority'] <=> $a['priority']);
                $events[] = [
                    'name' => (string) $eventName,
                    'count' => count($rows),
                    'listeners' => $rows,
                ];
            }
            usort($events, static fn(array $a, array $b): int => strcmp($a['name'], $b['name']));
        }

        $this->setData([
            'events' => $events,
            'event_count' => count($events),
            'listener_count' => $listenerCount,
            'traced' => false,
            'available' => $dispatcher instanceof SymfonyEventDispatcher,
        ]);
    }

    public function getName(): string
    {
        return 'events';
    }

    public function getToolbarSegment(): ?string
    {
        return (string) $this->getInt('listener_count');
    }

    public function getIcon(): string
    {
        return (
            '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24"'
            . ' stroke-width="1.5" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round">'
            . '<path stroke="none" d="M0 0h24v24H0z" fill="none"></path>'
            . '<path d="M18.364 19.364a9 9 0 1 0 -12.728 0"></path>'
            . '<path d="M15.536 16.536a5 5 0 1 0 -7.072 0"></path>'
            . '<path d="M12 13m-1 0a1 1 0 1 0 2 0a1 1 0 1 0 -2 0"></path></svg>'
        );
    }

    /**
     * Human label for a registered listener callable.
     */
    private function describe(mixed $listener): string
    {
        if (is_string($listener)) {
            return $listener;
        }

        if (is_array($listener)) {
            $obj = $listener[0] ?? null;
            $method = (string) ( $listener[1] ?? '' );
            $class = is_object($obj) ? $obj::class : (string) $obj;

            return $method !== '' ? $class . '::' . $method : $class;
        }

        if ($listener instanceof \Closure) {
            try {
                $ref = new \ReflectionFunction($listener);
                $used = $ref->getClosureUsedVariables();
                if (isset($used['listener']) && is_string($used['listener']) && $used['listener'] !== '') {
                    // EventListenerRegistrar wrapper calls $instance->handle(...).
                    return $used['listener'] . '::handle';
                }
                $file = $ref->getFileName();
                $line = $ref->getStartLine();

                return 'Closure@' . ( $file ? basename($file) : 'anonymous' ) . ':' . $line;
            } catch (\Throwable) {
                return 'Closure';
            }
        }

        if (is_object($listener)) {
            return $listener::class . '::__invoke';
        }

        return 'unknown';
    }
}
