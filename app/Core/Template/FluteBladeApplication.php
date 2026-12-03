<?php

declare(strict_types = 1);

namespace Flute\Core\Template;

use Illuminate\Container\Container;

class FluteBladeApplication extends Container
{
    /** @var list<callable|string> */
    protected array $terminatingCallbacks = [];

    public function getNamespace(): string
    {
        return '';
    }

    /** Whether an unannotated component can use its own defaults without skipping a container extension. */
    public function usesComponentDefaults(string $component): bool
    {
        return (
            !$this->bound($component)
            && !isset($this->contextual[$component])
            && $this->getContextualConcrete($component) === null
            && $this->getExtenders($component) === []
            && $this->globalBeforeResolvingCallbacks === []
            && $this->globalResolvingCallbacks === []
            && $this->globalAfterResolvingCallbacks === []
            && $this->beforeResolvingCallbacks === []
            && $this->resolvingCallbacks === []
            && $this->afterResolvingCallbacks === []
        );
    }

    /**
     * @param  callable|string  $callback
     * @return $this
     */
    public function terminating($callback)
    {
        $this->terminatingCallbacks[] = $callback;

        return $this;
    }

    /**
     * @return void
     */
    public function terminate()
    {
        foreach ($this->terminatingCallbacks as $callback) {
            $this->call($callback);
        }
    }
}
