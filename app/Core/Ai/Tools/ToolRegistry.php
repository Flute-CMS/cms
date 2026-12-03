<?php

declare(strict_types = 1);

namespace Flute\Core\Ai\Tools;

/**
 * Every tool the assistant may offer. Contributions go through later(), built on first read.
 */
final class ToolRegistry
{
    /** @var array<string, ToolInterface> */
    private array $tools = [];

    private bool $filled = false;

    /** @var list<\Closure(self): void> */
    private array $later = [];

    /**
     * Tools are built lazily, on first read, so a contribution from boot() costs other requests nothing.
     *
     * @param \Closure(self): void $contribute
     */
    public function later(\Closure $contribute): void
    {
        if ($this->filled) {
            $contribute($this);

            return;
        }

        $this->later[] = $contribute;
    }

    private function fill(): void
    {
        if ($this->filled) {
            return;
        }

        $this->filled = true;

        foreach ($this->later as $contribute) {
            $contribute($this);
        }

        $this->later = [];
    }

    /**
     * Register a tool. Duplicate names are rejected, so a module cannot silently shadow a core tool.
     *
     * @throws \InvalidArgumentException on a name already taken
     */
    public function register(ToolInterface $tool): void
    {
        $this->fill();

        $name = $tool->name();

        if (isset($this->tools[$name])) {
            throw new \InvalidArgumentException("AI tool '{$name}' is already registered.");
        }

        $this->tools[$name] = $tool;
    }

    /** @return array<string, ToolInterface> */
    public function all(): array
    {
        $this->fill();

        return $this->tools;
    }

    public function has(string $name): bool
    {
        $this->fill();

        return isset($this->tools[$name]);
    }

    public function get(string $name): ?ToolInterface
    {
        $this->fill();

        return $this->tools[$name] ?? null;
    }

    /**
     * Tools the model may see: read-only mode strips write tools, and each tool's permission is checked against $can server-side.
     *
     * @param  callable(string): bool  $can  permission probe for the current user
     * @return list<ToolInterface>
     */
    public function available(string $permission, callable $can): array
    {
        $this->fill();

        return array_values(array_filter(
            $this->tools,
            fn(ToolInterface $tool): bool => ( $permission !== 'readonly' || $tool->kind() === 'read' )
            && $this->allowed($tool, $can),
        ));
    }

    /** Whether the current user holds the permission this tool requires. */
    public function allowed(ToolInterface $tool, callable $can): bool
    {
        return self::permits($tool->permission(), $can);
    }

    /**
     * One rule for every permission a tool or capability method declares: none, one, or any of a list.
     *
     * @param string|list<string>|null $permission
     * @param callable(string): bool   $can
     */
    public static function permits(string|array|null $permission, callable $can): bool
    {
        if ($permission === null) {
            return true;
        }

        foreach ((array) $permission as $name) {
            if ($can($name)) {
                return true;
            }
        }

        return false;
    }

    /** "Allow AI to change code" — off unless the owner turned it on. */
    public static function codeWritesEnabled(): bool
    {
        // No config loaded (unit tests, early boot) reads as "off".
        try {
            return config('ai.code_write') === true;
        } catch (\Throwable) {
            return false;
        }
    }
}
