<?php

declare(strict_types = 1);

namespace Flute\Core\Ai;

/**
 * Outcome of an AI call; stringifies to the assistant text.
 */
final class AiResult implements \Stringable
{
    /**
     * @param list<array{name: string, args: array, result: string}> $toolCalls
     */
    public function __construct(
        public readonly string $text,
        public readonly string $thinking = '',
        public readonly string $stopReason = 'end',
        public readonly array $toolCalls = [],
    ) {
    }

    public function __toString(): string
    {
        return $this->text;
    }
}
