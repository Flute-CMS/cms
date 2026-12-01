<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Schema;

/**
 * The root of a page's UI tree: an ordered list of top-level components.
 */
final class Schema
{
    /** @var list<Component> */
    private array $components;

    /**
     * @param iterable<Component> $components
     */
    private function __construct(iterable $components = [])
    {
        $this->components = [];
        foreach ($components as $component) {
            $this->components[] = $component;
        }
    }

    /**
     * @param iterable<Component> $components
     */
    public static function make(iterable $components = []): self
    {
        return new self($components);
    }

    public function add(Component $component): self
    {
        $this->components[] = $component;

        return $this;
    }

    /** Puts $component right after the first top-level component of $type, or first when there is none. */
    public function insertAfterFirst(string $type, Component $component): self
    {
        foreach ($this->components as $i => $existing) {
            if ($existing->getType() === $type) {
                array_splice($this->components, $i + 1, 0, [$component]);

                return $this;
            }
        }

        array_unshift($this->components, $component);

        return $this;
    }

    /** Moves the first top-level component of $type to the front. */
    public function moveToFront(string $type): self
    {
        foreach ($this->components as $i => $existing) {
            if ($existing->getType() === $type) {
                array_splice($this->components, $i, 1);
                array_unshift($this->components, $existing);

                break;
            }
        }

        return $this;
    }

    /**
     * @return list<Component>
     */
    public function components(): array
    {
        return $this->components;
    }

    public function isEmpty(): bool
    {
        return $this->components === [];
    }

    /**
     * @return list<array>
     */
    public function toArray(): array
    {
        return array_map(static fn(Component $c) => $c->toArray(), $this->components);
    }
}
