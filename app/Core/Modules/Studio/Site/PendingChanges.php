<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Site;

use Flute\Core\Modules\Studio\Frame\FrameLayer;

/**
 * What a publish would carry, in author units (theme tokens, frame keys, brand, texts, inserts). Rows are words, never a dump.
 */
final class PendingChanges
{
    public static function count(string $layer, array|string $draft, array|string $published): int
    {
        if (!is_array($draft) || !is_array($published)) {
            return $draft === $published ? 0 : 1;
        }

        return match ($layer) {
            'theme' => self::diff(self::arr($draft['delta'] ?? null), self::arr($published['delta'] ?? null))
                + self::diff(['base' => $draft['base'] ?? null, 'decor' => $draft['decor'] ?? null], [
                    'base' => $published['base'] ?? null,
                    'decor' => $published['decor'] ?? null,
                ]),
            'frame' => self::diff(FrameLayer::values($draft), FrameLayer::values($published))
                + self::diff(self::arr($draft['brand'] ?? null), self::arr($published['brand'] ?? null)),
            'texts' => self::diff(self::flat($draft), self::flat($published)),
            'inserts' => self::diff(self::byId($draft), self::byId($published)),
            default => self::diff($draft, $published),
        };
    }

    /** @param array{layers: array<string, int>, pages: list<array>} $pending */
    public static function total(array $pending): int
    {
        return array_sum($pending['layers']) + count($pending['pages']);
    }

    /**
     * Dirty layers whose draft equals what is live (edited, then undone): nothing
     * to show, but publishing them clears the flag.
     *
     * @param array{layers: array<string, int>, pages: list<array>} $pending
     * @return list<string>
     */
    public static function unchanged(array $pending): array
    {
        return array_keys(array_filter($pending['layers'], static fn(int $count): bool => $count === 0));
    }

    /**
     * @param array{layers: array<string, int>, pages: list<array{id: int, title?: string, new?: bool, blocks?: int, meta?: bool}>} $pending
     * @param callable(string, array): string $t
     * @param callable(string, int): string $choice
     * @return list<array{key: string, layer: string, page: int, label: string, detail: string, hint: string, global: bool}>
     */
    public static function rows(array $pending, callable $t, callable $choice): array
    {
        $rows = [];

        foreach ($pending['layers'] as $layer => $count) {
            if ($count > 0) {
                $rows[] = [
                    'key' => 'layer:' . $layer,
                    'layer' => $layer,
                    'page' => 0,
                    'label' => $t('studio.site.layers.' . $layer, []),
                    'detail' => $choice('studio.site.count.' . $layer, $count),
                    'hint' => $t('studio.site.affects.' . $layer, []),
                    'global' => true,
                ];
            }
        }

        foreach ($pending['pages'] as $page) {
            $rows[] = [
                'key' => 'page:' . $page['id'],
                'layer' => '',
                'page' => $page['id'],
                'label' => $page['title'] ?? '',
                'detail' => self::pageDetail($page, $t, $choice),
                'hint' => '',
                'global' => false,
            ];
        }

        return $rows;
    }

    /**
     * @param array{new?: bool, blocks?: int, meta?: bool} $page
     * @param callable(string, array): string $t
     * @param callable(string, int): string $choice
     */
    private static function pageDetail(array $page, callable $t, callable $choice): string
    {
        if ($page['new'] ?? false) {
            return $t('studio.site.page_new', []);
        }

        $parts = array_filter([
            ( $page['blocks'] ?? 0 ) > 0 ? $choice('studio.site.page_blocks', $page['blocks'] ?? 0) : '',
            $page['meta'] ?? false ? $t('studio.site.page_meta', []) : '',
        ]);

        return $parts === [] ? $t('studio.site.page_changed', []) : implode(' · ', $parts);
    }

    private static function diff(array $a, array $b): int
    {
        $changed = 0;

        foreach (array_keys($a + $b) as $key) {
            if (( $a[$key] ?? null ) !== ( $b[$key] ?? null )) {
                $changed++;
            }
        }

        return $changed;
    }

    private static function arr(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }

    /** `locale.key` => text */
    private static function flat(array $texts): array
    {
        $out = [];

        // @mago-expect analysis:mixed-assignment — stored layer is untyped JSON
        foreach ($texts as $locale => $keys) {
            // @mago-expect analysis:mixed-assignment — stored layer is untyped JSON
            foreach (is_array($keys) ? $keys : [] as $key => $text) {
                $out[$locale . '.' . $key] = $text;
            }
        }

        return $out;
    }

    private static function byId(array $inserts): array
    {
        $out = [];

        // @mago-expect analysis:mixed-assignment — stored layer is untyped JSON
        foreach ($inserts as $insert) {
            if (is_array($insert) && is_string($insert['id'] ?? null)) {
                $out[$insert['id']] = $insert;
            }
        }

        return $out;
    }
}
