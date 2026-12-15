<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Diagnostics\Queries;

use Flute\Admin\Packages\Diagnostics\Support\CrashTriage;
use Flute\Admin\UI\Table\TableState;
use Flute\Core\Database\Entities\CrashGroup;
use Flute\Core\Database\Entities\CrashOccurrence;

/**
 * Read model for the crash-groups table. The store is low-cardinality, so search, filter and paging run in memory.
 */
final class CrashGroupsQuery
{
    public const STATUS_UNRESOLVED = '';
    public const STATUS_ALL = 'all';
    public const STATUS_RESOLVED = 'resolved';

    /** @var list<array<string, mixed>>|null */
    private ?array $rows = null;

    /**
     * @return array{rows: list<array<string, mixed>>, total: int}
     */
    public function paginate(TableState $state): array
    {
        $filters = $state->filters();

        // Toolbar select sets the order (cards have no sortable headers); an explicit ?sort= still wins.
        [$sort, $direction] = $state->sort() !== null
            ? [$state->sort(), $state->direction()]
            : match ((string) ( $filters['order'] ?? '' )) {
                'frequent' => ['count', 'desc'],
                'oldest' => ['firstSeen', 'asc'],
                default => ['lastSeen', 'desc'],
            };

        $rows = $this->collect();
        $rows = $this->applySearch($rows, $state->search());
        $rows = $this->applyFilters($rows, $filters);
        $rows = $this->applySort($rows, $sort, $direction);

        $total = count($rows);
        $page = array_slice($rows, $state->offset(), $state->perPage());

        return ['rows' => array_values($page), 'total' => $total];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function collect(): array
    {
        if ($this->rows !== null) {
            return $this->rows;
        }

        $rows = [];
        $now = time();

        foreach (CrashGroup::query()->fetchAll() as $group) {
            $lastSeenTs = $group->lastSeen->getTimestamp();
            $location = CrashTriage::location($group->file, $group->line, (string) $group->message) ?: '—';

            $rows[] = [
                'id' => (string) $group->fingerprint,
                'fingerprint' => (string) $group->fingerprint,
                'exception' => self::shortClass((string) $group->exceptionClass),
                // The install path repeats in every message and pushes the cause past the clip: show paths relative to the root.
                'message' => self::clip(CrashTriage::readable((string) $group->message), 160),
                'location' => $location,
                'locationShort' => self::shortLocation($location),
                'count' => (int) $group->count,
                'source' => CrashTriage::sourceLabel((string) $group->source),
                'resolved' => $group->resolvedAt !== null,
                'lastSeen' => $group->lastSeen->format('Y-m-d H:i'),
                'lastSeenAgo' => self::ago($lastSeenTs, $now),
                'firstSeen' => $group->firstSeen->format('Y-m-d H:i'),
                // A crash still firing outranks an old one with a bigger lifetime counter.
                'hot' => $group->resolvedAt === null && ( $now - $lastSeenTs ) <= 86400,
                '_lastSeenTs' => $lastSeenTs,
                '_firstSeenTs' => $group->firstSeen->getTimestamp(),
            ];
        }

        return $this->rows = $rows;
    }

    public function matches(string $search): bool
    {
        return trim($search) !== '' && $this->applySearch($this->collect(), $search) !== [];
    }

    /**
     * Headline numbers for the list header.
     *
     * @return array{groups: int, unresolved: int, occurrences: int, last24h: int, lastSeen: string, lastSeenAgo: ?string}
     */
    public function summary(): array
    {
        $rows = $this->collect();
        $now = time();

        $unresolved = array_filter($rows, static fn(array $row): bool => !$row['resolved']);
        $last24h = array_filter($rows, static fn(array $row): bool => ( $now - (int) $row['_lastSeenTs'] ) <= 86400);

        $lastSeenTs = $rows === [] ? 0 : max(array_map(static fn(array $r): int => (int) $r['_lastSeenTs'], $rows));

        return [
            'groups' => count($rows),
            'unresolved' => count($unresolved),
            'occurrences' => (int) CrashOccurrence::query()->count(),
            'last24h' => count($last24h),
            'lastSeen' => $lastSeenTs === 0 ? '—' : date('d.m.Y H:i', $lastSeenTs),
            'lastSeenAgo' => $lastSeenTs === 0 ? null : self::ago($lastSeenTs, $now),
        ];
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    private function applySearch(array $rows, string $search): array
    {
        $q = trim($search);
        if ($q === '') {
            return $rows;
        }

        $needle = mb_strtolower($q);

        return array_values(array_filter($rows, static function (array $row) use ($needle): bool {
            $haystack = mb_strtolower(
                (string) $row['message'] . ' ' . (string) $row['exception'] . ' ' . (string) $row['location'],
            );

            return str_contains($haystack, $needle);
        }));
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @param array<string, mixed> $filters
     * @return list<array<string, mixed>>
     */
    private function applyFilters(array $rows, array $filters): array
    {
        $status = self::status($filters);

        if ($status !== self::STATUS_ALL) {
            $want = $status === self::STATUS_RESOLVED;
            $rows = array_filter($rows, static fn(array $row): bool => (bool) $row['resolved'] === $want);
        }

        return array_values($rows);
    }

    /**
     * Empty status means unresolved, not all: resolved noise must not bury the group that still fires.
     * @param array<string, mixed> $filters
     */
    public static function status(array $filters): string
    {
        return match ((string) ( $filters['status'] ?? '' )) {
            self::STATUS_ALL => self::STATUS_ALL,
            self::STATUS_RESOLVED => self::STATUS_RESOLVED,
            default => self::STATUS_UNRESOLVED,
        };
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    private function applySort(array $rows, ?string $sort, string $direction): array
    {
        $dir = strtolower($direction) === 'asc' ? 1 : -1;

        $key = match ($sort) {
            'count' => 'count',
            'firstSeen' => '_firstSeenTs',
            default => '_lastSeenTs',
        };

        // Unresolved first whatever the order: a resolved group never answers what to look at now.
        usort(
            $rows,
            static fn(array $a, array $b) => (
                (int) $a['resolved'] <=> (int) $b['resolved'] ?: $dir * ( $a[$key] <=> $b[$key] )
            ),
        );

        return $rows;
    }

    private static function shortLocation(string $location): string
    {
        if ($location === '—') {
            return $location;
        }

        $normalized = str_replace('\\', '/', $location);
        $parts = explode('/', $normalized);
        $tail = array_slice($parts, -2);

        return implode('/', $tail);
    }

    private static function ago(int $timestamp, int $now): string
    {
        $delta = max(0, $now - $timestamp);

        return match (true) {
            $delta < 60 => __('admin-diagnostics.ago.now'),
            $delta < 3600 => __('admin-diagnostics.ago.minutes', ['count' => intdiv($delta, 60)]),
            $delta < 86400 => __('admin-diagnostics.ago.hours', ['count' => intdiv($delta, 3600)]),
            default => __('admin-diagnostics.ago.days', ['count' => intdiv($delta, 86400)]),
        };
    }

    private static function shortClass(string $class): string
    {
        if (!str_contains($class, '\\')) {
            return $class;
        }

        $parts = explode('\\', $class);

        return (string) end($parts);
    }

    private static function clip(string $value, int $max): string
    {
        return mb_strlen($value) > $max ? mb_substr($value, 0, $max) . '…' : $value;
    }
}
