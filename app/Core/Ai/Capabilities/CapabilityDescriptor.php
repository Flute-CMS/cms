<?php

declare(strict_types = 1);

namespace Flute\Core\Ai\Capabilities;

use Flute\Core\Ai\Capabilities\Attributes\Capability;
use Flute\Core\Ai\Tools\ToolRegistry;

/**
 * A registered capability: its metadata, the object serving it, and its exposed methods.
 */
final class CapabilityDescriptor
{
    /**
     * @param array<string, CapabilityMethod> $methods keyed by method name
     */
    public function __construct(
        public readonly Capability $meta,
        public readonly object $instance,
        public readonly array $methods,
    ) {
    }

    public function id(): string
    {
        return $this->meta->id;
    }

    public function method(string $name): ?CapabilityMethod
    {
        return $this->methods[$name] ?? null;
    }

    /**
     * Methods this user may call, in declaration order.
     *
     * @param  callable(string): bool  $can
     * @return list<CapabilityMethod>
     */
    public function methodsFor(string $mode, callable $can): array
    {
        return array_values(array_filter($this->methods, static function (CapabilityMethod $method) use (
            $mode,
            $can,
        ): bool {
            if ($mode === 'readonly' && $method->mutates()) {
                return false;
            }

            return ToolRegistry::permits($method->meta->permission, $can);
        }));
    }

    /**
     * Words a search matches against: id, summary, method names and summaries.
     */
    public function haystack(): string
    {
        $parts = [$this->meta->id, $this->meta->summary, (string) $this->meta->module, $this->meta->terms];

        foreach ($this->methods as $method) {
            $parts[] = $method->name;
            $parts[] = $method->meta->summary;
        }

        return mb_strtolower(implode(' ', array_filter($parts)));
    }
}
