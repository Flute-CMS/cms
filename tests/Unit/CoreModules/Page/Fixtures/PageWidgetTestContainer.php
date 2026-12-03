<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Page\Fixtures;

use InvalidArgumentException;
use Psr\Container\ContainerInterface;

final class PageWidgetTestContainer implements ContainerInterface
{
    public function __construct(
        private readonly array $entries = [],
    ) {
    }

    public function get(string $id): mixed
    {
        if (array_key_exists($id, $this->entries)) {
            return $this->entries[$id];
        }

        if (class_exists($id)) {
            return new $id();
        }

        throw new InvalidArgumentException("Container entry {$id} not found.");
    }

    public function has(string $id): bool
    {
        return array_key_exists($id, $this->entries) || class_exists($id);
    }
}
