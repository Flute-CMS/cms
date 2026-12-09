<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Diagnostics\Support;

use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Table\Column;
use Flute\Admin\UI\Table\Table;
use Flute\Admin\UI\Table\TableState;
use Flute\Core\Database\Entities\CrashGroup;
use Flute\Core\Database\Entities\CrashOccurrence;

/**
 * Crash-group detail schema, read-only. User data goes in component value/frames payloads, never labels (labels pass through __()).
 */
final class ErrorDetailSchema
{
    private const MAX_TRACE_FRAMES = 12;
    private const MAX_OCCURRENCES = 10;

    public static function for(CrashGroup $group): Schema
    {
        $occurrences = CrashOccurrence::query()->where('group_id', $group->id)->orderBy('id', 'DESC')->fetchAll();

        $payload = ( $occurrences[0] ?? null ) instanceof CrashOccurrence && is_array($occurrences[0]->payload)
            ? $occurrences[0]->payload
            : [];

        // Full width: the stack is the long part, and two columns squeezed every frame onto three lines.
        return Schema::make([
            self::summaryCard($group, $payload),
            self::contextCard($group, $payload),
            self::traceCard($payload),
            Component::make('card', 'diagnostics-occurrences-card')
                ->props(['title' => 'admin-diagnostics.detail.occurrences'])
                ->child(self::occurrencesTable($occurrences)),
        ]);
    }

    /**
     * Full-width identity. The list clips the message and shortens the class, so both are full here.
     */
    /**
     * @param array<string, mixed> $payload
     */
    private static function summaryCard(CrashGroup $group, array $payload): Component
    {
        $items = [
            [
                'label' => 'admin-diagnostics.detail.message',
                'value' => CrashTriage::readable((string) $group->message),
                'copy' => true,
            ],
            [
                'label' => 'admin-diagnostics.table.type',
                'value' => (string) $group->exceptionClass,
                'copy' => true,
            ],
            [
                'label' => 'admin-diagnostics.table.location',
                'value' => CrashTriage::location($group->file, $group->line, (string) $group->message),
                'copy' => true,
            ],
            [
                'label' => 'admin-diagnostics.detail.status',
                'value' => $group->resolvedAt !== null
                    ? (string) __('admin-diagnostics.detail.status_resolved', [
                        'date' => $group->resolvedAt->format(default_date_format()),
                    ])
                    : (string) __('admin-diagnostics.detail.status_open'),
                'dot' => $group->resolvedAt !== null ? 'success' : 'danger',
            ],
        ];

        return Component::make('card', 'diagnostics-summary')
            ->props([
                'title' => 'admin-diagnostics.detail.summary',
                'menu' => [[
                    'label' => 'admin-diagnostics.actions.copy_report',
                    'icon' => 'sl.linear.copy',
                    'data' => ['flute-copy' => self::report($group, $payload)],
                ]],
            ])
            ->child(Component::make('fact-list', 'diagnostics-summary-list')->props(['items' => $items]));
    }

    /**
     * Plain text for a module author: what failed, where, on which request, and the stack.
     *
     * @param array<string, mixed> $payload
     */
    private static function report(CrashGroup $group, array $payload): string
    {
        $lines = [
            (string) $group->exceptionClass . ': ' . CrashTriage::readable((string) $group->message),
            CrashTriage::readable((string) $group->file) . ':' . (int) $group->line,
            trim((string) ( $payload['method'] ?? '' ) . ' ' . (string) ( $payload['url_path'] ?? '' )),
            '',
        ];

        foreach (is_array($payload['trace'] ?? null) ? $payload['trace'] : [] as $i => $frame) {
            if (!is_array($frame)) {
                continue;
            }
            $lines[] =
                '#'
                . (int) $i
                . ' '
                . CrashTriage::readable((string) ( $frame['file'] ?? '' ))
                . ':'
                . (int) ( $frame['line'] ?? 0 )
                . ' '
                . (string) ( $frame['call'] ?? $frame['function'] ?? '' );
        }

        return trim(implode("\n", $lines));
    }

