<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Sections;

final class SectionContext
{
    public const MODE_PUBLIC = 'public';
    public const MODE_PREVIEW = 'preview';

    public function __construct(
        public readonly string $mode = self::MODE_PUBLIC,
        /** Data-cache dimension: different siteContext values do not share live data. */
        public readonly string $siteContext = 'main',
        /** Public address of the rendered document (`page/12`, `zone/shell.header`); null = no live refresh. */
        public readonly ?string $document = null,
    ) {
    }

    public function isPreview(): bool
    {
        return $this->mode === self::MODE_PREVIEW;
    }
}
