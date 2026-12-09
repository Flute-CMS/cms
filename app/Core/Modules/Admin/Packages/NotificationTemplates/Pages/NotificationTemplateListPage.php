<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\NotificationTemplates\Pages;

use Flute\Admin\Packages\NotificationTemplates\Handlers\BulkDeleteTemplatesAction;
use Flute\Admin\Packages\NotificationTemplates\Handlers\BulkToggleTemplatesAction;
use Flute\Admin\Packages\NotificationTemplates\Handlers\DeleteTemplateAction;
use Flute\Admin\Packages\NotificationTemplates\Handlers\EditTemplateAction;
use Flute\Admin\Packages\NotificationTemplates\Handlers\ResetTemplateAction;
use Flute\Admin\Packages\NotificationTemplates\Handlers\ToggleTemplateAction;
use Flute\Admin\Packages\NotificationTemplates\Queries\NotificationTemplateListQuery;
use Flute\Admin\Packages\NotificationTemplates\Tables\NotificationTemplateColumns;
use Flute\Admin\Packages\NotificationTemplates\Tables\NotificationTemplateFilters;
use Flute\Admin\Support\HubTabs;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Table\BulkAction;
use Flute\Admin\UI\Table\RowAction;
use Flute\Admin\UI\Table\Table;
use Flute\Admin\UI\Table\TableState;
use Flute\Core\Database\Entities\NotificationTemplate;
use Flute\Core\Modules\Notifications\Services\NotificationTemplateService;

/** Notification templates list: one reactive identity-first table with per-row and bulk actions. */
final class NotificationTemplateListPage extends Page
{
    public function title(): ?string
    {
        return 'admin-notifications.title.list';
    }

    public function permission(): string|array|null
    {
        return 'admin.notifications.view';
    }

    public function schema(PageContext $ctx): Schema
    {
        $state = TableState::fromQuery(
            $ctx->all(),
            'notification-templates-table',
            ['key', 'module', 'priority'],
            ['status', 'module'],
        );

        $data = ( new NotificationTemplateListQuery() )->paginate($state);

        $table = Table::make('notification-templates-table')
            ->prop('compact', true)
            ->columns(NotificationTemplateColumns::columns())
            ->filters(NotificationTemplateFilters::filters())
            ->searchable(['key', 'title', 'module'])
            ->selectable()
            ->state($state)
            ->rows($data['rows'])
            ->total($data['total'])
            ->emptyText(__('admin-notifications.list_empty'))
            ->rowActions([
                RowAction::make('editTemplate', __('def.edit'))->icon('sl.linear.pen-2')->color('primary'),
                RowAction::make('toggleTemplate', __('admin-notifications.disable'))
                    ->icon('sl.linear.close-circle')
                    ->color('default')
                    ->visibleWhen(static fn(array $row): bool => !empty($row['status']['enabled'])),
                RowAction::make('toggleTemplate', __('admin-notifications.enable'))
                    ->icon('sl.linear.check-circle')
                    ->color('success')
                    ->visibleWhen(static fn(array $row): bool => empty($row['status']['enabled'])),
                RowAction::make('resetTemplate', __('admin-notifications.reset'))
                    ->icon('sl.linear.restart')
                    ->color('warning')
                    ->confirmText(__('admin-notifications.confirms.reset'))
                    ->visibleWhen(static fn(array $row): bool => !empty($row['status']['resettable'])),
                RowAction::make('deleteTemplate', __('def.delete'))
                    ->icon('sl.linear.trash-bin-trash')
                    ->color('danger')
                    ->confirmText(__('admin-notifications.confirms.delete')),
            ])
            ->bulkActions([
                BulkAction::make('bulkEnableTemplates', __('admin-notifications.bulk.enable'))
                    ->icon('sl.linear.check-circle')
                    ->color('success'),
                BulkAction::make('bulkDisableTemplates', __('admin-notifications.bulk.disable'))
                    ->icon('sl.linear.close-circle')
                    ->color('warning'),
                BulkAction::make('bulkDeleteTemplates', __('def.delete'))
                    ->icon('sl.linear.trash-bin-trash')
                    ->color('danger')
                    ->confirmText(__('def.are_you_sure')),
            ]);
        // Rows open the template's own editor page (each row carries `_href`).

        $total = rep(NotificationTemplate::class)->select()->count();
        $active = rep(NotificationTemplate::class)->select()->where('is_enabled', true)->count();
        $customized = NotificationTemplateListQuery::changedCount();

        $catalog = app(NotificationTemplateService::class)->getChannels();

        $header = Component::make('page-header', 'notification-templates-header')->props([
            'title' => 'admin-notifications.title.list',
            'description' => 'admin-notifications.title.description',
            'icon' => 'sl.linear.bell-bing',
            'docs' => 'site/notifications',
        ]);

        $components = [
            $header,
            HubTabs::notifications(),
        ];

        if (empty($catalog['email']['enabled'])) {
            $components[] = Component::make('alert', 'notification-templates-email-off')
                ->props([
                    'variant' => 'warning',
                    'title' => 'admin-notifications.alerts.email_off',
                    'text' => 'admin-notifications.alerts.email_off_text',
                ])
                ->child(Component::make('button', 'notification-templates-mail-settings')->props([
                    'label' => 'admin-notifications.alerts.mail_settings',
                    'icon' => 'sl.linear.letter',
                    'variant' => 'secondary',
                    'href' => '/admin/main-settings#mailing~smtp',
                ]));
        }

        $components[] = Component::make('list-tabs', 'notification-templates-tabs')->props([
            'table' => 'notification-templates-table',
            'filter' => 'status',
            'tabs' => [
                ['value' => '', 'label' => 'admin-notifications.filters.all', 'count' => $total],
                ['value' => 'active', 'label' => 'admin-notifications.filters.active', 'count' => $active],
                [
                    'value' => 'inactive',
                    'label' => 'admin-notifications.filters.inactive',
                    'count' => $total - $active,
                ],
                [
                    'value' => 'customized',
                    'label' => 'admin-notifications.filters.customized',
                    'count' => $customized,
                ],
            ],
        ]);

        $components[] = $table;

        return Schema::make($components);
    }

