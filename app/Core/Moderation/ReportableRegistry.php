<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation;

use Flute\Core\Moderation\Contracts\ReportableSubject;

/** The kinds of objects that may be reported, by an opaque type string of the module (`forum.post`). */
final class ReportableRegistry
{
    private const TYPE_PATTERN = '/\A[a-z][a-z0-9_.-]{0,47}\z/';

    /** @var array<string, ReportableSubject> */
    private array $subjects = [];

    /** @throws \InvalidArgumentException when the type is not a plain dotted name of at most 48 characters */
    public function register(string $type, ReportableSubject $subject): void
    {
        if (preg_match(self::TYPE_PATTERN, $type) !== 1) {
            throw new \InvalidArgumentException(sprintf('Reportable type "%s" is not a plain dotted name.', $type));
        }

        $this->subjects[$type] = $subject;
    }

    public function has(string $type): bool
    {
        return isset($this->subjects[$type]);
    }

    public function get(string $type): ?ReportableSubject
    {
        return $this->subjects[$type] ?? null;
    }

    /** @return array<string, ReportableSubject> */
    public function all(): array
    {
        return $this->subjects;
    }
}
