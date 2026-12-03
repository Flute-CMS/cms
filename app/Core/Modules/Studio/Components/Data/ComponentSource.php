<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Components\Data;

/**
 * Live rows for an authored component (`studio.component` block, `source` setting).
 * Rows land in the anonymous page cache, so return PUBLIC data only: no emails, IPs, tokens or rcon.
 */
interface ComponentSource
{
    /** Binding key, e.g. `servers`: lowercase latin, digits, `_`. */
    public function key(): string;

    public function label(): string;

    /** One line for the AI: what a row is. */
    public function description(): string;

    /** @return array<string, string> param name => one-line meaning (`limit` is always accepted, never list it) */
    public function params(): array;

    /** @return list<string> keys every row has */
    public function fields(): array;

    /**
     * @param array<string, string> $params only the declared params the block set
     * @return list<array<string, scalar>>
     */
    public function rows(array $params, int $limit): array;
}
