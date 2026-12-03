<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Fonts;

use Flute\Core\Modules\Studio\Skin\SkinCompiler;

final class FontCatalog
{
    public const GROUPS = [
        'core' => [FontRegistry::SOURCE_CORE],
        'system' => [FontRegistry::SOURCE_SYSTEM],
        'theme' => [FontRegistry::SOURCE_THEME],
        'user' => [FontRegistry::SOURCE_USER],
    ];

    public function __construct(
        private FontRegistry $registry,
        private SkinCompiler $compiler,
    ) {
    }

    public function groups(): array
    {
        $groups = array_fill_keys(array_keys(self::GROUPS), []);

        foreach ($this->registry->all() as $family) {
            $group = $this->groupOf((string) $family['source']);

            if ($group !== null) {
                $groups[$group][] = $this->item($family);
            }
        }

        return $groups;
    }

    public function css(): string
    {
        return $this->compiler->catalog($this->registry->all());
    }

    public function face(array $family): string
    {
        return $this->compiler->catalog([$family]);
    }

    public function item(array $family): array
    {
        return [
            'slug' => (string) $family['slug'],
            'family' => (string) $family['family'],
            'stack' => (string) $family['stack'],
            'source' => (string) $family['source'],
            'available' => (bool) ( $family['available'] ?? true ),
        ];
    }

    private function groupOf(string $source): ?string
    {
        foreach (self::GROUPS as $group => $sources) {
            if (in_array($source, $sources, true)) {
                return (string) $group;
            }
        }

        return null;
    }
}
