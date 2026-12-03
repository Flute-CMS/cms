<?php

declare(strict_types = 1);

namespace Flute\Core\Ai\Review;

/** The core's answer while no review engine is bound: no sources, nothing kept. */
final class NoFindings implements Findings
{
    public function available(): bool
    {
        return false;
    }

    public function source(
        string $key,
        string $label,
        string $permission,
        string $proposalKind,
        callable $evidence,
    ): void {
    }

    public function import(array $material, array $drafts, array $meta = []): ?int
    {
        return null;
    }

    public function quotes(string $source, string $refPrefix): array
    {
        return [];
    }

    public function withdraw(string $source, string $ref, array $drop, string $reason): int
    {
        return 0;
    }
}
