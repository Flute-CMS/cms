<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\ApiIntegrations\Pages;

use Flute\Admin\Packages\ApiIntegrations\Handlers\BulkDeleteWebhooksAction;
use Flute\Admin\Packages\ApiIntegrations\Handlers\DeleteWebhookAction;
use Flute\Admin\Packages\ApiIntegrations\Handlers\OpenCreateWebhookAction;
use Flute\Admin\Packages\ApiIntegrations\Handlers\OpenEditWebhookAction;
use Flute\Admin\Packages\ApiIntegrations\Handlers\RotateWebhookSecretAction;
use Flute\Admin\Packages\ApiIntegrations\Handlers\TestWebhookAction;
use Flute\Admin\Packages\ApiIntegrations\Handlers\ToggleWebhookAction;
use Flute\Admin\Packages\ApiIntegrations\Queries\WebhookListQuery;
use Flute\Admin\Packages\ApiIntegrations\Surfaces\WebhookCreateSurface;
use Flute\Admin\Packages\ApiIntegrations\Surfaces\WebhookEditSurface;
use Flute\Admin\Packages\ApiIntegrations\Tables\WebhookColumns;
use Flute\Admin\Packages\ApiKey\Support\SecretReveal;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Onboarding\Docs;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Table\BulkAction;
use Flute\Admin\UI\Table\RowAction;
use Flute\Admin\UI\Table\Table;
use Flute\Admin\UI\Table\TableState;
use Flute\Core\Database\Entities\WebhookSubscription;
use Flute\Core\Queue\QueueService;
use Flute\Core\Webhooks\WebhookService;

/**
 * Webhook subscriptions: HTTPS endpoints that receive signed deliveries; the HMAC secret is revealed once. Page permission is `admin.boss`.
 */
final class WebhookListPage extends Page
{
    public function title(): ?string
    {
        return 'admin-api-integrations.webhooks.title.list';
    }

    public function permission(): string|array|null
    {
        return 'admin.boss';
    }

    public function schema(PageContext $ctx): Schema
    {
        $state = TableState::fromQuery(
            $ctx->all(),
            'webhooks-table',
            ['url', 'active', 'failureCount', 'createdAt'],
            [],
        );

        $data = ( new WebhookListQuery() )->paginate($state);

        $table = Table::make('webhooks-table')
            ->columns(WebhookColumns::columns())
            ->searchable(['url'])
            ->selectable()
            ->state($state)
            ->rows($data['rows'])
            ->total($data['total'])
            ->emptyText(__('admin-api-integrations.webhooks.empty'))
            ->prop('emptyHint', 'admin-api-integrations.webhooks.empty_hint')
            ->prop('emptyIcon', 'sl.linear.link-circle')
            ->prop('emptyAction', [
                'label' => 'admin-api-integrations.webhooks.buttons.add',
                'action' => 'openCreateWebhook',
            ])
            ->prop('emptyDocs', Docs::url('integrations/webhooks'))
            ->rowActions([
                RowAction::make('openEditWebhook', __('admin-api-integrations.buttons.edit'))
                    ->icon('sl.linear.pen')
                    ->color('primary'),
                RowAction::make('testWebhook', __('admin-api-integrations.webhooks.buttons.test'))
                    ->icon('sl.linear.plain')
                    ->visibleWhen(static fn(array $row): bool => !empty($row['active'])),
                RowAction::make('toggleWebhook', __('admin-api-integrations.webhooks.buttons.pause'))
                    ->icon('sl.linear.pause')
                    ->color('warning')
                    ->visibleWhen(static fn(array $row): bool => !empty($row['active'])),
                RowAction::make('toggleWebhook', __('admin-api-integrations.webhooks.buttons.resume'))
                    ->icon('sl.linear.play')
                    ->color('success')
                    ->visibleWhen(static fn(array $row): bool => empty($row['active'])),
                RowAction::make('rotateWebhookSecret', __('admin-api-integrations.webhooks.buttons.rotate'))
                    ->icon('sl.linear.refresh')
                    ->color('warning')
                    ->confirmText(__('admin-api-integrations.webhooks.confirms.rotate'))
                    ->visibleWhen(static fn(array $row): bool => ( $row['format'] ?? '' ) === WebhookService::JSON),
                RowAction::make('deleteWebhook', __('admin-api-integrations.buttons.delete'))
                    ->icon('sl.linear.trash-bin-trash')
                    ->color('danger')
                    ->confirmText(__('admin-api-integrations.webhooks.confirms.delete')),
            ])
            ->bulkActions([
                BulkAction::make('bulkDeleteWebhooks', __('admin.bulk.delete_selected'))
                    ->icon('sl.linear.trash-bin-trash')
                    ->color('danger')
                    ->confirmText(__('admin.confirms.delete_selected')),
            ])
            ->rowSurface(WebhookEditSurface::ID)
            ->prop('rowSurfaceType', 'modal');

        return Schema::make([
            Component::make('page-header', 'webhooks-header')
                ->props([
                    'title' => 'admin-api-integrations.webhooks.title.list',
                    'description' => 'admin-api-integrations.webhooks.title.description',
                    'icon' => 'sl.linear.link-circle',
                    'docs' => 'integrations/webhooks',
                ])
                ->children([
                    Component::make('button', 'webhooks-create')->props([
                        'label' => 'admin-api-integrations.webhooks.buttons.add',
                        'icon' => 'sl.linear.add-circle',
                        'variant' => 'primary',
                        'surface' => WebhookCreateSurface::ID,
                    ]),
                ]),
            ...self::deliveryAlert(),
            SecretReveal::slot('webhooks-reveal'),
            $table,
        ]);
    }

