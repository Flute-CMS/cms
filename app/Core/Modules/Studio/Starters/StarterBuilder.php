<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Starters;

use Flute\Core\Modules\Sections\Document\DocumentNormalizer;
use Flute\Core\Modules\Sections\Document\DocumentTranslations;
use Flute\Core\Modules\Sections\Fields\Field;
use Flute\Core\Modules\Sections\Recipe\RecipeSchema;
use Flute\Core\Modules\Sections\Sections\SectionRegistry;

/**
 * A starter definition → page documents for this site. Pure: everything it needs
 * to know about the site comes in `$env` (StarterApplier::environment()): language, payments, server blocks, slugs, block types.
 * A page or block `needs`: one condition or a list that must all hold (`store`, `block:<type>`, `source:<key>`; `!` negates).
 * A block may carry `layout` / `style` axes and, for containers, `children` (entries of the same shape).
 * A server field set to `@server` gets the site's first server of the starter's game (forStarter()).
 * Links in the copy are roles: `@servers` → that page's address, `@store` → top-up, anything else → home.
 */
final class StarterBuilder
{
    public const STORE_URL = '/lk';

    private const SERVERS = '@servers';

    private const SERVER = '@server';

    private const EXTRA = '@servers-extra';

    private const ROW = 'layout.row';

    public function __construct(
        private readonly SectionRegistry $registry,
    ) {
    }

    /**
     * @param array<string, mixed> $starter
     * @param array<string, mixed> $env
     * @return list<array{role: string, slug: string, title: string, doc: array}>
     */
    public function pages(array $starter, array $env): array
    {
        $env = self::forStarter($starter, $env);
        $out = [];

        foreach (self::included($starter, $env) as $page) {
            $role = (string) $page['role'];
            $out[] = [
                'role' => $role,
                'slug' => self::slugOf($role, $env),
                'title' => StarterCatalog::pick($page['title'] ?? '', (string) $env['base']),
                'doc' => $this->doc($page, $env),
            ];
        }

        return $out;
    }

    /**
     * `@server` in a server field = this site's first server of the starter's game (`mods`: game keys, in order).
     *
     * @mago-ignore analysis:mixed-assignment — untyped JSON / container data, narrowed where read
     */
    public static function forStarter(array $starter, array $env): array
    {
        $servers = is_array($env['gameServers'] ?? null) ? $env['gameServers'] : [];
        $env['server'] = 0;

        foreach (is_array($starter['mods'] ?? null) ? $starter['mods'] : [] as $mod) {
            if (is_string($mod) && is_int($servers[$mod] ?? null)) {
                $env['server'] = $servers[$mod];
                break;
            }
        }

        return $env;
    }

    /**
     * Pages this site gets: those whose `needs` hold (a donate page only when payments are on).
     *
     * @return list<array<string, mixed>>
     *
     * @mago-ignore analysis:less-specific-nested-return-statement — untyped JSON / container data, narrowed where read
     */
    public static function included(array $starter, array $env): array
    {
        return array_values(array_filter(
            is_array($starter['pages'] ?? null) ? $starter['pages'] : [],
            static fn(mixed $page): bool => (
                is_array($page)
                && is_string($page['role'] ?? null)
                && self::satisfied($page['needs'] ?? null, $env)
            ),
        ));
    }

    /**
     * Every condition holds; an unknown one never does, so a typo hides the page instead of showing it broken.
     *
     * @mago-ignore analysis:mixed-assignment — untyped JSON / container data, narrowed where read
     */
    public static function satisfied(mixed $needs, array $env): bool
    {
        $blocks = is_array($env['blocks'] ?? null) ? $env['blocks'] : [];
        $sources = is_array($env['sources'] ?? null) ? $env['sources'] : [];

        foreach (is_array($needs) ? $needs : ( $needs === null || $needs === '' ? [] : [$needs] ) as $need) {
            $need = is_string($need) ? $need : '';
            $ok = match (true) {
                $need === 'store' => !empty($env['store']),
                str_starts_with($need, 'block:') => in_array(substr($need, 6), $blocks, true),
                str_starts_with($need, '!block:') => !in_array(substr($need, 7), $blocks, true),
                str_starts_with($need, 'source:') => in_array(substr($need, 7), $sources, true),
                str_starts_with($need, '!source:') => !in_array(substr($need, 8), $sources, true),
                default => false,
            };

            if (!$ok) {
                return false;
            }
        }

        return true;
    }

