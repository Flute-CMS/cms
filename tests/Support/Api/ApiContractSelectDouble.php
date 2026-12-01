<?php

declare(strict_types = 1);

namespace Flute\Tests\Support\Api;

/**
 * Records calls ResourceQuery makes on a Cycle Select; mutators return $this like the real one.
 */
final class ApiContractSelectDouble
{
    /** @var array<string, mixed> */
    public array $wheres = [];

    /** @var list<array{0: string, 1: string}> */
    public array $orders = [];

    public ?int $appliedLimit = null;

    public ?int $appliedOffset = null;

    /**
     * @param list<object> $rows
     */
    public function __construct(
        public array $rows = [],
        public int $total = 0,
    ) {
    }

    public function where(string $column, mixed $value): self
    {
        $this->wheres[$column] = $value;

        return $this;
    }

    public function orderBy(string $column, string $direction): self
    {
        $this->orders[] = [$column, $direction];

        return $this;
    }

    public function count(): int
    {
        return $this->total;
    }

    public function limit(int $limit): self
    {
        $this->appliedLimit = $limit;

        return $this;
    }

    public function offset(int $offset): self
    {
        $this->appliedOffset = $offset;

        return $this;
    }

    /** @return list<object> */
    public function fetchAll(): array
    {
        return $this->rows;
    }
}
