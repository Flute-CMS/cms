<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Sections;

final class SectionMeta
{
    /** Palette category of the site frame's blocks: rendered in a light wrapper, only in zones. */
    public const SHELL = 'shell';

    public function __construct(
        /** i18n key for the name, e.g. 'sections.catalog.hero.label' */
        public readonly string $label,
        /** x-icon path, e.g. 'sl.linear.presentation-graph' */
        public readonly string $icon,
        /** Studio palette group: 'content' | 'game' | … */
        public readonly string $category,
        public readonly DataPolicy $dataPolicy,
        public readonly bool $system = false,
    ) {
    }
}
