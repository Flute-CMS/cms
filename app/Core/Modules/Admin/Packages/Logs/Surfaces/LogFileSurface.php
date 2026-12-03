<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Logs\Surfaces;

use Flute\Admin\Packages\Logs\Services\LogViewerService;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\ComponentRenderer;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Surface\Contracts\AdminSurface;
use Flute\Admin\UI\Table\Column;
use Flute\Admin\UI\Table\Table;
use Flute\Admin\UI\Table\TableState;
use Throwable;

/**
 * The newest entries of one log file, read-only. The file name is the row id; the service refuses anything outside storage/logs.
 */
final class LogFileSurface implements AdminSurface
{
    public const ID = 'logs.file';

    private const LINES = 30;

    public function id(): string
    {
        return self::ID;
    }

    public function authorize(PageContext $context): bool
    {
        return $context->can('admin.system');
    }

    public function actions(PageContext $context): ActionRegistry
    {
        return new ActionRegistry();
    }

    public function resolveRecord(PageContext $context): ?object
    {
        return null;
    }

    public function recordAbility(): ?string
    {
        return null;
    }

    public function recordFallbackPermission(): ?string
    {
        return null;
    }

    public function render(PageContext $context): ?string
    {
        $name = (string) $context->input('id');

        try {
            $entries = app(LogViewerService::class)->getLogContent($name, self::LINES);
        } catch (Throwable) {
            return null;
        }

        $rows = [];
        foreach ($entries as $i => $entry) {
            $level = (string) ( $entry['level'] ?? 'info' );
            $label = __('admin-logs.level_labels.' . $level);
            $message = strtok(str_replace('<br>', "\n", (string) ( $entry['message'] ?? '' )), "\n");
            $rows[] = [
                'id' => (string) $i,
                'datetime' => (string) ( $entry['datetime'] ?? '' ),
                'level' => $label === 'admin-logs.level_labels.' . $level ? ucfirst($level) : $label,
                'message' => mb_strimwidth($message !== false ? $message : '', 0, 300, '…'),
            ];
        }

        return ( new ComponentRenderer() )->render(Schema::make([
            Table::make('logs-file-entries')
                ->columns([
                    Column::make('datetime', 'admin-logs.labels.date')->view('admin::ui.cells.muted-date'),
                    Column::make('level', 'admin-logs.labels.level')->badge(),
                    Column::make('message', 'admin-logs.labels.message'),
                ])
                ->state(TableState::fromQuery([], 'logs-file-entries', [], []))
                ->rows($rows)
                ->total(count($rows))
                ->footer(false)
                ->emptyText(__('admin-logs.file_view.empty')),
        ]));
    }
}
