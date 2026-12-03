<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Document;

/**
 * `meta.seo` of a page document: how the page reads in search results and in a
 * shared link. `description` is always there (legacy shape); the rest is stored
 * only when set, so an untouched page keeps its old document byte for byte.
 */
final class PageSeo
{
    public const TITLE_MAX = 120;

    public const DESCRIPTION_MAX = 300;

    /** Roughly what a search result shows before cutting the line; the editor warns past it, never refuses. */
    public const TITLE_ADVISED = 60;

    public const DESCRIPTION_ADVISED = 160;

    /** A stored upload only, like an image field: no hotlinks, no traversal. */
    private const IMAGE = '#^assets/[A-Za-z0-9_\-/\.]+\.(png|jpe?g|gif|webp)$#i';

    /** @return array{description: string, title?: string, noindex?: true, image?: string} */
    public static function clean(mixed $seo): array
    {
        $seo = is_array($seo) ? $seo : [];
        $out = ['description' => self::text($seo['description'] ?? '', self::DESCRIPTION_MAX)];

        $title = self::text($seo['title'] ?? '', self::TITLE_MAX);
        if ($title !== '') {
            $out['title'] = $title;
        }

        if (in_array($seo['noindex'] ?? false, [true, 1, '1', 'true', 'on'], true)) {
            $out['noindex'] = true;
        }

        $image = is_string($seo['image'] ?? null) ? trim($seo['image']) : '';
        if ($image !== '' && !str_contains($image, '..') && preg_match(self::IMAGE, $image) === 1) {
            $out['image'] = $image;
        }

        return $out;
    }

    private static function text(mixed $value, int $max): string
    {
        return is_scalar($value) ? mb_substr(trim(strip_tags((string) $value)), 0, $max) : '';
    }
}
