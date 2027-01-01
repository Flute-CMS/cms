<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Document;

use Flute\Core\Localization\LocaleText;
use Flute\Core\Modules\Sections\Fields\Field;
use Flute\Core\Modules\Sections\Sections\SectionContext;
use Flute\Core\Modules\Sections\Sections\SectionRegistry;
use Flute\Core\Modules\Sections\Support\RichTextSanitizer;

/**
 * Other languages of a document's texts: `doc.i18n = {locale: {"<node>:<path>": {t, h, ai?}}}`.
 * The document itself holds the source language; an entry replaces one text field
 * (text, textarea, rich text, their repeater rows, the page title and SEO) for
 * visitors of that locale. `h` is a short hash of the source text the entry was
 * made from — a different source now means the entry is stale (still shown, flagged
 * for review); `ai` marks a machine translation nobody has checked yet.
 * Rides with the draft: published together with it, never on its own.
 */
final class DocumentTranslations
{
    public const KEY = 'i18n';

    public const META = '@meta';

    public const MAX_TEXT = 4000;

    private const TEXT_TYPES = [Field::TEXT, Field::TEXTAREA, Field::RICHTEXT];

    private const META_PATHS = ['title', 'seo.title', 'seo.description'];

    /** Studio review: the editor's canvas shows this locale; null = the source. */
    private static ?string $forced = null;

    public static function force(?string $locale): void
    {
        self::$forced = $locale;
    }

    /** Which overlay a render uses: the visitor's language, inside the editor only a forced one. */
    public static function localeFor(SectionContext $ctx): ?string
    {
        return $ctx->isPreview() ? self::$forced : LocaleText::currentLocale();
    }

    /**
     * The language a document is written in: its texts' script, else the site default.
     *
     * @mago-ignore analysis:less-specific-nested-argument-type — untyped JSON / container data, narrowed where read
     */
    public static function sourceOf(array $texts): string
    {
        $sample = mb_substr(implode(' ', array_column($texts, 'text')), 0, 4000);

        return LocaleText::scriptLocale(strip_tags($sample), LocaleText::locales()) ?? LocaleText::defaultLocale();
    }

    public static function hash(string $text): string
    {
        return substr(md5(trim($text)), 0, 8);
    }

    /**
     * Every translatable text of the document, source language.
     *
     * @return array<string, array{text: string, format: string, node: string}> key => text
     *
     * @mago-ignore analysis:mixed-assignment — untyped document JSON, narrowed where read
     */
    public static function texts(array $doc, SectionRegistry $registry): array
    {
        $out = [];
        $meta = is_array($doc['meta'] ?? null) ? $doc['meta'] : [];

        foreach (self::META_PATHS as $path) {
            $value = self::get($meta, $path);
            if (is_string($value) && trim($value) !== '') {
                $out[self::META . ':' . $path] = ['text' => $value, 'format' => 'text', 'node' => self::META];
            }
        }

        TreePath::walk($doc, static function (array $node) use ($registry, &$out): void {
            $id = (string) ( $node['id'] ?? '' );
            $class = $registry->get((string) ( $node['type'] ?? '' ));
            $settings = is_array($node['settings'] ?? null) ? $node['settings'] : [];

            if ($id === '' || $class === null || $class::opaqueSettings()) {
                return;
            }

            foreach (self::fieldTexts($class::fields(), $settings, '') as $path => $row) {
                $out[$id . ':' . $path] = ['text' => $row['text'], 'format' => $row['format'], 'node' => $id];
            }
        });

        return $out;
    }

