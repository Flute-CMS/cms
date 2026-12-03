<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Support;

use Flute\Admin\Packages\Server\Queries\ServerDeliveryQueueQuery;
use Flute\Admin\Packages\Server\Surfaces\ServerLinkCommandSurface;
use Flute\Admin\Packages\Server\Tables\CommandDeliveryColumns;
use Flute\Admin\UI\Form\Fields\ButtonGroup;
use Flute\Admin\UI\Form\Fields\Input;
use Flute\Admin\UI\Form\Fields\KeyValue;
use Flute\Admin\UI\Form\Fields\Picker;
use Flute\Admin\UI\Form\Fields\Radio;
use Flute\Admin\UI\Form\Fields\SwitchField;
use Flute\Admin\UI\Form\Form;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Table\Table;
use Flute\Admin\UI\Table\TableState;
use Flute\Core\Api\GameLink\LinkIdentity;
use Flute\Core\Api\GameLink\LinkLiveState;
use Flute\Core\Api\Http\Controllers\LinkApiController;
use Flute\Core\Database\Entities\Server;

/**
 * GameLink power-user sections on the Plugins tab, not cards.
 */
final class LinkTabBuilder
{
    public const QUEUE_ID = 'server-connect-queue';

    /** @return list<Component> */
    public static function advanced(PageContext $ctx, Server $server): array
    {
        $state = LinkLiveState::get($server->id);
        $action = (string) url('/admin/ui/action?_surface=server.edit&_action=saveLinkSettings&id=' . $server->id);
        $sections = [];

        if ($state !== null) {
            $sections[] = Component::make('section', 'sv-link-state')
                ->props(['title' => 'admin-server.plugins.link.state'])
                ->children([self::facts($state)]);
        }

        $sections[] = Component::make('section', 'sv-link-security')
            ->props(['title' => 'admin-server.plugins.link.security'])
            ->children([self::settingsForm($server, $action)]);

        $sections[] = Component::make('section', 'sv-link-queue')
            ->props(['title' => 'admin-server.plugins.link.queue'])
            ->children([
                self::raw('sv-link-queue-head', 'admin-server::server-view.link-queue-head', ['server' => $server]),
                self::queueTable($ctx, $server),
            ]);

        $sections[] = Component::make('section', 'sv-link-menu')
            ->props(['title' => 'admin-server.plugins.link.menu'])
            ->children([self::raw('sv-link-menu-row', 'admin-server::server-view.link-menu-row', [
                'href' => (string) url('/admin/servers/menu?server=' . $server->id),
            ])]);

        return $sections;
    }

    /** The "send a command" form, shown in {@see ServerLinkCommandSurface}. */
    public static function sendForm(Server $server): Form
    {
        $actions = array_values(array_filter(
            array_map('strval', LinkLiveState::actions($server->id)),
            static fn(string $action): bool => $action !== '' && $action !== 'raw',
        ));

        return Form::make('server-link-send')
            ->action((string) url('/admin/ui/action?_surface=server.edit&_action=sendLinkCommand&id=' . $server->id))
            ->method('post')
            ->dirtyGuard(false)
            ->fields([
                ButtonGroup::make('kind', __('admin-server.link.kind'))
                    ->options([
                        'raw' => __('admin-server.link.kind_raw'),
                        'action' => __('admin-server.link.kind_action'),
                    ])
                    ->value('raw'),
                Component::make('when', 'server-link-send-raw')
                    ->props(['field' => 'kind', 'value' => 'raw'])
                    ->children([
                        Input::make('command', __('admin-server.link.command'))
                            ->placeholder('say Hello from {player}')
                            ->help(__('admin-server.link.command_help')),
                    ]),
                Component::make('when', 'server-link-send-args')
                    ->props(['field' => 'kind', 'value' => 'action'])
                    ->children([
                        // What the plugin said it can do; a name is typed only while it is silent.
                        Picker::make('action', __('admin-server.link.action'))
                            ->options(array_combine($actions, $actions))
                            ->single()
                            ->allowCustom()
                            ->help(__(
                                'admin-server.link.' . ( $actions === [] ? 'action_help_offline' : 'action_help' ),
                            )),
                        KeyValue::make('args', __('admin-server.link.args'))->help(__('admin-server.link.args_help')),
                    ]),
                Picker::make('identity', __('admin-server.link.identity'))
                    ->options(self::onlinePlayers($server))
                    ->single()
                    ->allowCustom()
                    ->help(__('admin-server.link.identity_help')),
                SwitchField::make('require_online', __('admin-server.link.require_online'))->value(false),
                Component::make('button', 'server-link-send-submit')->props([
                    'type' => 'submit',
                    'variant' => 'primary',
                    'label' => 'admin-server.link.send',
                ]),
            ]);
    }

