<?php

declare(strict_types = 1);

namespace Flute\Core;

use DI\Container;
use Flute\Core\Support\ExceptionReporter;
use Flute\Core\Support\FluteEventDispatcher;

/**
 * Registers listeners from a [event => [listener, ...]] map. A listener's error is reported, rethrown only in debug.
 */
final class EventListenerRegistrar
{
    public function __construct(
        private readonly FluteEventDispatcher $dispatcher,
        private readonly Container $container,
    ) {
    }

    /**
     * Register every listener in the given map.
     *
     * @param array<string, mixed> $events Map of event name to listener class list.
     */
    public function register(array $events): void
    {
        $container = $this->container;

        foreach ($events as $event => $listeners) {
            if (!is_array($listeners)) {
                continue;
            }

            foreach ($listeners as $listener) {
                if (!is_string($listener) || $listener === '') {
                    continue;
                }

                try {
                    $this->dispatcher->addListener($event, static function () use ($container, $listener) {
                        try {
                            $instance = $container->has($listener) ? $container->get($listener) : new $listener();

                            return $instance->handle(...func_get_args());
                        } catch (\Throwable $e) {
                            if (function_exists('is_debug') && is_debug()) {
                                throw $e;
                            }

                            ExceptionReporter::report($e, 'event.listener', [
                                'listener' => $listener,
                            ]);

                            return null;
                        }
                    });
                } catch (\Throwable $e) {
                    if (function_exists('is_debug') && is_debug()) {
                        throw $e;
                    }

                    if (function_exists('logs')) {
                        logs()->error("Failed to register event listener {$listener}: " . $e->getMessage(), [
                            'exception' => $e,
                        ]);
                    }
                }
            }
        }
    }
}
