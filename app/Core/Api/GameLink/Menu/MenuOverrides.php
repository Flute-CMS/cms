<?php

declare(strict_types = 1);

namespace Flute\Core\Api\GameLink\Menu;

use DateTimeImmutable;
use Flute\Core\Database\Entities\LinkMenuOverride;
use Flute\Core\Database\Entities\Server;

/**
 * Admin overrides applied after contributors build the tree; hidden-until is evaluated per request, no cron.
 * A server-scoped override beats the global one in position and labels. A server row whose `hidden` is set decides
 * visibility on that server (and can show a globally hidden item); with `hidden` null, both rows' timed hides apply.
 * The kill switch is `gamelink.menu_enabled`.
 */
final class MenuOverrides
{
    public const SERVER_SETTING = 'link_menu';

    public function enabled(Server $server): bool
    {
        return match ($server->getSetting(self::SERVER_SETTING)) {
            'on' => true,
            'off' => false,
            default => (bool) config('gamelink.menu_enabled', true),
        };
    }

    /** @return array<string, LinkMenuOverride> item id → effective override for this server */
    public function for(?int $serverId): array
    {
        $query = LinkMenuOverride::query();
        $query->where(static fn($q) => $serverId === null
            ? $q->where('server_id', null)
            : $q->where('server_id', null)->orWhere('server_id', $serverId));

        $rows = $query->fetchAll();
        usort(
            $rows,
            static fn(LinkMenuOverride $a, LinkMenuOverride $b): int => (
                ( $a->server_id !== null ) <=> ( $b->server_id !== null )
            ),
        );

        // Field-wise merge, server row last: its set fields win, the global ones fill the rest.
        $out = [];
        foreach ($rows as $row) {
            $merged = $out[$row->item_id] ?? new LinkMenuOverride();
            $merged->item_id = $row->item_id;
            $merged->position = $row->position ?? $merged->position;
            if ($row->hidden !== null) {
                $merged->hidden = $row->hidden;
                $merged->hiddenUntil = $row->hiddenUntil;
            } else {
                $merged->hiddenUntil = max($merged->hiddenUntil, $row->hiddenUntil);
            }
            $merged->labels = array_merge($merged->labels ?? [], $row->labels ?? []) ?: null;
            $out[$row->item_id] = $merged;
        }

        return $out;
    }

    public static function isHidden(LinkMenuOverride $override, ?DateTimeImmutable $now = null): bool
    {
        return (
            $override->hidden === true
            || $override->hiddenUntil !== null
            && $override->hiddenUntil > ( $now ?? new DateTimeImmutable() )
        );
    }

    /**
     * @param array<string, mixed> $page
     * @param array<string, LinkMenuOverride> $overrides
     * @param bool $keepHidden admin view: keep hidden items, flagged `_hidden`
     * @return array<string, mixed>
     */
    public function apply(array $page, array $overrides, string $locale, bool $keepHidden = false): array
    {
        if ($overrides === [] || ( $page['type'] ?? null ) !== 'page') {
            return $page;
        }

        $now = new DateTimeImmutable();
        $items = [];
        foreach ((array) ( $page['items'] ?? [] ) as $index => $item) {
            $override = $overrides[$item['id']] ?? null;
            if ($override !== null) {
                if (self::isHidden($override, $now)) {
                    if (!$keepHidden) {
                        continue;
                    }
                    $item['_hidden'] = true;
                }
                $label = $override->labels[$locale] ?? null;
                if (is_string($label) && trim($label) !== '') {
                    $item['label'] = $label;
                }
            }

            $item = $this->apply($item, $overrides, $locale, $keepHidden);
            $items[] = [$override->position ?? PHP_INT_MAX, $index, $item];
        }

        usort($items, static fn(array $a, array $b): int => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
        $page['items'] = array_column($items, 2);

        return $page;
    }

    /**
     * Persist positions from the admin sortable tree (`[{id, children: [...]}, …]`).
     * Only sibling order matters; items keep their contributor-defined parents.
     *
     * @param array<mixed> $nodes
     */
    public function saveOrder(?int $serverId, array $nodes): void
    {
        $position = 0;
        foreach ($nodes as $node) {
            if (!is_array($node) || !is_string($node['id'] ?? null)) {
                continue;
            }

            $override = $this->row($node['id'], $serverId);
            $override->position = ++$position;
            $override->saveOrFail();
            $this->saveOrder($serverId, (array) ( $node['children'] ?? [] ));
        }

        LinkMenuService::bump();
    }

    /**
     * Without a `hidden` key the row keeps its own (on a server row, null = follow the global row).
     *
     * @param array{hidden?: bool, hidden_until?: ?DateTimeImmutable, label?: ?string, locale?: string} $values
     */
    public function save(string $itemId, ?int $serverId, array $values): LinkMenuOverride
    {
        $override = $this->row($itemId, $serverId);
        if (array_key_exists('hidden', $values)) {
            $override->hidden = $values['hidden'];
        }
        if (array_key_exists('hidden_until', $values)) {
            $override->hiddenUntil = $values['hidden_until'];
        }

        if (isset($values['locale'])) {
            $labels = $override->labels ?? [];
            $label = trim((string) ( $values['label'] ?? '' ));
            if ($label === '') {
                unset($labels[$values['locale']]);
            } else {
                $labels[$values['locale']] = mb_substr($label, 0, 128);
            }
            $override->labels = $labels === [] ? null : $labels;
        }

        $override->saveOrFail();
        LinkMenuService::bump();

        return $override;
    }

    /** One item, or every override of the scope when $itemId is null. */
    public function reset(?string $itemId, ?int $serverId): void
    {
        $where = ['server_id' => $serverId];
        if ($itemId !== null) {
            $where['item_id'] = $itemId;
        }

        db()->delete('link_menu_overrides', $where)->run();
        LinkMenuService::bump();
    }

    private function row(string $itemId, ?int $serverId): LinkMenuOverride
    {
        $row = LinkMenuOverride::findOne(['item_id' => $itemId, 'server_id' => $serverId]);
        if ($row instanceof LinkMenuOverride) {
            return $row;
        }

        $row = new LinkMenuOverride();
        $row->item_id = mb_substr($itemId, 0, 128);
        $row->server_id = $serverId;

        return $row;
    }
}
