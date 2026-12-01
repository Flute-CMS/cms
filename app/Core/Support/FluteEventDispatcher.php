<?php

declare(strict_types = 1);

namespace Flute\Core\Support;

use Closure;
use Laravel\SerializableClosure\SerializableClosure;
use ReflectionFunction;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Throwable;
use WeakMap;

class FluteEventDispatcher extends EventDispatcher
{
    public array $deferredListeners = [];

    private string $deferredListenersKey = 'flute.deferred_listeners';

    private bool $isDirty = false;

    /** @var WeakMap<object, string>|null keyed by the closure itself: a freed closure's object id is reused by the next one */
    private static ?WeakMap $closureIds = null;

    private array $registeredInDispatcher = [];

    /**
     * Listeners added after {@see forgetRequestListeners()} was first called; null until then.
     *
     * @var list<array{string, callable|array}>|null
     */
    private ?array $addedInRequest = null;

    /** @var array<string, true>|null */
    private ?array $registeredAtBoot = null;

    public function __construct()
    {
        parent::__construct();
        $this->initializeDeferredListeners();
    }

    public function addListener(string $eventName, callable|array $listener, int $priority = 0): void
    {
        if ($this->addedInRequest !== null) {
            $this->addedInRequest[] = [$eventName, $listener];
        }

        parent::addListener($eventName, $listener, $priority);
    }

    /**
     * Resident workers: drop what subscribed during the last request, as a process end would. The first call only starts recording.
     */
    public function forgetRequestListeners(): void
    {
        foreach ($this->addedInRequest ?? [] as [$eventName, $listener]) {
            $this->removeListener($eventName, $listener);
        }

        $this->addedInRequest = [];
        $this->registeredInDispatcher = $this->registeredAtBoot ??= $this->registeredInDispatcher;
    }

    public function addDeferredListener(string $eventName, callable|array $listener, int $priority = 0): void
    {
        $listenerId = $this->getListenerId($listener);

        if (!isset($this->deferredListeners[$eventName])) {
            $this->deferredListeners[$eventName] = [];
        }

        if (!isset($this->deferredListeners[$eventName][$listenerId])) {
            $this->deferredListeners[$eventName][$listenerId] = [
                'listener' => $listener,
                'priority' => $priority,
                'id' => $listenerId,
            ];
            $this->isDirty = true;
        }

        $dispatcherKey = $eventName . '::' . $listenerId;

        if (!isset($this->registeredInDispatcher[$dispatcherKey]) && is_callable($listener)) {
            $this->addListener($eventName, $listener, $priority);
            $this->registeredInDispatcher[$dispatcherKey] = true;
        }
    }

    public function removeDeferredListener(string $eventName, callable|array $listener): void
    {
        $listenerId = $this->getListenerId($listener);

        if (isset($this->deferredListeners[$eventName][$listenerId])) {
            unset($this->deferredListeners[$eventName][$listenerId]);

            if (empty($this->deferredListeners[$eventName])) {
                unset($this->deferredListeners[$eventName]);
            }

            $this->isDirty = true;
        }

        $dispatcherKey = $eventName . '::' . $listenerId;
        unset($this->registeredInDispatcher[$dispatcherKey]);

        $this->removeListener($eventName, $listener);
    }

    public function saveDeferredListenersToCache(): void
    {
        if (!$this->isDirty) {
            return;
        }

        try {
            if (function_exists('cache')) {
                cache()->set($this->deferredListenersKey, $this->deferredListeners, 3600);
            }
            $this->isDirty = false;
        } catch (Throwable) {
            $this->isDirty = true;
        }
    }

    private function initializeDeferredListeners(): void
    {
        try {
            $deferredListeners = function_exists('cache') ? cache()->get($this->deferredListenersKey, []) : [];
        } catch (Throwable) {
            $deferredListeners = [];
        }

        if (!is_array($deferredListeners)) {
            $deferredListeners = [];
        }

        foreach ($deferredListeners as $eventName => $listeners) {
            foreach ($listeners as $key => $listenerData) {
                $listener = $listenerData['listener'];
                if ($listener instanceof SerializableClosure) {
                    $listener = $listener->getClosure();
                }

                $listenerId = $listenerData['id'] ?? $this->getListenerId($listener);
                $dispatcherKey = $eventName . '::' . $listenerId;

                if (is_callable($listener)) {
                    $this->addListener($eventName, $listener, $listenerData['priority']);
                    $this->registeredInDispatcher[$dispatcherKey] = true;
                }

                if (isset($listenerData['id']) && is_object($listener)) {
                    self::closureIds()[$listener] = $listenerData['id'];
                }
            }
        }

        $this->deferredListeners = $deferredListeners;
    }

    private function getListenerId(callable|array $listener): string
    {
        if ($listener instanceof Closure) {
            return $this->getClosureId($listener);
        }

        if ($listener instanceof SerializableClosure) {
            return $this->getClosureId($listener->getClosure());
        }

        if (is_array($listener)) {
            if (is_object($listener[0])) {
                return get_class($listener[0]) . '::' . $listener[1];
            }

            return $listener[0] . '::' . $listener[1];
        }

        return is_string($listener) ? $listener : get_debug_type($listener);
    }

    private function getClosureId(Closure $closure): string
    {
        $ids = self::closureIds();

        if (isset($ids[$closure])) {
            return $ids[$closure];
        }

        $ref = new ReflectionFunction($closure);

        return $ids[$closure] = md5($ref->getFileName() . ':' . $ref->getStartLine() . ':' . $ref->getEndLine());
    }

    /** @return WeakMap<object, string> */
    private static function closureIds(): WeakMap
    {
        return self::$closureIds ??= new WeakMap();
    }
}
