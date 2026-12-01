<?php

declare(strict_types = 1);

namespace Flute\Core\Ai\Capabilities;

use Flute\Core\Ai\Capabilities\Attributes\Method;
use ReflectionMethod;
use ReflectionNamedType;

/**
 * One callable method of a capability, resolved once at registration.
 */
final class CapabilityMethod
{
    public function __construct(
        public readonly string $name,
        public readonly Method $meta,
        public readonly ReflectionMethod $reflection,
    ) {
    }

    public function mutates(): bool
    {
        return $this->meta->mutates();
    }

    /**
     * Model-facing signature, e.g. `ban(int $user, string $reason, int $days = 0): void`.
     */
    public function signature(): string
    {
        $parts = [];

        foreach ($this->reflection->getParameters() as $parameter) {
            $type = $parameter->getType();
            $part = $type instanceof ReflectionNamedType ? $type->getName() . ' ' : '';
            $part .= '$' . $parameter->getName();

            if ($parameter->isDefaultValueAvailable()) {
                $part .= ' = ' . json_encode($parameter->getDefaultValue());
            }

            $parts[] = $part;
        }

        $return = $this->reflection->getReturnType();

        return (
            $this->name
            . '('
            . implode(', ', $parts)
            . ')'
            . ( $return instanceof ReflectionNamedType ? ': ' . $return->getName() : '' )
        );
    }

    /**
     * Order the caller's arguments to match the signature. A list is taken as
     * positional, a map as named — a script may use either.
     *
     * @param  array<int|string, mixed>  $args
     * @return list<mixed>
     *
     * @throws \InvalidArgumentException when a required parameter has no value
     */
    public function bind(array $args): array
    {
        if (array_is_list($args)) {
            return $args;
        }

        $bound = [];

        foreach ($this->reflection->getParameters() as $parameter) {
            $name = $parameter->getName();

            if (array_key_exists($name, $args)) {
                $bound[] = $args[$name];

                continue;
            }

            if ($parameter->isDefaultValueAvailable()) {
                $bound[] = $parameter->getDefaultValue();

                continue;
            }

            if ($parameter->allowsNull()) {
                $bound[] = null;

                continue;
            }

            throw new \InvalidArgumentException("Missing argument '{$name}' for {$this->name}().");
        }

        return $bound;
    }
}
