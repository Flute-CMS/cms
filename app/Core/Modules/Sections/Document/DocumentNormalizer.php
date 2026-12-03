<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Document;

use Flute\Core\Modules\Sections\Fields\SettingsValidator;
use Flute\Core\Modules\Sections\Renderer\ShellPlacement;
use Flute\Core\Modules\Sections\Sections\SectionRegistry;
use Flute\Core\Modules\Sections\Support\CustomCssSanitizer;

/**
 * Normalize snapshot document before EVERY write.
 * Two policies: known section — strict schema + drop unknown keys;
 * unknown type — opaque structure, leave keys/values alone
 * (module removed — settings are not lost). Duplicate id = reject.
 *
 * Documents below VERSION are upgraded leniently (v2 `slots` → `children`):
 * an old snapshot must stay saveable, so upgrade drops what no longer fits
 * instead of failing the write. New writes are strict.
 */
final class DocumentNormalizer
{
    public const VERSION = 3;
    public const READABLE_VERSIONS = [1, 2, 3];
    public const MAX_SECTIONS = 50;
    public const MAX_ZONE_SECTIONS = 25;
    public const MAX_NODES = 120;
    public const MAX_DEPTH = 4;
    public const MAX_CHILDREN = 24;
    public const MAX_ITEMS = 50;
    public const MAX_JSON_BYTES = 262_144;
    public const TITLE_MAX = 190;
    private const SLUG_PATTERN = '/^[a-z0-9](?:[a-z0-9-]{0,62}[a-z0-9])?$/';
    private const ID_PATTERN = '/^[A-Za-z0-9_\-]{1,40}$/';

    private readonly SettingsValidator $validator;

    /** v2 and older: children came from `slots` and unfit ones are dropped, not rejected. */
    private bool $upgrading = false;

    /** @var array<string, array{max: int, item?: string}> caps hit by the document being normalized */
    private array $limits = [];

    public function __construct(
        private readonly SectionRegistry $registry,
    ) {
        $this->validator = new SettingsValidator();
    }

    /**
     * @return array normalized document
     * @throws SectionDocumentException
     */
    /** A field that must be text: an array or an object reads as empty, never as "Array" with a warning. */
    public static function text(mixed $value): string
    {
        return is_string($value) || is_int($value) || is_float($value) ? (string) $value : '';
    }

    public function normalize(array $doc): array
    {
        $this->openVersion($doc);

        $errors = [];
        $meta = is_array($doc['meta'] ?? null) ? $doc['meta'] : [];
        $seo = is_array($meta['seo'] ?? null) ? $meta['seo'] : [];
        $cleanMeta = [
            'title' => mb_substr(trim(self::text($meta['title'] ?? null)), 0, self::TITLE_MAX),
            'slug' => $this->normalizeSlug($meta['slug'] ?? null, $errors),
            'seo' => PageSeo::clean($seo),
        ];

        $pageCss = NodeSkin::css($meta['css'] ?? null, CustomCssSanitizer::MAX_PAGE, 'meta.css', $errors);
        if ($pageCss !== '') {
            $cleanMeta['css'] = $pageCss;
        }

        $clean = [
            'version' => self::VERSION,
            'meta' => $cleanMeta,
            'sections' => $this->normalizeSections($doc, $errors),
        ];

        foreach (ShellPlacement::misplaced($clean['sections'], $this->registry) as $path) {
            $errors["{$path}.type"] = 'shell_only';
        }

        if ($errors !== []) {
            throw SectionDocumentException::of($errors, $this->limits);
        }

        return $this->assertSize($this->withTranslations($clean, $doc));
    }

    private function withTranslations(array $clean, array $doc): array
    {
        $i18n = DocumentTranslations::cleanFor($clean, $doc[DocumentTranslations::KEY] ?? null, $this->registry);

        if ($i18n !== []) {
            $clean[DocumentTranslations::KEY] = $i18n;
        }

        return $clean;
    }