    public function actions(PageContext $ctx): ActionRegistry
    {
        $registry = new ActionRegistry();

        $registry->register(
            ActionDescriptor::make('openCreateWebhook')
                ->authorize('admin.boss')
                ->handler(OpenCreateWebhookAction::class),
        );

        $registry->register(
            ActionDescriptor::make('openEditWebhook')
                ->authorize('admin.boss')
                ->authorizeRecord($this->recordResolver(), 'webhooks.update', 'admin.boss')
                ->handler(OpenEditWebhookAction::class),
        );

        $registry->register(
            ActionDescriptor::make('toggleWebhook')
                ->requiresElevation(
                    static fn(PageContext $c): bool => (
                        (int) $c->input('id') > 0
                        && WebhookSubscription::findByPK((int) $c->input('id'))?->active === false
                    ),
                )
                ->authorize('admin.boss')
                ->authorizeRecord($this->recordResolver(), 'webhooks.update', 'admin.boss')
                ->handler(ToggleWebhookAction::class),
        );

        $registry->register(
            ActionDescriptor::make('testWebhook')
                ->authorize('admin.boss')
                ->authorizeRecord($this->recordResolver(), 'webhooks.update', 'admin.boss')
                ->handler(TestWebhookAction::class),
        );

        $registry->register(
            ActionDescriptor::make('rotateWebhookSecret')
                ->authorize('admin.boss')
                ->authorizeRecord($this->recordResolver(), 'webhooks.update', 'admin.boss')
                ->handler(RotateWebhookSecretAction::class),
        );

        $registry->register(
            ActionDescriptor::make('deleteWebhook')
                ->authorize('admin.boss')
                ->authorizeRecord($this->recordResolver(), 'webhooks.delete', 'admin.boss')
                ->handler(DeleteWebhookAction::class),
        );

        $registry->register(
            ActionDescriptor::make('bulkDeleteWebhooks')
                ->authorize('admin.boss')
                ->handler(BulkDeleteWebhooksAction::class),
        );

        return $registry;
    }

    /** @return list<Component> */
    private static function deliveryAlert(): array
    {
        $maxFailures = (int) config('api.webhooks.max_failures', 15);
        $stopped = WebhookSubscription::query()
            ->where('active', false)
            ->where('failureCount', '>=', $maxFailures)
            ->count();

        if ($stopped > 0) {
            return [
                Component::make('alert', 'webhooks-stopped')->props([
                    'variant' => 'danger',
                    'title' => 'admin-api-integrations.webhooks.alerts.stopped',
                    'text' => __('admin-api-integrations.webhooks.alerts.stopped_text', [':count' => $maxFailures]),
                ]),
            ];
        }

        if (
            app(QueueService::class)->workerAlive()
            || WebhookSubscription::query()->where('active', true)->count() === 0
        ) {
            return [];
        }

        return [
            Component::make('alert', 'webhooks-queue-off')
                ->props([
                    'variant' => 'warning',
                    'title' => 'admin-api-integrations.webhooks.alerts.queue_off',
                    'text' => 'admin-api-integrations.webhooks.alerts.queue_off_text',
                ])
                ->child(Component::make('button', 'webhooks-queue-check')->props([
                    'label' => 'admin-api-integrations.webhooks.alerts.queue_check',
                    'variant' => 'secondary',
                    'href' => (string) url('/admin/diagnostics/scheduler'),
                ])),
        ];
    }

    /**
     * @return callable(PageContext): ?object
     */
    private function recordResolver(): callable
    {
        return static fn(PageContext $c): ?object => ( $id = (int) $c->input('id') ) > 0
            ? WebhookSubscription::findByPK($id)
            : null;
    }
}