    /**
     * The document as $locale reads it: entries laid over their fields, the overlay removed.
     * An entry whose field is gone is skipped. With $registry, only translatable texts are laid
     * over: a stored document may predate the normalizer's rules.
     *
     * @mago-ignore analysis:mixed-assignment — untyped document JSON, narrowed where read
     */
    public static function localize(array $doc, ?string $locale, ?SectionRegistry $registry = null): array
    {
        $overlay = $locale !== null && is_array($doc[self::KEY][$locale] ?? null) ? $doc[self::KEY][$locale] : [];
        unset($doc[self::KEY]);

        if ($overlay !== [] && $registry !== null) {
            $overlay = array_intersect_key($overlay, self::texts($doc, $registry));
        }

        if ($overlay === []) {
            return $doc;
        }

        $byNode = [];
        foreach ($overlay as $key => $entry) {
            [$node, $path] = self::split((string) $key);
            $text = is_array($entry) ? $entry['t'] ?? null : null;
            if ($node !== '' && is_string($text) && $text !== '') {
                $byNode[$node][$path] = $text;
            }
        }

        foreach ($byNode[self::META] ?? [] as $path => $text) {
            if (is_array($doc['meta'] ?? null) && is_string(self::get($doc['meta'], $path))) {
                $doc['meta'] = self::set($doc['meta'], $path, $text);
            }
        }

        if (is_array($doc['sections'] ?? null)) {
            $doc['sections'] = self::overlayNodes($doc['sections'], $byNode);
        }

        return $doc;
    }

    /**
     * What may be stored: site locales only, keys of texts that exist, non-empty strings
     * within the length cap. $sanitize(nodeId, path, text) returns the value as its field
     * would store it (rich text cleaned), or null to drop the entry.
     *
     * @param list<string> $locales
     * @param callable(string, string, string): ?string $sanitize
     *
     * @mago-ignore analysis:mixed-assignment,redundant-cast — untyped document JSON, narrowed where read
     */
    public static function clean(mixed $raw, array $texts, array $locales, callable $sanitize): array
    {
        $out = [];

        foreach (is_array($raw) ? $raw : [] as $locale => $entries) {
            if (!in_array($locale, $locales, true) || !is_array($entries)) {
                continue;
            }

            foreach ($entries as $key => $entry) {
                $key = (string) $key;
                $text = is_array($entry) && is_string($entry['t'] ?? null) ? trim($entry['t']) : '';

                if (!isset($texts[$key]) || $text === '' || mb_strlen($text) > self::MAX_TEXT) {
                    continue;
                }

                [$node, $path] = self::split($key);
                $clean = $sanitize($node, $path, $text);
                if ($clean === null || $clean === '') {
                    continue;
                }

                $row = ['t' => $clean, 'h' => is_string($entry['h'] ?? null) ? substr($entry['h'], 0, 8) : ''];
                if (!empty($entry['ai'])) {
                    $row['ai'] = 1;
                }
                $out[(string) $locale][$key] = $row;
            }
        }

        ksort($out);

        return $out;
    }

    /**
     * The normalizer's door: the stored overlay of an already-normalized document,
     * each value cleaned the way its own field is (rich text sanitized, caps kept).
     */
    public static function cleanFor(array $doc, mixed $raw, SectionRegistry $registry): array
    {
        if (!is_array($raw) || $raw === []) {
            return [];
        }

        $nodes = [];
        TreePath::walk($doc, static function (array $node) use (&$nodes): void {
            $nodes[(string) ( $node['id'] ?? '' )] = (string) ( $node['type'] ?? '' );
        });

        $sanitize = static function (string $node, string $path, string $text) use ($nodes, $registry): ?string {
            if ($node === self::META) {
                return mb_substr(trim(strip_tags($text)), 0, $path === 'seo.description' ? 300 : 190);
            }

            $class = $registry->get($nodes[$node] ?? '');
            $field = $class === null ? null : self::fieldAt($class::fields(), $path);
            $max = $field?->maxLength();

            if ($field === null || $max !== null && mb_strlen($text) > $max) {
                return null;
            }

            return $field->type() === Field::RICHTEXT ? RichTextSanitizer::sanitize($text) : $text;
        };

        return self::clean($raw, self::texts($doc, $registry), LocaleText::locales(), $sanitize);
    }

    /** @param array<Field> $fields */
    private static function fieldAt(array $fields, string $path): ?Field
    {
        $parts = explode('.', $path);

        foreach ($fields as $field) {
            if ($field->key() !== $parts[0]) {
                continue;
            }

            if (count($parts) === 1) {
                return $field;
            }

            return count($parts) === 3 ? self::fieldAt($field->subFields(), $parts[2]) : null;
        }

        return null;
    }

