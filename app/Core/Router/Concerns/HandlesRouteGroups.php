<?php

declare(strict_types = 1);

namespace Flute\Core\Router\Concerns;

trait HandlesRouteGroups
{
    public function group(array|callable $attributes, ?callable $callback = null): void
    {
        if (is_callable($attributes)) {
            $callback = $attributes;
            $attributes = [];
        }

        $stack = $this->groupStack;
        $this->updateGroupStack($attributes);

        try {
            $callback($this);
        } finally {
            $this->groupStack = $stack;
        }
    }

    protected function updateGroupStack(array $attributes): self
    {
        $this->groupStack[] = $this->mergeGroupAttributes($attributes);

        return $this;
    }

    protected function mergeGroupAttributes(array $new): array
    {
        $old = $this->groupStack ? end($this->groupStack) : [];

        $new['prefix'] = isset($old['prefix'])
            ? trim($old['prefix'], '/') . '/' . trim($new['prefix'] ?? '', '/')
            : $new['prefix'] ?? '';

        if (isset($old['middleware'])) {
            $middleware = array_merge((array) $old['middleware'], (array) ( $new['middleware'] ?? [] ));
            $new['middleware'] = $middleware;
        }

        if (isset($old['excluded_middleware'])) {
            $excludedMiddleware = array_merge(
                (array) $old['excluded_middleware'],
                (array) ( $new['excluded_middleware'] ?? [] ),
            );
            $new['excluded_middleware'] = $excludedMiddleware;
        }

        return array_merge($old, $new);
    }

    protected function getGroupAttribute(string $key, mixed $default = null): mixed
    {
        return $this->groupStack ? $this->groupStack[count($this->groupStack) - 1][$key] ?? $default : $default;
    }
}
