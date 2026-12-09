<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Announcements\Pages;

use Flute\Admin\Packages\Announcements\Queries\AnnouncementListQuery;
use Flute\Admin\Packages\Announcements\Support\AnnouncementActions;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Table\Column;
use Flute\Admin\UI\Table\RowAction;
use Flute\Admin\UI\Table\Table;
use Flute\Admin\UI\Table\TableState;

/**
 * Announcements: one table, the state tabs are its only filter. A row opens
 * the announcement's own page (form beside a live preview).
 */
final class AnnouncementListPage extends Page
{
    public const TABLE = 'announcements-table';

    public const TABS = 'announcements-tabs';

    public function title(): ?string
    {
        return 'admin-announcements.title';
    }

    public function permission(): string|array|null
    {
        return 'admin.announcements.view';
    }

    public function schema(PageContext $ctx): Schema
    {
        $state = TableState::fromQuery($ctx->all(), self::TABLE, ['priority', 'id'], ['state']);
        $query = new AnnouncementListQuery();
        $data = $query->paginate($state);
        $counts = $query->counts();
        $canWrite = $ctx->can('admin.announcements');
        $active = static fn(array $row): bool => in_array($row['state'] ?? '', ['live', 'scheduled'], true);

        $table = Table::make(self::TABLE)
            ->columns([
                Column::make('name', 'admin-announcements.table.announcement')->view('admin-announcements::cells.name'),
                Column::make('when', 'admin-announcements.table.when')
                    ->width('240px')
                    ->view('admin-announcements::cells.when'),
                Column::make('state', 'admin-announcements.table.status')
                    ->align('right')
                    ->width('150px')
                    ->view('admin-announcements::cells.status'),
            ])
            ->searchable(['name'])
            ->state($state)
            ->rows($data['rows'])
            ->total($data['total'])
            ->emptyText(__(
                $counts['all'] > 0 ? 'admin-announcements.empty.filtered' : 'admin-announcements.empty.title',
            ))
            ->rowActions(
                $canWrite
                    ? [
                        RowAction::make('duplicateAnnouncement', __('admin-announcements.buttons.duplicate'))->icon(
                            'sl.linear.copy',
                        ),
                        RowAction::make('endAnnouncement', __('admin-announcements.buttons.end'))
                            ->icon('sl.linear.stop-circle')
                            ->visibleWhen($active)
                            ->confirmText(__('admin-announcements.confirms.end')),
                        RowAction::make('deleteAnnouncement', __('admin-announcements.buttons.delete'))
                            ->icon('sl.linear.trash-bin-trash')
                            ->color('danger')
                            ->confirmText(__('admin-announcements.confirms.delete')),
                    ] : [],
            );

        if ($counts['all'] === 0) {
            $table->emptyView('admin-announcements::empty', ['canWrite' => $canWrite]);
        }

        $header = Component::make('page-header', 'announcements-header')
            ->props([
                'title' => 'admin-announcements.title',
                'description' => 'admin-announcements.description',
                'docs' => 'site/announcements',
            ])
            ->children(
                $canWrite
                    ? [
                        Component::make('button', 'announcements-add')->props([
                            'label' => 'admin-announcements.buttons.add',
                            'href' => (string) url('/admin/announcements/new'),
                            'variant' => 'primary',
                            'icon' => 'sl.linear.add-circle',
                        ]),
                    ] : [],
            );

        $tabs = [['value' => '', 'label' => 'def.all', 'count' => $counts['all']]];
        foreach (['live', 'scheduled', 'draft', 'ended'] as $key) {
            if ($counts[$key] > 0) {
                $tabs[] = ['value' => $key, 'label' => 'admin-announcements.tabs.' . $key, 'count' => $counts[$key]];
            }
        }

        return Schema::make([
            $header,
            Component::make('list-tabs', self::TABS)->props([
                'table' => self::TABLE,
                'filter' => 'state',
                'tabs' => $counts['all'] > 0 ? $tabs : [],
            ]),
            $table,
        ]);
    }

    public function actions(PageContext $ctx): ActionRegistry
    {
        return AnnouncementActions::register(new ActionRegistry(), [self::TABLE, self::TABS]);
    }
}