    /**
     * Entries written without a source hash (`h` = '') get the hash of the source text
     * as it is stored now — for documents built outside the editor (starters).
     *
     * @mago-ignore analysis:mixed-assignment,mixed-array-assignment — untyped document JSON, narrowed where read
     */
    public static function stamp(array $doc, SectionRegistry $registry): array
    {
        $texts = self::texts($doc, $registry);

        foreach (is_array($doc[self::KEY] ?? null) ? $doc[self::KEY] : [] as $locale => $entries) {
            foreach (is_array($entries) ? $entries : [] as $key => $entry) {
                if (is_array($entry) && ( $entry['h'] ?? '' ) === '' && isset($texts[$key])) {
                    $doc[self::KEY][$locale][$key]['h'] = self::hash($texts[$key]['text']);
                }
            }
        }

        return $doc;
    }

    /** `ai` | `stale` | `ok` for a stored entry against today's source text. */
    public static function state(array $entry, string $source): string
    {
        if (( $entry['h'] ?? '' ) !== self::hash($source)) {
            return 'stale';
        }

        return empty($entry['ai']) ? 'ok' : 'ai';
    }

    /** @return array{0: string, 1: string} node id, field path */
    public static function split(string $key): array
    {
        $at = strpos($key, ':');

        return $at === false ? ['', ''] : [substr($key, 0, $at), substr($key, $at + 1)];
    }

    /**
     * Dotted path read: `items.2.answer`.
     *
     * @mago-ignore analysis:mixed-assignment — untyped document JSON, narrowed where read
     */
    public static function get(array $data, string $path): mixed
    {
        foreach (explode('.', $path) as $part) {
            if (!is_array($data) || !array_key_exists($part, $data)) {
                return null;
            }
            $data = $data[$part];
        }

        return $data;
    }

    public static function set(array $data, string $path, string $value): array
    {
        $parts = explode('.', $path, 2);

        if (count($parts) === 1) {
            $data[$path] = $value;

            return $data;
        }

        [$head, $rest] = $parts;

        if (!is_array($data[$head] ?? null)) {
            return $data;
        }

        $data[$head] = self::set($data[$head], $rest, $value);

        return $data;
    }

    /**
     * @param array<Field> $fields
     * @return array<string, array{text: string, format: string}>
     *
     * @mago-ignore analysis:mixed-assignment — untyped document JSON, narrowed where read
     */
    private static function fieldTexts(array $fields, array $settings, string $prefix): array
    {
        $out = [];

        foreach ($fields as $field) {
            $value = $settings[$field->key()] ?? null;

            if ($field->type() === Field::REPEATER && is_array($value)) {
                foreach (array_values($value) as $i => $row) {
                    if (is_array($row)) {
                        $out += self::fieldTexts($field->subFields(), $row, $prefix . $field->key() . '.' . $i . '.');
                    }
                }
            } elseif (
                in_array($field->type(), self::TEXT_TYPES, true)
                && !$field->isLiteral()
                && is_string($value)
                && trim($value) !== ''
            ) {
                $format = $field->type() === Field::RICHTEXT ? 'html' : 'text';
                $out[$prefix . $field->key()] = ['text' => $value, 'format' => $format];
            }
        }

        return $out;
    }

    /**
     * @param array<string, array<string, string>> $byNode
     *
     * @mago-ignore analysis:mixed-assignment — untyped document JSON, narrowed where read
     */
    private static function overlayNodes(array $nodes, array $byNode): array
    {
        foreach ($nodes as $i => $node) {
            if (!is_array($node)) {
                continue;
            }

            $id = (string) ( $node['id'] ?? '' );
            if (isset($byNode[$id]) && is_array($node['settings'] ?? null)) {
                foreach ($byNode[$id] as $path => $text) {
                    if (is_string(self::get($node['settings'], $path))) {
                        $node['settings'] = self::set($node['settings'], $path, $text);
                    }
                }
            }

            if (is_array($node[TreePath::CHILDREN] ?? null)) {
                $node[TreePath::CHILDREN] = self::overlayNodes($node[TreePath::CHILDREN], $byNode);
            }

            $nodes[$i] = $node;
        }

        return $nodes;
    }
}
