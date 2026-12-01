<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Structure\Support;

use Flute\Admin\Packages\Structure\Pages\StructurePage;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\FooterItem;
use Flute\Core\Database\Entities\FooterSocial;
use Flute\Core\Database\Entities\NavbarItem;
use Flute\Core\Localization\LocaleText;
use Flute\Core\Support\UrlSupport;

/** The posted form of one zone tab: the tree, the row fields and the records they name, read and checked before any write. */
final class StructureInput
{
    private const NEW_KEY = '/^n\d{1,9}$/';

    private const ICON = '/^[a-z0-9][a-z0-9._-]{0,254}$/i';

    public function __construct(
        private readonly PageContext $ctx,
        private readonly string $zone,
    ) {
    }

    /**
     * Flattens the posted tree in display order; malformed keys and duplicates are dropped, nodes past the zone limit are lifted.
     *
     * @param array<mixed> $items
     * @param array<array-key, true> $seen
     * @return list<array{key: string, parent: ?string}>
     */
    public static function normalize(
        array $items,
        int $level,
        int $max,
        ?string $parent = null,
        array &$seen = [],
    ): array {
        $out = [];

        foreach ($items as $item) { // @mago-expect analysis:mixed-assignment — decoded JSON
            if (!is_array($item) || !is_string($item['id'] ?? null)) {
                continue;
            }

            $key = $item['id'];

            if (isset($seen[$key]) || !( ctype_digit($key) || preg_match(self::NEW_KEY, $key) === 1 )) {
                continue;
            }

            $seen[$key] = true;
            $out[] = ['key' => $key, 'parent' => $parent];

            if (is_array($item['children'] ?? null)) {
                // Past the zone limit children are lifted beside their parent: dropping them would delete them.
                array_push(
                    $out,
                    ...$level < $max
                        ? self::normalize($item['children'], $level + 1, $max, $key, $seen)
                        : self::normalize($item['children'], $level, $max, $parent, $seen),
                );
            }
        }

        return $out;
    }

    /**
     * The tree as it will be stored: posted rows under their posted parents, kept rows under their stored ones.
     * Returns the id of the posted row whose new place puts a kept row past `$max` levels (or into a loop), else null.
     *
     * @param list<array{key: string, parent: ?string}> $nodes
     * @param array<int, NavbarItem> $kept
     */
    public static function tooDeep(array $nodes, array $kept, int $max): ?int
    {
        $parents = array_column($nodes, 'parent', 'key');
        foreach ($kept as $id => $item) {
            $parents[(string) $id] = $item->parent === null ? null : (string) $item->parent->id;
        }

        foreach (array_keys($kept) as $id) {
            $chain = [];
            for (
                $key = (string) $id;
                $key !== null && $key !== '' && count($chain) <= 64;
                $key = $parents[$key] ?? null
            ) {
                $chain[] = $key;
            }
            if (count($chain) <= $max) {
                continue;
            }
            foreach ($chain as $key) {
                if (!isset($kept[(int) $key]) && ctype_digit($key)) {
                    return (int) $key;
                }
            }
        }

        return null;
    }

    /**
     * @param list<array{key: string, parent: ?string}> $nodes
     * @param list<string> $socials
     * @return array<string, string> field => message
     */
    public function errors(array $nodes, array $socials): array
    {
        $errors = [];

        foreach ($nodes as $node) {
            $p = 'i' . $node['key'] . '_';
            $stored = ctype_digit($node['key']) ? $this->find((int) $node['key'])?->title : null;

            if (LocaleText::encode(LocaleText::merge($stored ?? '', $this->ctx->input($p . 'title', ''))) === '') {
                $errors[$p . 'title'] = __('admin-structure.errors.title');
            }

            $errors += $this->urlError($p . 'url', false) + $this->iconError($p . 'icon');
        }

        foreach ($socials as $key) {
            $p = 's' . $key . '_';
            $stored = ctype_digit($key) ? $this->social((int) $key)?->name : null;

            if (LocaleText::encode(LocaleText::merge($stored ?? '', $this->ctx->input($p . 'name', ''))) === '') {
                $errors[$p . 'name'] = __('admin-structure.errors.title');
            }

            $errors += $this->urlError($p . 'url', true) + $this->iconError($p . 'icon');

            if (trim((string) $this->ctx->input($p . 'icon', '')) === '') {
                $errors[$p . 'icon'] = __('admin-structure.errors.icon');
            }
        }

        return $errors;
    }

    public function find(int $id): NavbarItem|FooterItem|null
    {
        $row = $this->zone === StructurePage::ZONE_NAV ? NavbarItem::findByPK($id) : FooterItem::findByPK($id);

        return $row instanceof NavbarItem || $row instanceof FooterItem ? $row : null;
    }

    public function social(int $id): ?FooterSocial
    {
        $row = FooterSocial::query()->where('id', $id)->fetchOne(); // @mago-expect analysis:mixed-assignment — Cycle fetchOne returns mixed

        return $row instanceof FooterSocial ? $row : null;
    }

    public function nullable(string $field): ?string
    {
        $value = trim((string) $this->ctx->input($field, ''));

        return $value === '' ? null : $value;
    }

    /** @return list<int> */
    public function ids(string $field): array
    {
        $csv = (string) $this->ctx->input($field, '');

        return array_values(array_unique(array_map('intval', array_filter(explode(',', $csv), 'ctype_digit'))));
    }

    /** @return list<string> */
    public function keys(string $field): array
    {
        return array_values(array_unique(array_filter(
            explode(',', (string) $this->ctx->input($field, '')),
            static fn(string $k): bool => ctype_digit($k) || preg_match(self::NEW_KEY, $k) === 1,
        )));
    }

    /** @return array<string, string> */
    private function urlError(string $field, bool $required): array
    {
        $url = trim((string) $this->ctx->input($field, ''));

        return match (true) {
            $url === '' => $required ? [$field => __('admin-structure.errors.url_required')] : [],
            !UrlSupport::isLink($url) => [$field => __('admin-structure.errors.url')],
            default => [],
        };
    }

    /** @return array<string, string> */
    private function iconError(string $field): array
    {
        $icon = trim((string) $this->ctx->input($field, ''));

        return $icon !== '' && preg_match(self::ICON, $icon) !== 1 ? [$field => __('admin-structure.errors.icon')] : [];
    }
}
