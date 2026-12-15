<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Backup\Queries;

use Flute\Admin\Packages\Backup\Services\BackupService;
use Flute\Admin\UI\Table\TableState;

/**
 * Backups have no ORM entity: the whole collection is read from BackupService and filtered, sorted and paged in memory; rows are keyed by filename.
 */
final class BackupListQuery
{
    /** Sort allow-list: public column key => row sort key. */
    private const SORT = [
        'date_formatted' => 'date',
        'size_formatted' => 'size',
        'name' => 'name',
    ];

    private BackupService $service;

    public function __construct(?BackupService $service = null)
    {
        $this->service = $service ?? app(BackupService::class);
    }

    /**
     * @param array<mixed>|null $backups the service's list when the caller already read it
     * @return array{rows: list<array<string, mixed>>, total: int}
     */
    public function paginate(TableState $state, ?array $backups = null): array
    {
        $rows = $this->collect($backups ?? $this->service->getBackups());
        $rows = $this->filter($rows, $state);
        $rows = $this->search($rows, $state->search());
        $rows = $this->sort($rows, $state);

        $total = count($rows);
        $page = array_slice($rows, $state->offset(), $state->perPage());

        return ['rows' => array_values($page), 'total' => $total];
    }

    /**
     * @param array<mixed> $backups
     * @return list<array<string, mixed>>
     */
    private function collect(array $backups): array
    {
        $rows = [];

        foreach ($backups as $backup) {
            $date = (int) ( $backup['date'] ?? 0 );

            $rows[] = [
                'id' => (string) ( $backup['filename'] ?? '' ),
                'filename' => (string) ( $backup['filename'] ?? '' ),
                'name' => (string) ( $backup['name'] ?? '' ),
                'type' => (string) ( $backup['type'] ?? '' ),
                'size' => (int) ( $backup['size'] ?? 0 ),
                'size_formatted' => (string) ( $backup['size_formatted'] ?? '' ),
                'date' => $date,
                'date_formatted' => $date > 0 ? date('d.m.Y H:i', $date) : '',
                'is_directory' => (bool) ( $backup['is_directory'] ?? false ),
                '_name' => (string) ( $backup['name'] ?? '' ?: $backup['filename'] ?? '' ),
            ];
        }

        return $rows;
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    private function filter(array $rows, TableState $state): array
    {
        $filters = $state->filters();

        $type = (string) ( $filters['type'] ?? '' );
        if ($type !== '') {
            $rows = array_filter($rows, static fn(array $r): bool => $r['type'] === $type);
        }

        $storage = (string) ( $filters['storage'] ?? '' );
        if ($storage === 'zip') {
            $rows = array_filter($rows, static fn(array $r): bool => $r['is_directory'] === false);
        } elseif ($storage === 'dir') {
            $rows = array_filter($rows, static fn(array $r): bool => $r['is_directory'] === true);
        }

        return array_values($rows);
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    private function search(array $rows, string $query): array
    {
        $q = trim($query);
        if ($q === '') {
            return $rows;
        }

        $needle = mb_strtolower($q);
        $matched = array_filter($rows, static function (array $r) use ($needle): bool {
            foreach (['filename', 'name', 'type'] as $key) {
                if (str_contains(mb_strtolower((string) $r[$key]), $needle)) {
                    return true;
                }
            }

            return false;
        });

        return array_values($matched);
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    private function sort(array $rows, TableState $state): array
    {
        $key = self::SORT[$state->sort() ?? ''] ?? null;
        $asc = $key !== null && strtolower($state->direction()) === 'asc';
        $key ??= 'date';

        usort($rows, static function (array $a, array $b) use ($key, $asc): int {
            $cmp = $a[$key] <=> $b[$key];

            return $asc ? $cmp : -$cmp;
        });

        return $rows;
    }
}