    /**
     * What the page asks for and this site lacks — blocks and data sources a `block:` / `source:` condition
     * waits for, and block types not registered — named by the entry's `label` (`{ru, en}`) when it has one.
     *
     * @return list<string>
     *
     * @mago-ignore analysis:mixed-assignment — untyped JSON / container data, narrowed where read
     */
    public static function missing(array $page, array $env): array
    {
        $blocks = is_array($env['blocks'] ?? null) ? $env['blocks'] : [];
        $out = [];

        foreach (self::flatten(is_array($page['sections'] ?? null) ? $page['sections'] : []) as $section) {
            $needs = $section['needs'] ?? [];
            $type = is_string($section['type'] ?? null) ? $section['type'] : '';
            $lacks = [];

            foreach (is_array($needs) ? $needs : [$needs] as $need) {
                if (
                    is_string($need)
                    && preg_match('/^(?:block|source):(.+)$/', $need, $m) === 1
                    && !self::satisfied($need, $env)
                ) {
                    $lacks[] = $m[1];
                }
            }

            if ($type !== '' && !str_starts_with($type, '@') && !in_array($type, $blocks, true)) {
                $lacks[] = $type;
            }

            if ($lacks !== []) {
                $label = StarterCatalog::pick($section['label'] ?? '', (string) ( $env['base'] ?? 'en' ));
                array_push($out, ...$label !== '' ? [$label] : $lacks);
            }
        }

        return array_values(array_unique($out));
    }

