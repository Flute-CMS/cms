<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Content;

use Flute\Core\Modules\Sections\Document\DraftOps;
use Flute\Core\Modules\Sections\Document\SectionDocumentException;
use Flute\Core\Modules\Sections\Services\SlugMap;

/**
 * Page identity in a draft (title, address, description); the CSS sheet has its own op and right.
 */
final class PageMeta
{
    /** What a stored address may be (`DocumentNormalizer` refuses anything else). */
    public const SLUG = '/^[a-z0-9](?:[a-z0-9-]{0,62}[a-z0-9])?$/';

    /** An address as people type it: `/About us/` is `about-us`; anything else wrong is left for the check to name. */
    public static function slug(string $raw): string
    {
        $slug = preg_replace('#[\s_/]+#u', '-', mb_strtolower(trim($raw))) ?? '';

        return trim($slug, '-');
    }

    public static function slugOf(array $doc): ?string
    {
        $slug = $doc['meta']['slug'] ?? null;

        return is_string($slug) && $slug !== '' ? $slug : null;
    }

    /** The page service guards published slugs only; a never-published page may already claim this address in its draft. */
    public static function guardDraftSlug(EditTarget $target, array $input): void
    {
        $slug = self::slug(self::text($input, 'slug'));
        $owner = $slug === '' ? null : ( new SlugMap() )->draftOnly($slug);

        if ($owner !== null && $owner !== $target->id()) {
            throw SectionDocumentException::of(['meta.slug' => 'taken']);
        }
    }

    public static function fromInput(array $doc, array $input): array
    {
        $slug = self::slug(self::text($input, 'slug'));

        // The SEO fields are sent only by the page settings dialog; absent = unchanged.
        $seo = ['description' => self::text($input, 'description')];
        foreach (['seo_title' => 'title', 'og_image' => 'image', 'noindex' => 'noindex'] as $from => $to) {
            if (array_key_exists($from, $input)) {
                $seo[$to] = $to === 'noindex' ? self::text($input, $from) === '1' : self::text($input, $from);
            }
        }

        return DraftOps::updateMeta($doc, [
            'title' => self::text($input, 'title'),
            'slug' => $slug === '' ? null : $slug,
            'seo' => $seo,
        ]);
    }

    /** Undo travels whole snapshots, so a rename travels with them; a snapshot without meta keeps today's. */
    public static function fromSnapshot(array $doc, mixed $meta): array
    {
        if (!is_array($meta)) {
            return $doc;
        }

        return DraftOps::updateMeta($doc, [
            'title' => $meta['title'] ?? null,
            'slug' => array_key_exists('slug', $meta) ? $meta['slug'] : $doc['meta']['slug'] ?? null,
            'seo' => ( is_array($meta['seo'] ?? null) ? $meta['seo'] : [] ) + ['description' => null],
        ]);
    }

    private static function text(array $input, string $key): string
    {
        $value = $input[$key] ?? '';

        return is_scalar($value) ? trim((string) $value) : '';
    }
}