    /**
     * Who is on the server right now, as picker rows (value = `type:id`).
     *
     * @return array<string, array{label: string, desc: string}>
     */
    private static function onlinePlayers(Server $server): array
    {
        $options = [];
        foreach ((array) ( LinkLiveState::get($server->id)['players'] ?? [] ) as $player) {
            $type = (string) ( $player['identity']['type'] ?? '' );
            $value = (string) ( $player['identity']['value'] ?? '' );
            if ($type === '' || $value === '') {
                continue;
            }
            $options[$type . ':' . $value] = [
                'label' => (string) ( $player['name'] ?? $value ),
                'desc' => $type . ':' . $value,
            ];
        }

        return $options;
    }

    /** @param array<string, mixed> $state */
    private static function facts(array $state): Component
    {
        $platform = (array) ( $state['platform'] ?? [] );
        $metrics = (array) ( $state['metrics'] ?? [] );

        return Component::make('fact-list', 'sv-link-facts')->props([
            'columns' => 2,
            'items' => [
                [
                    'label' => 'admin-server.link.plugin',
                    'value' => trim(( $platform['plugin'] ?? '' ) . ' · ' . ( $platform['software'] ?? '' ), ' ·'),
                ],
                ['label' => 'admin-server.link.game', 'value' => (string) ( $platform['game'] ?? '' )],
                [
                    'label' => 'admin-server.link.players',
                    'value' =>
                        count((array) ( $state['players'] ?? [] )) . ' / ' . (int) ( $state['max_players'] ?? 0 ),
                ],
                ['label' => 'admin-server.link.tps', 'value' => isset($metrics['tps']) ? (string) $metrics['tps'] : ''],
                [
                    'label' => 'admin-server.link.actions',
                    'value' => implode(', ', (array) ( $platform['actions'] ?? [] )),
                ],
            ],
        ]);
    }

    private static function settingsForm(Server $server, string $action): Form
    {
        $modes = app(LinkIdentity::class)->modesFor($server);
        $mode = LinkIdentity::authMode($server);
        $account = [
            SwitchField::make(LinkApiController::SETTING_ALLOW_CHARGE, __('admin-server.link.allow_charge'))
                ->help(__('admin-server.link.allow_charge_help'))
                ->value((bool) $server->getSetting(LinkApiController::SETTING_ALLOW_CHARGE)),
            SwitchField::make(LinkApiController::SETTING_ALLOW_LOGIN, __('admin-server.link.allow_login'))
                ->help(__('admin-server.link.allow_login_help'))
                ->value((bool) $server->getSetting(LinkApiController::SETTING_ALLOW_LOGIN)),
        ];

        // One fitting mode (Steam games) leaves nothing to pick; in plain offline mode nobody may act as an account.
        $fields = count($modes) > 1
            ? [
                Radio::make(LinkIdentity::SETTING_AUTH_MODE, __('admin-server.link.auth_mode'))
                    ->options(array_combine($modes, array_map(static fn(string $m): array => [
                        __('admin-server.link.auth_mode_' . $m),
                        __('admin-server.link.auth_mode_' . $m . '_desc'),
                    ], $modes)))
                    ->help(__('admin-server.link.auth_mode_help'))
                    ->value($mode),
                Component::make('when', 'server-link-account')
                    ->props([
                        'field' => LinkIdentity::SETTING_AUTH_MODE,
                        'value' => implode(',', array_diff($modes, [LinkIdentity::MODE_OFFLINE])),
                    ])
                    ->children($account),
            ]
            : $account;

        return Form::make('server-link-settings')->action($action)->method('post')->fields($fields);
    }

    private static function queueTable(PageContext $ctx, Server $server): Table
    {
        $state = TableState::fromQuery($ctx->all(), self::QUEUE_ID, ['createdAt', 'status'], []);
        $data = ( new ServerDeliveryQueueQuery() )->paginate($state, $server->id);

        return Table::make(self::QUEUE_ID)
            ->columns(CommandDeliveryColumns::columns())
            ->state($state)
            ->rows($data['rows'])
            ->total($data['total'])
            ->emptyText(__('admin-server.connect.queue_empty'));
    }

    /** @param array<string, mixed> $data */
    private static function raw(string $id, string $view, array $data): Component
    {
        return Component::make('raw', $id)->props(['html' => (string) view($view, $data)->toHtml()]);
    }
}
