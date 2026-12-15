<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Pages;

use Cycle\Database\Injection\Parameter;
use Flute\Admin\Packages\Server\Queries\ServerDeliveryQueueQuery;
use Flute\Admin\Packages\Server\Support\DeliveryActions;
use Flute\Admin\Packages\Server\Support\LinkSetup;
use Flute\Admin\Packages\Server\Support\ServersArea;
use Flute\Admin\Packages\Server\Tables\CommandDeliveryColumns;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Onboarding\OnboardingState;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Table\Filter;
use Flute\Admin\UI\Table\Table;
use Flute\Admin\UI\Table\TableState;
use Flute\Core\Database\Entities\CommandDelivery;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Servers\CommandDeliveryQueue;

/**
 * Deliveries the site sent to game servers that did not get through; opens on those needing a person.
 */
final class ServerDeliveriesPage extends Page
{
    public const TABLE = 'deliveries-table';
    public const SERVER_TABLE = 'server-deliveries';

    private const FILTERS = ['status', 'server', 'source'];

    public function title(): ?string
    {
        return 'admin-server.deliveries.title';
    }

    public function permission(): string|array|null
    {
        return 'admin.servers.view';
    }

    public function schema(PageContext $ctx): Schema
    {
        return Schema::make([
            Component::make('page-header', 'deliveries-header')->props([
                'title' => 'admin-server.deliveries.title',
                'description' => 'admin-server.deliveries.description',
                'icon' => 'sl.linear.server',
                'docs' => 'servers/deliveries',
            ]),
            ServersArea::tabs(),
            ...self::noLinkHint($ctx),
            self::table(self::withShortLinks($ctx->all()), self::TABLE, null, $ctx->can('admin.servers')),
        ]);
    }

    /** @return list<Component> */
    private static function noLinkHint(PageContext $ctx): array
    {
        if (!OnboardingState::hintOpen('servers-deliveries-no-link') || !$ctx->can('admin.servers')) {
            return [];
        }
        $failed = db()
            ->select('server_id')
            ->from('command_deliveries')
            ->where('status', 'in', new Parameter([CommandDelivery::STATUS_FAILED, CommandDelivery::STATUS_EXPIRED]))
            ->where('server_id', 'in', db()->select('id')->from('servers')->where('connect_token_prefix', null))
            ->where(static function ($reason): void {
                $reason->where('last_error', null)->orWhere('last_error', '!=', CommandDeliveryQueue::REASON_CANCELLED);
            })
            ->distinct()
            ->limit(2)
            ->fetchAll(\PDO::FETCH_COLUMN);
        if ($failed === []) {
            return [];
        }
        $only = count($failed) === 1 ? Server::findByPK((int) $failed[0]) : null;

        return [Component::make('hint', 'deliveries-no-link')
            ->props([
                'key' => 'servers-deliveries-no-link',
                'title' => 'admin-server.hints.deliveries_no_link_title',
                'text' => 'admin-server.hints.deliveries_no_link',
            ])
            ->children([
                $only instanceof Server
                    ? Component::make('button', 'deliveries-no-link-action')->props([
                        'label' => 'admin-server.hints.link_action',
                        'variant' => 'secondary',
                        'href' => ServerViewPage::tabUrl($only, 'plugins'),
                    ])
                    : LinkSetup::button('deliveries-no-link-action'),
            ])];
    }

    /**
     * Modules link here as `?source=rewards&server=3&q=grant:812`; the table reads its
     * own namespaced parameters, which win when both are present.
     *
     * @param array<string, mixed> $query
     * @return array<string, mixed>
     */
    private static function withShortLinks(array $query): array
    {
        foreach (self::FILTERS as $key) {
            if (is_scalar($query[$key] ?? null) && is_array($query[self::TABLE . '_filters'] ?? [])) {
                $query[self::TABLE . '_filters'][$key] ??= $query[$key];
            }
        }
        if (is_scalar($query['q'] ?? null)) {
            $query[self::TABLE . '_q'] ??= $query['q'];
        }

        return $query;
    }

    public function actions(PageContext $ctx): ActionRegistry
    {
        return DeliveryActions::register(new ActionRegistry(), self::TABLE);
    }

    /**
     * The one deliveries table: every server's on this screen, one server's on its page.
     *
     * @param array<string, mixed> $query
     */
    public static function table(array $query, string $id, ?int $serverId, bool $canManage): Table
    {
        $source = new ServerDeliveryQueueQuery();
        $filters = $serverId === null ? self::FILTERS : ['status', 'source'];
        $state = TableState::fromQuery($query, $id, ['createdAt', 'status'], $filters);
        $data = $source->paginate($state, $serverId, problems: true);

        $statuses = [ServerDeliveryQueueQuery::ALL => (string) __('admin-server.deliveries.all')];
        foreach (CommandDelivery::STATUSES as $status) {
            $statuses[$status] = (string) __('admin-server.connect.status.' . $status);
        }

        $servers = [];
        foreach ($serverId === null ? Server::findAll() : [] as $server) {
            $servers[$server->id] = $server->name;
        }

        $table = Table::make($id)
            ->columns(CommandDeliveryColumns::columns(withServer: $serverId === null))
            ->filters([
                Filter::choices(
                    'status',
                    __('admin.filters.status_label'),
                    $statuses,
                    __('admin-server.deliveries.problems'),
                ),
                ...(
                    $serverId === null
                        ? [Filter::choices('server', __('admin-server.deliveries.columns.server'), $servers)]
                        : []
                ),
                Filter::choices('source', __('admin-server.connect.columns.source_module'), $source->sources()),
            ])
            ->searchable(['command', 'player', 'dedupe_key'])
            ->state($state)
            ->rows($data['rows'])
            ->total($data['total'])
            ->emptyText(__('admin-server.deliveries.empty'));

        return $canManage
            ? $table
                ->selectable()
                ->rowActions(DeliveryActions::rowActions())
                ->bulkActions(DeliveryActions::bulkActions())
            : $table;
    }
}
