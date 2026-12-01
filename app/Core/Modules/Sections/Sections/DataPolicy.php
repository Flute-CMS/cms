<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Sections;

/**
 * Live data policy for a section. System invariant: section data is
 * always public and identical for all visitors — otherwise it leaks into the
 * anonymous page-cache.
 */
final class DataPolicy
{
    public const EDITOR_REAL = 'real';
    public const EDITOR_PLACEHOLDER = 'placeholder';
    public const EDITOR_DISABLED = 'disabled';

    public function __construct(
        public readonly string $editorMode = self::EDITOR_REAL,
        public readonly int $ttl = 0,
        // errorTtl: a failing source is cached this long, so it is not hammered.
        public readonly int $errorTtl = 5,
        public readonly bool $cacheEmpty = false,
        public readonly bool $failSoft = true,
    ) {
    }

    /** Policy for a static section with no live data. */
    public static function none(): self
    {
        return new self();
    }
}
