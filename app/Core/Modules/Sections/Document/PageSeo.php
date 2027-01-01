<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Document;

use Flute\Core\Localization\LocaleText;
use Flute\Core\Modules\Sections\Sections\SectionRegistry;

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

    /**
     * Source first. A language switch alone does not make another indexable page.
     *
     * @return array{locales: non-empty-list<string>, content: string}
     */
    public static function languages(array $document, SectionRegistry $registry, ?string $requested): array
    {
        $texts = DocumentTranslations::texts($document, $registry);
        if ($texts === []) {
            return ['locales' => LocaleText::locales(), 'content' => $requested ?? LocaleText::defaultLocale()];
        }

        $source = DocumentTranslations::sourceOf($texts);
        $locales = [$source];
        $content = $source;
        foreach (LocaleText::locales() as $locale) {
            $entries = $document[DocumentTranslations::KEY][$locale] ?? null;
            if ($locale === $source || !is_array($entries)) {
                continue;
            }

            $complete = true;
            $translated = 0;
            $total = 0;
            foreach ($texts as $key => $row) {
                $entry = $entries[$key] ?? null;
                $present = is_array($entry) && is_string($entry['t'] ?? null) && trim($entry['t']) !== '';
                if (!$present || DocumentTranslations::state($entry, $row['text']) === 'stale') {
                    $complete = false;
                }

                // Stale translations are still rendered. Use the predominant body language for readers.
                if ($locale === $requested && $row['node'] !== DocumentTranslations::META) {
                    $length = mb_strlen(strip_tags($row['text']));
                    $total += $length;
                    $translated += $present ? $length : 0;
                }
            }
            if ($complete) {
                $locales[] = $locale;
            }
            if ($locale === $requested && ( $complete || ( $translated * 2 ) > $total )) {
                $content = $locale;
            }
        }

        return ['locales' => $locales, 'content' => $content];
    }

    /** Read only the plain subtitle that survived visibility rules and localization. */
    public static function description(string $written, string $html): string
    {
        if (trim($written) !== '') {
            return trim($written);
        }

        if (!preg_match('~<p class="fs-head__subtitle fs-hero__subtitle"[^>]*>([^<]+)</p>~u', $html, $match)) {
            return '';
        }

        $text = html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));

        return mb_strimwidth($text, 0, self::DESCRIPTION_ADVISED, '…', 'UTF-8');
    }

    private static function text(mixed $value, int $max): string
    {
        return is_scalar($value) ? mb_substr(trim(strip_tags((string) $value)), 0, $max) : '';
    }
}
