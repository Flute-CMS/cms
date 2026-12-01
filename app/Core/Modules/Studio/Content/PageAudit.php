<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Content;

final class PageAudit
{
    public const HOME_SLUG = 'home';

    public const OK = '';
    public const HOME_MISSING = 'home_missing';
    public const HOME_NOT_ADOPTED = 'home_not_adopted';
    public const NO_DOCUMENT = 'no_document';
    public const LEGACY_HOME = 'legacy_home';
    public const DRAFT_ONLY = 'draft_only';
    public const NO_PUBLISHED_AT = 'no_published_at';
    public const NO_SLUG = 'no_slug';
    public const SHADOWED = 'shadowed';
    public const STALE_MAP = 'stale_map';

    public const BY_SLUG = 'slug is already "home"';
    public const BY_DRAFT_SLUG = 'draft meta.slug is "home"';
    public const BY_NAME = 'named "Home"';
    public const BY_ONLY_DRAFT = 'no slug yet';

    private const HINTS = [
        self::HOME_MISSING => 'Nothing can serve "/". Build a page in Studio, then: php flute studio:adopt-home --write',
        self::HOME_NOT_ADOPTED => 'A home candidate exists but its slug is not "home", so "/" still falls back to the theme page: php flute studio:adopt-home --write',
        self::NO_DOCUMENT => 'Legacy page, rendered outside Sections: php flute studio:adopt-page %s --write',
        self::LEGACY_HOME => 'The legacy page at "/" is the old home; the Studio home is a document, not this row: php flute studio:adopt-home --write',
        self::DRAFT_ONLY => 'Document was never published: SlugMap skips it, the URL 404s without a word and the editor opens empty. Publish it (home: php flute studio:adopt-home --write).',
        self::NO_PUBLISHED_AT => 'Published snapshot exists but published_at is empty: SlugMap needs both, so the URL 404s silently. Re-publish it (home: php flute studio:adopt-home --force --write).',
        self::NO_SLUG => 'Document has no slug, so it has no public address. Set meta.slug in Studio and publish.',
        self::SHADOWED => 'A real route already owns %s and routes beat the /{slug} fallback: the document is published but never reached. Rename the slug.',
        self::STALE_MAP => 'Row is published in the database but SlugMap does not return it: php flute cache:clear',
    ];

    public static function homeCandidates(array $documents): array
    {
        $tiers = [
            self::BY_SLUG => [],
            self::BY_DRAFT_SLUG => [],
            self::BY_NAME => [],
            self::BY_ONLY_DRAFT => [],
        ];

        foreach ($documents as $document) {
            $slug = self::slugOf($document);

            if ($slug === self::HOME_SLUG) {
                $tiers[self::BY_SLUG][] = $document;
            } elseif (self::draftSlugOf($document) === self::HOME_SLUG) {
                $tiers[self::BY_DRAFT_SLUG][] = $document;
            } elseif (mb_strtolower(trim(self::stringOf($document, 'name'))) === self::HOME_SLUG) {
                $tiers[self::BY_NAME][] = $document;
            } elseif ($slug === null) {
                $tiers[self::BY_ONLY_DRAFT][] = $document;
            }
        }

        foreach ($tiers as $reason => $pages) {
            if ($pages !== []) {
                return ['reason' => (string) $reason, 'pages' => $pages];
            }
        }

        return ['reason' => '', 'pages' => []];
    }

    public static function homeDocument(array $documents): ?array
    {
        return self::homeCandidates($documents)['pages'][0] ?? null;
    }

    public static function publishedHomeOwner(array $documents, int $chosenId): ?array
    {
        foreach ($documents as $document) {
            if (
                self::slugOf($document) === self::HOME_SLUG
                && ( $document['has_published'] ?? false ) === true
                && (int) $document['id'] !== $chosenId
            ) {
                return $document;
            }
        }

        return null;
    }

    public static function isAdopted(array $document): bool
    {
        return (
            self::slugOf($document) === self::HOME_SLUG
            && ( $document['has_published'] ?? false ) === true
            && ( $document['published_at'] ?? null ) !== null
        );
    }

    public static function isClaimed(array $documents, int $legacyPageId, string $cutoverState): bool
    {
        foreach ($documents as $document) {
            if (
                ( $document['legacy_page_id'] ?? null ) === $legacyPageId
                && ( $document['state'] ?? '' ) === $cutoverState
            ) {
                return true;
            }
        }

        return false;
    }

    public static function rows(array $documents, array $legacy, array $shadowed, array $resolved): array
    {
        $byLegacy = [];
        foreach ($documents as $document) {
            $legacyId = $document['legacy_page_id'] ?? null;
            if (is_int($legacyId)) {
                $byLegacy[$legacyId] = $document;
            }
        }

        $home = self::homeDocument($documents);
        $homeAdopted = $home !== null && self::isAdopted($home);

        $rows = [self::homeRow($home, $shadowed, $resolved)];
        $taken = [];

        foreach ($legacy as $page) {
            $document = $byLegacy[(int) $page['id']] ?? null;
            if ($document !== null) {
                $taken[(int) $document['id']] = true;
            }
            $rows[] = self::legacyRow($page, $document, $shadowed, $resolved, $homeAdopted);
        }

        foreach ($documents as $document) {
            if (isset($taken[(int) $document['id']])) {
                continue;
            }
            $rows[] = self::documentRow($document, $shadowed, $resolved);
        }

        return $rows;
    }

