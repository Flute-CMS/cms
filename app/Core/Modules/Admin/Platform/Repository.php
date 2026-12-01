<?php

declare(strict_types = 1);

namespace Flute\Admin\Platform;

use Countable;
use Illuminate\Support\Arr;

class Repository extends \Illuminate\Config\Repository implements Countable
{
    /**
     * @var int
     */
    protected $position = 0;

    public function __construct(iterable $items = [])
    {
        parent::__construct(collect($items)->all());
    }

    /**
     * @param mixed|null $default
     *
     * @return mixed
     */
    public function getContent(string $key, $default = null)
    {
        return Arr::get($this->items, $key, $default);
    }

    public function toArray(): array
    {
        return $this->items;
    }

    public function count(): int
    {
        return count($this->items);
    }

    /**
     * @return $this|void
     */
    public function set($key, $value = null)
    {
        parent::set($key, $value);

        return $this;
    }

    public function isEmpty(): bool
    {
        return $this->count() === 0;
    }
}