    public function actions(PageContext $ctx): ActionRegistry
    {
        $registry = new ActionRegistry();

        $idResolver = static fn(PageContext $c): ?object => ( $id = (int) $c->input('id') ) > 0
            ? NotificationTemplate::findByPK($id)
            : null;

        $registry->register(
            ActionDescriptor::make('editTemplate')
                ->authorize('admin.notifications')
                ->authorizeRecord($idResolver, 'notificationTemplate.update', 'admin.notifications')
                ->handler(EditTemplateAction::class),
        );

        $registry->register(
            ActionDescriptor::make('toggleTemplate')
                ->authorize('admin.notifications')
                ->authorizeRecord($idResolver, 'notificationTemplate.update', 'admin.notifications')
                ->handler(ToggleTemplateAction::class),
        );

        $registry->register(
            ActionDescriptor::make('resetTemplate')
                ->authorize('admin.notifications')
                ->authorizeRecord($idResolver, 'notificationTemplate.reset', 'admin.notifications')
                ->handler(ResetTemplateAction::class),
        );

        $registry->register(
            ActionDescriptor::make('deleteTemplate')
                ->authorize('admin.notifications')
                ->authorizeRecord($idResolver, 'notificationTemplate.delete', 'admin.notifications')
                ->handler(DeleteTemplateAction::class),
        );

        // Bulk actions authorize each id individually inside their handler.
        $registry->register(
            ActionDescriptor::make('bulkEnableTemplates')
                ->authorize('admin.notifications')
                ->handler(new BulkToggleTemplatesAction(true)),
        );

        $registry->register(
            ActionDescriptor::make('bulkDisableTemplates')
                ->authorize('admin.notifications')
                ->handler(new BulkToggleTemplatesAction(false)),
        );

        $registry->register(
            ActionDescriptor::make('bulkDeleteTemplates')
                ->authorize('admin.notifications')
                ->handler(BulkDeleteTemplatesAction::class),
        );

        return $registry;
    }
}