    /**
     * Zone document: same sections pipeline, but no meta: zones have no slug or seo, and the key comes from ZoneRegistry.
     *
     * @return array normalized document {version, sections}
     * @throws SectionDocumentException
     */
    public function normalizeZone(array $doc): array
    {
        $this->openVersion($doc);

        if (count(is_array($doc['sections'] ?? null) ? $doc['sections'] : []) > self::MAX_ZONE_SECTIONS) {
            throw SectionDocumentException::tooMany('sections', self::MAX_ZONE_SECTIONS);
        }

        $errors = [];
        $clean = ['version' => self::VERSION, 'sections' => $this->normalizeSections($doc, $errors)];

        if ($errors !== []) {
            throw SectionDocumentException::of($errors, $this->limits);
        }

        $clean = $this->withTranslations($clean, $doc);

        return $this->assertSize($clean);
    }

    /**
     * @param array<string, string> $errors accumulated by reference
     * @return list<array<array-key, mixed>> normalized sections (unknown types
     *         kept opaque, no string-key guarantee)
     * @throws SectionDocumentException on fatal limits
     */
    private function normalizeSections(array $doc, array &$errors): array
    {
        $sections = is_array($doc['sections'] ?? null) ? $doc['sections'] : [];
        if (count($sections) > self::MAX_SECTIONS) {
            throw SectionDocumentException::tooMany('sections', self::MAX_SECTIONS);
        }

        $seenIds = [];
        $cleanSections = [];
        foreach (array_values($sections) as $i => $entry) {
            $clean = $this->normalizeEntry($entry, "sections.{$i}", $errors, $seenIds, 1);
            if ($clean !== null) {
                $cleanSections[] = $clean;
            }
        }

        self::assertSystemUnique($cleanSections, $errors);

        return $cleanSections;
    }

    /** @param array<string, string> $errors */
    private static function assertSystemUnique(array $sections, array &$errors): void
    {
        $seen = [];

        foreach ($sections as $entry) {
            if (empty($entry['system'])) {
                continue;
            }
            $type = self::text($entry['type'] ?? null);
            if (isset($seen[$type])) {
                $errors['sections'] = 'duplicate';

                return;
            }
            $seen[$type] = true;
        }
    }

    /**
     * @param array<string, string> $errors
     * @param array<string, true> $seenIds
     */
    private function normalizeEntry(
        mixed $entry,
        string $path,
        array &$errors,
        array &$seenIds,
        int $depth,
    ): ?array {
        if (!is_array($entry)) {
            $errors[$path] = 'invalid';

            return null;
        }

        $id = self::text($entry['id'] ?? null);
        if (preg_match(self::ID_PATTERN, $id) !== 1) {
            $errors["{$path}.id"] = 'invalid';

            return null;
        }
        if (isset($seenIds[$id])) {
            // duplicates are NOT silently fixed: would break selection/undo/postMessage
            $errors["{$path}.id"] = 'duplicate';

            return null;
        }
        $seenIds[$id] = true;
        // Before the subtree is validated: per-level caps alone multiply to far more nodes than this.
        if (count($seenIds) > self::MAX_NODES) {
            throw SectionDocumentException::tooMany('sections', self::MAX_NODES);
        }

        if (isset($entry['type']) && !is_string($entry['type'])) {
            $errors["{$path}.type"] = 'invalid';

            return null;
        }
        $type = (string) ( $entry['type'] ?? '' );
        $sectionClass = $this->registry->get($type);
        if ($sectionClass === null) {
            unset($entry['system']);

            return $entry; // unknown type: keep as-is, no key normalization
        }

        $fromVersion = (int) ( $entry['schemaVersion'] ?? 1 );
        $current = $sectionClass::schemaVersion();
        if ($fromVersion > $current) {
            $errors["{$path}.schemaVersion"] = 'unknown';

            return null;
        }

        $settings = is_array($entry['settings'] ?? null) ? $entry['settings'] : [];
        if ($fromVersion < $current) {
            $settings = $sectionClass::migrateSettings($settings, $fromVersion);
        }

        $variant = NodeAttributes::variant($entry, $sectionClass, $path);

        // Opaque settings (legacy widget) belong to the converter: no schema and no dropped keys; the structure still normalizes.
        if (!$sectionClass::opaqueSettings()) {
            try {
                $settings = $this->validator->validate($settings, $sectionClass::fields());
            } catch (SectionDocumentException $e) {
                foreach ($e->errors as $key => $code) {
                    $errors["{$path}.settings.{$key}"] = $code;
                }
                foreach ($e->limits as $key => $limit) {
                    $this->limits["{$path}.settings.{$key}"] = $limit;
                }

                return null;
            }
        }

        $hidden = $entry['hidden'] ?? false; // @mago-expect analysis:mixed-assignment — raw snapshot document

        return (
            [
                'id' => $id,
                'type' => $type,
                'schemaVersion' => $current,
                'variant' => $variant,
                'settings' => $settings,
                'hidden' => is_scalar($hidden) ? (bool) $hidden : false,
            ]
            + NodeAttributes::of($entry, $sectionClass)
            + NodeSkin::of($entry, $path, $errors)
            + $this->childrenOf($entry, $sectionClass, $path, $errors, $seenIds, $depth)
        );
    }