    public static function problems(array $rows): array
    {
        $problems = [];

        foreach ($rows as $row) {
            $issue = (string) ( $row['issue'] ?? self::OK );
            if ($issue === self::OK) {
                continue;
            }

            $problems[] = [
                'page' => (string) ( $row['page'] ?? '' ),
                'issue' => $issue,
                'hint' => self::hint($issue, (string) ( $row['hintArg'] ?? '' )),
            ];
        }

        return $problems;
    }

    public static function hint(string $issue, string $argument = ''): string
    {
        $hint = self::HINTS[$issue] ?? '';

        return str_contains($hint, '%s') ? sprintf($hint, $argument) : $hint;
    }

    public static function slugOf(array $document): ?string
    {
        $slug = $document['slug'] ?? null;

        return is_string($slug) && $slug !== '' ? $slug : null;
    }

    public static function draftSlugOf(array $document): ?string
    {
        $slug = $document['draft_slug'] ?? null;

        return is_string($slug) && $slug !== '' ? $slug : null;
    }

    private static function homeRow(?array $home, array $shadowed, array $resolved): array
    {
        if ($home === null) {
            return self::row('home', '/', self::HOME_SLUG, null, self::HOME_MISSING, '');
        }

        $state = self::state($home, $shadowed, $resolved);
        if (self::slugOf($home) !== self::HOME_SLUG) {
            $state = ['issue' => self::HOME_NOT_ADOPTED, 'hintArg' => ''];
        }

        return self::row('home', '/', self::HOME_SLUG, $home, $state['issue'], $state['hintArg']);
    }

    private static function legacyRow(
        array $page,
        ?array $document,
        array $shadowed,
        array $resolved,
        bool $homeAdopted = false,
    ): array {
        $route = self::stringOf($page, 'route');
        $slug = self::stringOf($page, 'slug');

        if ($document === null) {
            $isHome = $slug === self::HOME_SLUG;

            // An adopted home document owns "/" whether or not this row was
            // ever linked to it, so the row is inert, not a problem.
            $issue = match (true) {
                $isHome && $homeAdopted => self::OK,
                $isHome => self::LEGACY_HOME,
                default => self::NO_DOCUMENT,
            };

            return self::row('legacy', $route, $slug !== '' ? $slug : '—', null, $issue, $route);
        }

        $state = self::state($document, $shadowed, $resolved);
        $address = self::slugOf($document);

        return self::row(
            'legacy',
            $address === null ? $route : $route . ' -> /' . $address,
            $slug !== '' ? $slug : '—',
            $document,
            $state['issue'],
            $state['hintArg'],
        );
    }

    private static function documentRow(array $document, array $shadowed, array $resolved): array
    {
        $slug = self::slugOf($document) ?? self::draftSlugOf($document);
        $state = self::state($document, $shadowed, $resolved);

        return self::row(
            'page',
            $slug === null ? '(no address)' : '/' . $slug,
            $slug ?? '—',
            $document,
            $state['issue'],
            $state['hintArg'],
        );
    }

    private static function state(array $document, array $shadowed, array $resolved): array
    {
        $slug = self::slugOf($document);
        $hasPublished = ( $document['has_published'] ?? false ) === true;
        $publishedAt = $document['published_at'] ?? null;

        if (!$hasPublished) {
            $missingSlug = $slug === null && self::draftSlugOf($document) === null;

            return ['issue' => $missingSlug ? self::NO_SLUG : self::DRAFT_ONLY, 'hintArg' => ''];
        }

        if ($publishedAt === null || $publishedAt === '') {
            return ['issue' => self::NO_PUBLISHED_AT, 'hintArg' => ''];
        }

        if ($slug === null) {
            return ['issue' => self::NO_SLUG, 'hintArg' => ''];
        }

        if (in_array($slug, $shadowed, true)) {
            return ['issue' => self::SHADOWED, 'hintArg' => '/' . $slug];
        }

        if (( $resolved[$slug] ?? null ) !== (int) $document['id']) {
            return ['issue' => self::STALE_MAP, 'hintArg' => ''];
        }

        return ['issue' => self::OK, 'hintArg' => ''];
    }

    private static function row(
        string $kind,
        string $page,
        string $slug,
        ?array $document,
        string $issue,
        string $hintArg,
    ): array {
        $published = '—';
        if ($document !== null) {
            $published = ( $document['has_published'] ?? false ) === true
                ? ( ( $document['published_at'] ?? null ) === null ? 'no date' : 'yes' )
                : 'no';
        }

        return [
            'kind' => $kind,
            'page' => $page,
            'slug' => $slug,
            'document' => $document === null ? '—' : (string) $document['id'],
            'sections' => $document === null ? '—' : (string) ( $document['sections'] ?? 0 ),
            'published' => $published,
            'serves' => $issue === self::OK ? 'yes' : 'no',
            'issue' => $issue,
            'hintArg' => $hintArg,
        ];
    }

    private static function stringOf(array $source, string $key): string
    {
        $value = $source[$key] ?? '';

        return is_string($value) ? $value : '';
    }
}
