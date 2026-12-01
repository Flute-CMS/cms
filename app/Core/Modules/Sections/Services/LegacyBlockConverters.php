<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Services;

use Flute\Core\Database\Entities\PageBlock;

/**
 * Legacy widget name → converter into a native section. Whoever knows the widget registers it;
 * a widget without a converter, or a converter that returns null, stays a legacy-widget section.
 */
final class LegacyBlockConverters
{
    /** @var array<string, callable(array<string, mixed>, PageBlock): ?array<string, mixed>> */
    private array $converters = [];

    /** @param callable(array<string, mixed> $settings, PageBlock $block): ?array<string, mixed> $convert section array or null = keep legacy-widget */
    public function register(string $widget, callable $convert): void
    {
        $this->converters[$widget] = $convert;
    }

    /**
     * @param array<string, mixed> $settings
     * @return array<string, mixed>|null
     */
    public function convert(string $widget, array $settings, PageBlock $block): ?array
    {
        $convert = $this->converters[$widget] ?? null;

        return $convert === null ? null : $convert($settings, $block);
    }
}
