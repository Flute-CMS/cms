<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Pickers;

use Flute\Core\Modules\Icons\Services\IconFinder;
use Flute\Core\Modules\Sections\Support\UrlSanitizer;

/**
 * What the Studio pickers choose from: kit icons and the site's own pages.
 * Images come from the shared media library. Enumerable values are picked, never typed.
 */
final class PickerCatalog
{
    /** The site draws Solar linear (`sl.linear.*`); one style keeps it consistent. */
    public const ICON_PACKAGE = 'sl';

    public const ICON_STYLE = 'linear';

    public const ICON_LIMIT = 96;

    public const LINKS_MAX = 50;

    public function __construct(
        private readonly IconFinder $icons,
    ) {
    }

    /**
     * @return array{items: list<array{path: string, label: string, svg: string}>, total: int}
     *
     * @mago-ignore analysis:mixed-assignment,mixed-operand,mixed-argument — the icon registry returns untyped lists
     */
    public function icons(string $query): array
    {
        $query = mb_strtolower(trim(str_replace('-', ' ', $query)));
        $names = array_values(array_filter(
            $this->icons->getIconsInPackage(self::ICON_PACKAGE, self::ICON_STYLE),
            static fn(mixed $name): bool => (
                is_string($name)
                && ( $query === '' || str_contains(self::iconLabel($name, true), $query) )
            ),
        ));
        $items = [];

        foreach (array_slice($names, 0, self::ICON_LIMIT) as $name) {
            $path = self::ICON_PACKAGE . '.' . $name;
            $svg = $this->icons->loadFile($path);

            if (is_string($svg) && $svg !== '') {
                $items[] = ['path' => $path, 'label' => self::iconLabel($name, false), 'svg' => $svg];
            }
        }

        return ['items' => $items, 'total' => count($names)];
    }

    /**
     * Link targets in two groups: the site's pages, then its menu (which also
     * reaches module pages the core does not know by name). Unsafe or repeated
     * URLs are dropped; a query matches label or URL.
     *
     * @param list<array{label: string, url: string}> $pages
     * @param list<array{label: string, url: string}> $menu
     * @return list<array{key: string, items: list<array{label: string, url: string}>}>
     */
    public static function links(array $pages, array $menu, string $query): array
    {
        $query = mb_strtolower(trim($query));
        $seen = [];
        $groups = [];

        foreach (['pages' => $pages, 'menu' => $menu] as $key => $rows) {
            $items = [];

            foreach ($rows as $row) {
                $url = UrlSanitizer::sanitize($row['url']);

                if ($url === null || isset($seen[$url]) || count($items) >= self::LINKS_MAX) {
                    continue;
                }

                $seen[$url] = true;
                $label = trim($row['label']) === '' ? $url : trim($row['label']);

                if ($query === '' || str_contains(mb_strtolower($label . ' ' . $url), $query)) {
                    $items[] = ['label' => $label, 'url' => $url];
                }
            }

            if ($items !== []) {
                $groups[] = ['key' => $key, 'items' => $items];
            }
        }

        return $groups;
    }

    /** `bold.star-four-bold` → "Star four" (or "star four" for matching). */
    private static function iconLabel(string $name, bool $lower): string
    {
        $base = substr($name, (int) strrpos('.' . $name, '.'));
        $base = str_ends_with($base, '-' . self::ICON_STYLE) ? substr($base, 0, -strlen(self::ICON_STYLE) - 1) : $base;
        $words = str_replace('-', ' ', $base);

        return $lower ? mb_strtolower($words) : ucfirst($words);
    }
}