    /**
     * @param array<string, mixed> $payload
     */
    private static function traceCard(array $payload): Component
    {
        $trace = is_array($payload['trace'] ?? null) ? $payload['trace'] : [];

        $frames = [];
        $i = 0;
        foreach ($trace as $frame) {
            if (++$i > self::MAX_TRACE_FRAMES) {
                break;
            }

            $file = is_array($frame) ? CrashTriage::readable((string) ( $frame['file'] ?? '' )) : '';

            $frames[] = [
                'index' => $i,
                'call' => is_array($frame) ? (string) ( $frame['call'] ?? $frame['function'] ?? '???' ) : '???',
                'file' => $file,
                'line' => is_array($frame) ? (int) ( $frame['line'] ?? 0 ) : 0,
                // Trust the reporter's vendor flag: '/vendor/' alone marked the whole stack as app code.
                'vendor' => self::isVendor($frame, $file),
            ];
        }

        return Component::make('card', 'diagnostics-trace')
            ->props(['title' => 'admin-diagnostics.detail.trace'])
            ->child(Component::make('error-trace', 'diagnostics-trace-frames')->props(['frames' => $frames]));
    }

    /**
     * @param array<string, mixed> $payload
     */
    private static function contextCard(CrashGroup $group, array $payload): Component
    {
        $items = [
            ['label' => 'admin-diagnostics.table.source', 'value' => CrashTriage::sourceLabel((string) $group->source)],
            ['label' => 'admin-diagnostics.stats.occurrences', 'value' => (string) $group->count],
            [
                'label' => 'admin-diagnostics.detail.first_seen',
                'value' => $group->firstSeen->format(default_date_format()),
            ],
            [
                'label' => 'admin-diagnostics.table.last_seen',
                'value' => $group->lastSeen->format(default_date_format()),
            ],
            [
                'label' => 'admin-diagnostics.detail.url',
                'value' => (string) ( $payload['url_path'] ?? '' ),
                'copy' => true,
            ],
            ['label' => 'admin-diagnostics.detail.method', 'value' => (string) ( $payload['method'] ?? '' )],
            [
                'label' => 'admin-diagnostics.detail.request_id',
                'value' => (string) ( $payload['request_id'] ?? '' ),
                'copy' => true,
            ],
        ];

        return Component::make('card', 'diagnostics-context')
            ->props(['title' => 'admin-diagnostics.detail.context'])
            ->child(Component::make('fact-list', 'diagnostics-context-list')->props(['items' => $items]));
    }

    /**
     * @param list<CrashOccurrence> $occurrences
     */
    private static function occurrencesTable(array $occurrences): Component
    {
        $rows = [];
        foreach (array_slice($occurrences, 0, self::MAX_OCCURRENCES) as $occurrence) {
            $payload = is_array($occurrence->payload) ? $occurrence->payload : [];
            $rows[] = [
                'id' => (string) $occurrence->id,
                'created_at' => $occurrence->createdAt->format(default_date_format()),
                'request_id' => (string) ( $payload['request_id'] ?? '—' ),
                'method' => (string) ( $payload['method'] ?? '—' ),
                'url' => (string) ( $payload['url_path'] ?? '—' ),
            ];
        }

        $state = TableState::fromQuery([], 'diagnostics-occurrences', [], []);

        return Table::make('diagnostics-occurrences')
            ->columns([
                Column::make('created_at', 'admin-diagnostics.detail.occurred_at')->view('admin::ui.cells.muted-date'),
                Column::make('method', 'admin-diagnostics.table.method')->align('center')->badge(),
                Column::make('url', 'admin-diagnostics.detail.url'),
                Column::make('request_id', 'admin-diagnostics.detail.request_id')->copyable(),
            ])
            ->state($state)
            ->rows($rows)
            ->total(count($rows))
            ->footer(false)
            ->emptyText(__('admin-diagnostics.detail.no_occurrences'));
    }

    /**
     * @param mixed $frame
     */
    private static function isVendor($frame, string $file): bool
    {
        if (is_array($frame) && array_key_exists('vendor', $frame)) {
            return (bool) $frame['vendor'];
        }

        $normalized = str_replace('\\', '/', $file);

        return (
            $normalized !== ''
            && ( str_starts_with($normalized, 'vendor/') || str_contains($normalized, '/vendor/') )
        );
    }
}