    /**
     * Children of a known section. A leaf with children, a child
     * the parent does not accept and depth past MAX_DEPTH are validation errors —
     * except while upgrading a v2 snapshot, where the offending children are
     * dropped so an old document stays writable.
     *
     * @param class-string<\Flute\Core\Modules\Sections\Sections\Section> $sectionClass
     * @param array<string, string> $errors
     * @param array<string, true> $seenIds
     */
    private function childrenOf(
        array $entry,
        string $sectionClass,
        string $path,
        array &$errors,
        array &$seenIds,
        int $depth,
    ): array {
        $raw = $entry[TreePath::CHILDREN] ?? $entry['slots'] ?? null;
        if (!is_array($raw) || $raw === []) {
            return [];
        }

        $accepts = $sectionClass::accepts() !== [];
        $cap = min($sectionClass::maxChildren() ?? self::MAX_CHILDREN, self::MAX_CHILDREN);

        if (!$accepts || $depth >= self::MAX_DEPTH || count($raw) > $cap) {
            if (!$this->upgrading) {
                $errors["{$path}.children"] = match (true) {
                    !$accepts => 'nested',
                    $depth >= self::MAX_DEPTH => 'too_deep',
                    default => 'too_many',
                };
                if ($accepts && $depth < self::MAX_DEPTH) {
                    $this->limits["{$path}.children"] = ['max' => $cap];
                }
            }

            return [];
        }

        $clean = [];
        foreach (array_values($raw) as $i => $child) {
            $childPath = "{$path}.children.{$i}";
            $type = is_array($child) ? self::text($child['type'] ?? null) : '';

            if (!$sectionClass::acceptsChild($type)) {
                if (!$this->upgrading) {
                    $errors["{$childPath}.type"] = 'not_allowed';
                }

                continue;
            }

            $node = $this->normalizeEntry($child, $childPath, $errors, $seenIds, $depth + 1);
            if ($node !== null) {
                $clean[] = $node;
            }
        }

        return $clean === [] ? [] : [TreePath::CHILDREN => $clean];
    }

    private function openVersion(array $doc): void
    {
        $version = $doc['version'] ?? null;

        if (!in_array($version, self::READABLE_VERSIONS, true)) {
            throw SectionDocumentException::of(['version' => 'unsupported']);
        }

        $this->upgrading = $version !== self::VERSION;
        $this->limits = [];
    }

    /**
     * Snapshot size limit: oversize is a validation error, not a silent truncate.
     *
     * @throws SectionDocumentException
     */
    private function assertSize(array $clean): array
    {
        $encoded = json_encode($clean, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($encoded === false || strlen($encoded) > self::MAX_JSON_BYTES) {
            throw SectionDocumentException::of(['document' => 'too_large']);
        }

        return $clean;
    }

    /** @param array<string, string> $errors */
    private function normalizeSlug(mixed $slug, array &$errors): ?string
    {
        if ($slug === null || $slug === '') {
            return null;
        }
        if (!is_string($slug)) { // meta[slug][]=x → array; do not cast to (string) "Array"
            $errors['meta.slug'] = 'invalid';

            return null;
        }
        $slug = strtolower(trim((string) $slug));
        if (preg_match(self::SLUG_PATTERN, $slug) !== 1) {
            $errors['meta.slug'] = 'invalid';

            return null;
        }

        return $slug;
    }
}
