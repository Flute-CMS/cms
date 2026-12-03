<?php

declare(strict_types = 1);

namespace Flute\Admin\Platform\Fields\Concerns;

/**
 * Custom attribute bag for a table column (TD).
 */
trait HasColumnAttributes
{
    /**
     * @var array
     */
    protected $attributes = [];

    public function setAttribute(string $name, mixed $value): self
    {
        $this->attributes[$name] = $value;

        return $this;
    }

    /** @return mixed */
    public function getAttribute(string $name, mixed $default = null)
    {
        return $this->attributes[$name] ?? $default;
    }

    public function hasAttribute(string $name): bool
    {
        return isset($this->attributes[$name]);
    }
}
