<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Table;

/**
 * Grouped rows for {@see Table}: collapsible header rows ("parent") with their matching records ("children") under each, in grid and card views.
 *
 * Grouping works on the rows the table was given — search, filters and sort
 * are applied by the query first, and each group keeps that order. A grouped
 * list is meant to show every record (`footer(false)` + an unpaginated query);
 * paginated, each page is grouped on its own.
 *
 * Collapse state is per browser, in the `flute_tg_<table id>` cookie written by
 * `admin-tables-groups.js`, and read here so the first paint (and every
 * fragment reload) is already right.
 *
 * @require-extends \Flute\Admin\UI\Schema\Component
 */
trait GroupsRows
{
    private ?string $groupKey = null;

    /** @var list<array{key: string, label: string, color: ?string, meta: ?string}> */
    private array $groupDefs = [];

    private ?string $ungroupedLabel = null;

    /** @var list<RowAction> */
    private array $groupActions = [];

    /**
     * Group the rows by `$row[$rowKey]` — one key, or a list of keys when a
     * record belongs to several groups (it is then listed under each).
     * Rows without a key land in the trailing "ungrouped" section, titled
     * `$ungroupedLabel`; pass null to hide that section while it is empty.
     *
     * @param iterable<array{key: string|int, label: string, color?: ?string, meta?: ?string}> $groups
     *        in display order; `meta` is a short muted line next to the count
     */
    public function groupBy(string $rowKey, iterable $groups, ?string $ungroupedLabel = null): static
    {
        $this->groupKey = $rowKey;
        $this->ungroupedLabel = $ungroupedLabel;
        $this->groupDefs = [];

        foreach ($groups as $group) {
            $this->groupDefs[] = [
                'key' => (string) $group['key'],
                'label' => $group['label'],
                'color' => ( $group['color'] ?? '' ) !== '' ? $group['color'] : null,
                'meta' => ( $group['meta'] ?? '' ) !== '' ? $group['meta'] : null,
            ];
        }

        return $this;
    }

    public function isGrouped(): bool
    {
        return $this->groupKey !== null;
    }

    /**
     * Buttons on each group header (rename, reorder, delete…). They post like
     * row actions with `id` = the group key; never shown on the ungrouped
     * section.
     *
     * @param iterable<RowAction> $actions
     */
    public function groupActions(iterable $actions): static
    {
        foreach ($actions as $action) {
            $this->groupActions[] = $action;
        }

        return $this;
    }

    /** @return list<RowAction> */
    public function getGroupActions(): array
    {
        return $this->groupActions;
    }

    /**
     * Rows can be dragged onto another group. The drop posts `$action` with
     * `id` (row id), `group` (target key, '' = ungrouped) and `from` (source
     * key, '' = ungrouped). Keep a row action doing the same for keyboard and
     * touch users — dragging is a shortcut, never the only way.
     */
    public function groupDrop(string $action): static
    {
        return $this->prop('groupDrop', $action);
    }

    public function getGroupDrop(): ?string
    {
        $action = $this->getProp('groupDrop');

        return is_string($action) && $action !== '' ? $action : null;
    }

    public function groupEmptyText(string $text): static
    {
        return $this->prop('groupEmptyText', $text);
    }

    /**
     * Buckets for rendering, in display order. While a search or filter is
     * active, groups without a match are dropped.
     *
     * @param list<array<string, mixed>> $rows
     * @return list<array{key: string, label: string, color: ?string, meta: ?string, rows: list<array<string, mixed>>, collapsed: bool, ungrouped: bool}>
     */
    public function groupedRows(array $rows, bool $filtered): array
    {
        $buckets = [];
        foreach ($this->groupDefs as $def) {
            $buckets[$def['key']] = [...$def, 'rows' => [], 'ungrouped' => false];
        }

        $loose = [];
        foreach ($rows as $row) {
            $keys = array_filter(
                array_map('strval', (array) ( $row[$this->groupKey] ?? [] )),
                static fn(string $key): bool => $key !== '',
            );
            $placed = false;
            foreach ($keys as $key) {
                if (isset($buckets[$key])) {
                    $buckets[$key]['rows'][] = $row;
                    $placed = true;
                }
            }
            if (!$placed) {
                $loose[] = $row;
            }
        }

        if ($loose !== [] || $this->ungroupedLabel !== null) {
            $buckets[''] = [
                'key' => '',
                'label' => $this->ungroupedLabel ?? 'admin.table.ungrouped',
                'color' => null,
                'meta' => null,
                'rows' => $loose,
                'ungrouped' => true,
            ];
        }

        $collapsed = $this->collapsedGroups();
        $out = [];
        foreach ($buckets as $bucket) {
            if ($filtered && $bucket['rows'] === []) {
                continue;
            }
            $bucket['collapsed'] = in_array($bucket['key'] === '' ? '_' : $bucket['key'], $collapsed, true);
            $out[] = $bucket;
        }

        return $out;
    }

    /** @return list<string> group keys ('_' = ungrouped) the viewer collapsed */
    private function collapsedGroups(): array
    {
        $raw = (string) ( request()->cookies->get('flute_tg_' . $this->getId()) ?? '' );

        return $raw === '' ? [] : explode(',', $raw);
    }
}
