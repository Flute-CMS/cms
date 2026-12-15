<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Logs\Queries;

use Flute\Admin\Packages\Logs\Services\LogViewerService;
use Flute\Admin\UI\Table\TableState;

/**
 * Read model for the logs list: log files on disk, projected to rows, with search, level filter, sort and paging.
 */
final class LogFileListQuery
{
    /** Only the newest entries of a file are parsed; a file holding more shows the count as "1000+". */
    private const TAIL = 1000;

    /** Sort allow-list: public column key => row key. */
    private const SORT = [
        'name' => 'name',
        'size' => 'size_bytes',
        'modified' => 'modified_timestamp',
        'entries' => 'entriesCount',
    ];

    public function __construct(
        private readonly LogViewerService $service,
    ) {
    }

    /**
     * @return array{rows: list<array<string, mixed>>, total: int}
     */
    public function paginate(TableState $state): array
    {
        $rows = $this->collectRows($state);

        // Sort the projected rows (file metadata lives in memory, not SQL).
        $field = self::SORT[(string) $state->sort()] ?? 'modified_timestamp';
        // No column chosen: today's file first.
        $dir = (string) $state->sort() !== '' && $state->direction() === 'asc' ? 1 : -1;
        usort($rows, static fn(array $a, array $b) => ( $a[$field] <=> $b[$field] ) * $dir);

        $total = count($rows);
        $page = array_slice($rows, $state->offset(), $state->perPage());

        return ['rows' => array_values($page), 'total' => $total];
    }

    /**
     * Aggregate per-file stats: total entries, count per level and active flag.
     *
     * @return array{files: int, entries: string, errors: int}
     */
    public function summary(TableState $state): array
    {
        $rows = $this->collectRows($state);

        $entries = 0;
        $capped = false;
        $errors = 0;
        foreach ($rows as $row) {
            $entries += $row['entriesCount'];
            $capped = $capped || $row['entriesCount'] >= self::TAIL;
            $errors +=
                (int) ( $row['levelCounts']['error'] ?? 0 )
                + (int) ( $row['levelCounts']['critical'] ?? 0 )
                + (int) ( $row['levelCounts']['alert'] ?? 0 )
                + (int) ( $row['levelCounts']['emergency'] ?? 0 );
        }

        return [
            'files' => count($rows),
            'entries' => $entries . ( $capped ? '+' : '' ),
            'errors' => $errors,
        ];
    }

    /**
     * Build the filtered row set (no sort/limit) shared by paginate and summary.
     *
     * @return list<array<string, mixed>>
     */
    private function collectRows(TableState $state): array
    {
        $files = $this->service->getLogFiles();

        $search = mb_strtolower(trim($state->search()));
        $level = $this->normalizeLevel((string) ( $state->filters()['level'] ?? '' ));

        $rows = [];
        foreach ($files as $meta) {
            $name = (string) ( $meta['name'] ?? '' );
            if ($name === '') {
                continue;
            }

            if ($search !== '' && !str_contains(mb_strtolower($name), $search)) {
                continue;
            }

            $levelCounts = $this->levelCounts($name, $meta);

            if ($level !== '' && (int) ( $levelCounts[$level] ?? 0 ) === 0) {
                continue;
            }

            $rows[] = $this->toRow($meta, $levelCounts);
        }

        return $rows;
    }

    /**
     * Entries per level among the newest TAIL of one file; parsed again only once the file changes.
     *
     * @param array<string, mixed> $meta
     * @return array<string, int>
     */
    private function levelCounts(string $name, array $meta): array
    {
        $version = (string) ( $meta['modified_timestamp'] ?? '' ) . ':' . (string) ( $meta['size_bytes'] ?? '' );

        $counts = cache()->callback(
            'admin.logs.levels.' . md5($name . "\0" . $version),
            function () use ($name): array {
                $counts = [];
                foreach ($this->service->getLogContent($name, self::TAIL) as $entry) {
                    $entryLevel = (string) ( $entry['level'] ?? 'info' );
                    $counts[$entryLevel] = ( $counts[$entryLevel] ?? 0 ) + 1;
                }

                return $counts;
            },
            600,
        );

        return is_array($counts) ? $counts : [];
    }

    /**
     * @param array<string, mixed>  $meta
     * @param array<string, int>    $levelCounts
     * @return array<string, mixed>
     */
    private function toRow(array $meta, array $levelCounts): array
    {
        $name = (string) ( $meta['name'] ?? '' );
        $entries = array_sum($levelCounts);

        $severity = ['emergency', 'alert', 'critical', 'error', 'warning', 'notice', 'info', 'debug'];
        $topLevel = '';
        foreach ($severity as $candidate) {
            if (( $levelCounts[$candidate] ?? 0 ) > 0) {
                $topLevel = $candidate;
                break;
            }
        }

        return [
            // The file name is the row id: the clearLog handler sanitises it server-side.
            'id' => $name,
            'name' => $name,
            'level' => $topLevel,
            'levelCounts' => $levelCounts,
            'entries' => $entries >= self::TAIL ? $entries . '+' : (string) $entries,
            'entriesCount' => (int) $entries,
            'size' => (string) ( $meta['size'] ?? '' ),
            'size_bytes' => (int) ( $meta['size_bytes'] ?? 0 ),
            'modified' => (string) ( $meta['modified'] ?? '' ),
            'modified_timestamp' => (int) ( $meta['modified_timestamp'] ?? 0 ),
            'is_active' => (bool) ( $meta['is_active'] ?? false ),
        ];
    }

    private function normalizeLevel(string $level): string
    {
        $level = strtolower(trim($level));
        $allowed = ['debug', 'info', 'notice', 'warning', 'error', 'critical', 'alert', 'emergency'];

        return in_array($level, $allowed, true) ? $level : '';
    }
}