    /**
     * Every entry, containers before their children.
     *
     * @return list<array<string, mixed>>
     *
     * @mago-ignore analysis:mixed-assignment — untyped JSON / container data, narrowed where read
     */
    private static function flatten(array $entries): array
    {
        $out = [];

        foreach ($entries as $entry) {
            if (is_array($entry)) {
                $out[] = $entry;
                array_push($out, ...self::flatten(is_array($entry['children'] ?? null) ? $entry['children'] : []));
            }
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $page
     *
     * @mago-ignore analysis:less-specific-argument,mixed-assignment — untyped JSON / container data, narrowed where read
     */
    public function doc(array $page, array $env): array
    {
        $role = (string) $page['role'];
        $i18n = [];
        $doc = [
            'version' => DocumentNormalizer::VERSION,
            'meta' => [
                'title' => $this->text($page['title'] ?? '', DocumentTranslations::META . ':title', $env, $i18n),
                'slug' => self::slugOf($role, $env),
                'seo' => [
                    'description' => $this->text(
                        $page['description'] ?? '',
                        DocumentTranslations::META . ':seo.description',
                        $env,
                        $i18n,
                    ),
                ],
            ],
            'sections' => [],
        ];

        $n = 0;
        $doc['sections'] = $this->nodes(
            is_array($page['sections'] ?? null) ? $page['sections'] : [],
            'st_' . str_replace('-', '_', $role) . '_',
            $n,
            $env,
            $i18n,
        );

        if ($i18n !== []) {
            $doc[DocumentTranslations::KEY] = $i18n;
        }

        return $doc;
    }

    /**
     * `@servers` becomes the site's server block (dropped without one), `@servers-extra` the other server blocks.
     *
     * @return list<array<string, mixed>>
     *
     * @mago-ignore analysis:invalid-return-statement,less-specific-return-statement,mixed-array-access — untyped JSON / container data, narrowed where read
     */
    private function expand(array $section, array $env): array
    {
        $type = (string) ( $section['type'] ?? '' );

        if ($type === self::SERVERS) {
            $servers = (string) ( $env['servers'] ?? '' );

            return $servers === '' ? [] : [['type' => $servers] + $section];
        }

        if ($type !== self::EXTRA) {
            return [$section];
        }

        return array_values(array_map(
            static fn(array $extra): array => ['type' => $extra['type'], 'settings' => ['title' => $extra['title']]],
            is_array($env['extra'] ?? null) ? $env['extra'] : [],
        ));
    }

    /**
     * Entries whose `needs` hold, as document nodes. A container whose children all fell away is dropped,
     * a row left with one child gives way to it: a starter stays laid out on a site that lacks some modules.
     *
     * @param array<string, array<string, array{t: string, h: string}>> $i18n
     * @return list<array<string, mixed>>
     *
     * @mago-ignore analysis:mixed-assignment,reference-constraint-violation — untyped JSON / container data, narrowed where read
     */
    private function nodes(array $entries, string $prefix, int &$n, array $env, array &$i18n): array
    {
        $out = [];

        foreach ($entries as $entry) {
            if (!is_array($entry) || !self::satisfied($entry['needs'] ?? null, $env)) {
                continue;
            }

            foreach ($this->expand($entry, $env) as $block) {
                $node = $this->node($prefix . ++$n, $block, $env, $i18n);

                if ($node !== null && is_array($block['children'] ?? null)) {
                    $node['children'] = $this->nodes($block['children'], $prefix, $n, $env, $i18n);

                    if ($node['children'] === []) {
                        continue;
                    }

                    if (count($node['children']) === 1 && $node['type'] === self::ROW) {
                        $node = $node['children'][0];
                    }
                }

                if ($node !== null) {
                    $out[] = $node;
                }
            }
        }

        return $out;
    }

    /**
     * @param array<string, array<string, array{t: string, h: string}>> $i18n
     *
     * @mago-ignore analysis:mixed-assignment,reference-constraint-violation — untyped JSON / container data, narrowed where read
     */
    private function node(string $id, array $block, array $env, array &$i18n): ?array
    {
        $type = (string) ( $block['type'] ?? '' );
        $class = $this->registry->get($type);

        if ($class === null) {
            return null;
        }

        $raw = is_array($block['settings'] ?? null) ? $block['settings'] : [];
        $variant = is_string($block['variant'] ?? null) ? $block['variant'] : 'default';
        $node = [
            'id' => $id,
            'type' => $type,
            'schemaVersion' => $class::schemaVersion(),
            'variant' => in_array($variant, $class::variants(), true) ? $variant : 'default',
            'settings' => $this->settings($class::fields(), $raw, $id . ':', $env, $i18n),
            'hidden' => false,
        ];

        $preset = $env['presets'][(string) ( $block['preset'] ?? '' )] ?? null;
        if (is_array($preset) && ( $preset['type'] ?? '' ) === $type) {
            $node['preset'] = ['key' => $preset['key'], 'version' => $preset['version']];
        }

        foreach ([RecipeSchema::LAYOUT, RecipeSchema::STYLE] as $group) {
            if (is_array($block[$group] ?? null)) {
                $node[$group] = $block[$group];
            }
        }

        return $node;
    }

    /**
     * Only the block's own fields; localized values split into the document language
     * and translations; `@role` links resolved.
     *
     * @param array<Field> $fields
     * @param array<string, array<string, array{t: string, h: string}>> $i18n
     *
     * @mago-ignore analysis:mixed-assignment — untyped JSON / container data, narrowed where read
     */
    private function settings(array $fields, array $raw, string $prefix, array $env, array &$i18n): array
    {
        $out = [];

        foreach ($fields as $field) {
            $key = $field->key();
            $value = $raw[$key] ?? null;

            if ($value === null) {
                continue;
            }

            if ($field->type() === Field::REPEATER && is_array($value) && array_is_list($value)) {
                $rows = [];
                foreach ($value as $i => $row) {
                    $rows[] = is_array($row)
                        ? $this->settings($field->subFields(), $row, $prefix . $key . '.' . $i . '.', $env, $i18n)
                        : [];
                }
                $out[$key] = $rows;
            } elseif ($field->type() === Field::SERVER && $value === self::SERVER) {
                if ((int) ( $env['server'] ?? 0 ) > 0) {
                    $out[$key] = (string) $env['server'];
                }
            } elseif ($field->type() === Field::LINK) {
                $out[$key] = self::link(StarterCatalog::pick($value, (string) $env['base']), $env);
            } else {
                $out[$key] = $this->text($value, $prefix . $key, $env, $i18n);
            }
        }

        return $out;
    }

    /**
     * The text in the document language; the other languages the site has go to $i18n[locale][$key].
     *
     * @param array<string, array<string, array{t: string, h: string}>> $i18n
     *
     * @mago-ignore analysis:invalid-iterator,invalid-type-cast,mixed-array-assignment,mixed-assignment — untyped JSON / container data, narrowed where read
     */
    private function text(mixed $value, string $key, array $env, array &$i18n): string
    {
        $base = (string) $env['base'];
        $text = StarterCatalog::pick($value, $base);

        if (!StarterCatalog::isLocalized($value)) {
            return $text;
        }

        foreach ($value as $locale => $other) {
            $locale = (string) $locale;
            if ($locale !== $base && in_array($locale, (array) ( $env['locales'] ?? [] ), true) && $other !== '') {
                // `h` is stamped after normalization (DocumentTranslations::stamp): the stored source may differ.
                $i18n[$locale][$key] = ['t' => (string) $other, 'h' => ''];
            }
        }

        return $text;
    }

    private static function link(string $value, array $env): string
    {
        if (!str_starts_with($value, '@')) {
            return $value;
        }

        $role = substr($value, 1);

        if ($role === 'store') {
            return self::STORE_URL;
        }

        if (isset($env['slugs'][$role])) {
            return self::url(self::slugOf($role, $env));
        }

        $routed = $env['routed'][$role] ?? null;

        return is_string($routed) ? self::url($routed) : '/';
    }

    private static function url(string $slug): string
    {
        return $slug === 'home' ? '/' : '/' . $slug;
    }

    /** @mago-ignore analysis:mixed-assignment — untyped JSON / container data, narrowed where read */
    private static function slugOf(string $role, array $env): string
    {
        $slug = $env['slugs'][$role] ?? $role;

        return is_string($slug) ? $slug : $role;
    }
}
