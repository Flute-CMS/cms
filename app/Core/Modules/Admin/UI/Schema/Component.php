<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Schema;

/**
 * Base node of the Admin UI schema tree: a typed, optionally-identified node with props and ordered children.
 */
class Component
{
    /** @var array<string, mixed> */
    protected array $props = [];

    /** @var list<Component> */
    protected array $children = [];

    public function __construct(
        protected string $type,
        protected ?string $id = null,
    ) {
    }

    public static function make(string $type, ?string $id = null): self
    {
        return new self($type, $id);
    }

    public function id(string $id): static
    {
        $this->id = $id;

        return $this;
    }

    public function getId(): ?string
    {
        return $this->id;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function prop(string $key, mixed $value): static
    {
        $this->props[$key] = $value;

        return $this;
    }

    /**
     * @param array<string, mixed> $props
     */
    public function props(array $props): static
    {
        $this->props = array_merge($this->props, $props);

        return $this;
    }

    public function getProp(string $key, mixed $default = null): mixed
    {
        return $this->props[$key] ?? $default;
    }

    public function child(Component $child): static
    {
        $this->children[] = $child;

        return $this;
    }

    public function prependChild(Component $child): static
    {
        array_unshift($this->children, $child);

        return $this;
    }

    /**
     * @param iterable<Component> $children
     */
    public function children(iterable $children): static
    {
        foreach ($children as $child) {
            $this->children[] = $child;
        }

        return $this;
    }

    /**
     * @return list<Component>
     */
    public function getChildren(): array
    {
        return $this->children;
    }

    /**
     * @return array{type: string, id: ?string, props: array<string, mixed>, children: list<array>}
     */
    public function toArray(): array
    {
        return [
            'type' => $this->type,
            'id' => $this->id,
            'props' => $this->props,
            'children' => array_map(static fn(Component $c) => $c->toArray(), $this->children),
        ];
    }
}
