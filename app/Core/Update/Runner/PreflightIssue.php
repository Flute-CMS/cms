<?php

declare(strict_types = 1);

namespace Flute\Core\Update\Runner;

final class PreflightIssue
{
    /** @param array<string, mixed> $params values the admin page shows with the code's text */
    public function __construct(
        public readonly string $code,
        public readonly IssueSeverity $severity,
        public readonly array $params = [],
    ) {
    }

    /** @param array<array-key, mixed> $row what toArray() gave */
    public static function fromArray(array $row): self
    {
        return new self(
            (string) ( $row['code'] ?? '' ),
            IssueSeverity::tryFrom((string) ( $row['severity'] ?? '' )) ?? IssueSeverity::Blocking,
            is_array($row['params'] ?? null) ? $row['params'] : [],
        );
    }

    /** @return array{code: string, severity: string, params: array<string, mixed>} */
    public function toArray(): array
    {
        return ['code' => $this->code, 'severity' => $this->severity->value, 'params' => $this->params];
    }
}
