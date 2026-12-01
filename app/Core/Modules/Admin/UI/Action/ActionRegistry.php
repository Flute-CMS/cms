<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Action;

/**
 * An unknown name yields null (mapped to 404): no request string can reach an arbitrary method call.
 */
final class ActionRegistry
{
    /** @var array<string, ActionDescriptor> */
    private array $actions = [];

    public function register(ActionDescriptor $action): self
    {
        $this->actions[$action->name()] = $action;

        return $this;
    }

    public function has(string $name): bool
    {
        return isset($this->actions[$name]);
    }

    public function get(string $name): ?ActionDescriptor
    {
        return $this->actions[$name] ?? null;
    }

    /**
     * @return array<string, ActionDescriptor>
     */
    public function all(): array
    {
        return $this->actions;
    }

    public function isEmpty(): bool
    {
        return $this->actions === [];
    }
}
