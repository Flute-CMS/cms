<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Bots\Pages;

use Flute\Admin\Packages\Bots\Support\BotCommandActions;
use Flute\Admin\Packages\Bots\Support\BotCommandRows;
use Flute\Admin\Packages\Bots\Support\BotCommandSettings;
use Flute\Admin\Packages\Bots\Support\BotMenuSync;
use Flute\Admin\Packages\Discord\Support\DiscordState;
use Flute\Admin\Packages\Telegram\Support\TelegramState;
use Flute\Admin\Support\HubTabs;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Table\Column;
use Flute\Admin\UI\Table\RowAction;
use Flute\Admin\UI\Table\Table;
use Flute\Admin\UI\Table\TableState;
use Flute\Core\Bots\BotCommands;
use Flute\Core\Bots\Discord\DiscordApi;

final class BotCommandsPage extends Page
{
    public const PERMISSION = 'admin.socials';

    public const TABLE = 'bots-commands-table';

    public const GREETING = 'bots-greeting';

    public const MENU = 'bots-menu-state';

    public function title(): ?string
    {
        return 'admin-bots.title';
    }

    public function permission(): string|array|null
    {
        return self::PERMISSION;
    }

    public function schema(PageContext $ctx): Schema
    {
        $commands = app(BotCommands::class);
        $state = TableState::fromQuery($ctx->all(), self::TABLE);
        $rows = $state->matching(BotCommandRows::rows($commands), ['name', 'description']);

        return Schema::make([
            Component::make('page-header', 'bots-header')
                ->props([
                    'title' => 'admin-bots.title',
                    'description' => 'admin-bots.description',
                    'docs' => 'integrations/bots#commands',
                ])
                ->children(
                    self::noBot()
                        ? []
                        : [
                            Component::make('button', 'bots-sync')->props([
                                'label' => 'admin-bots.sync.button',
                                'variant' => 'secondary',
                                'action' => 'syncBotMenus',
                            ]),
                        ],
                ),
            ...( HubTabs::bots($ctx) !== null ? [HubTabs::bots($ctx)] : [] ),
            Component::make('stack', self::MENU)->children(self::menuState($ctx)),
            self::table($rows, $state),
            self::greeting($commands),
        ]);
    }

    /** @param list<array{group: string}> $rows */
    private static function table(array $rows, TableState $state): Table
    {
        $table = Table::make(self::TABLE)
            ->columns([
                Column::make('name', __('admin-bots.columns.command'))->view('admin-bots::cells.command'),
                Column::make('enabled', __('admin-bots.columns.enabled'))->view('admin::ui.cells.toggle', [
                    'action' => 'toggleBotCommand',
                    'lockedKey' => 'locked',
                    'lockedLabel' => 'admin-bots.help_locked',
                ]),
                Column::make('platforms', __('admin-bots.columns.platforms'))->view('admin-bots::cells.platforms'),
                Column::make('featured', __('admin-bots.columns.greeting'))
                    ->hint('admin-bots.columns.greeting_hint')
                    ->view('admin::ui.cells.toggle', ['action' => 'toggleBotGreeting']),
            ])
            ->searchable(['name', 'description'])
            ->prop('searchPlaceholder', 'admin-bots.search')
            ->state($state)
            ->rows($rows)
            ->total(count($rows))
            ->footer(false)
            ->emptyText(__('admin-bots.empty.title'))
            ->prop('emptyHint', 'admin-bots.empty.sub')
            ->rowActions([
                RowAction::make('editBotCommand', __('admin-bots.edit.action'))->icon('sl.linear.pen'),
            ]);

        $groups = BotCommandRows::groups($rows);

        return count($groups) > 1 ? $table->groupBy('group', $groups, null) : $table;
    }

    private static function greeting(BotCommands $commands): Component
    {
        $order = BotCommandRows::greeting($commands);
        $item = static fn(string $key): array => [
            'id' => $key,
            'label' => '/' . $commands->nameOf($key),
            'meta' => $commands->describe($key),
        ];
        $zone = static fn(string $group, string $label): array => [
            'id' => 'bots-greeting-' . $group,
            'label' => __($label),
            'items' => array_map($item, $order[$group]),
            'saveUrl' => url('/admin/bots') . '?_action=saveBotGreeting',
            'maxLevels' => 1,
            'group' => 'bots-greeting-' . $group,
        ];

        return Component::make('card', self::GREETING)
            ->props([
                'title' => 'admin-bots.greeting.title',
                'description' => __('admin-bots.greeting.description', [':public' => BotCommands::GREETING_PUBLIC]),
            ])
            ->children([
                $order['public'] === [] && $order['staff'] === []
                    ? Component::make('raw', 'bots-greeting-empty')->props(['text' => __('admin-bots.greeting.empty')])
                    : Component::make('sortable-tree', 'bots-greeting-order')->props([
                        'zones' => array_values(array_filter(
                            [
                                $zone('public', 'admin-bots.greeting.public'),
                                $zone('staff', 'admin-bots.greeting.staff'),
                            ],
                            static fn(array $zone): bool => $zone['items'] !== [],
                        )),
                        'maxLevels' => 1,
                    ]),
            ]);
    }

    private static function noBot(): bool
    {
        $discord = DiscordApi::settings();

        return (
            (string) config('app.telegram_bot_token', '') === ''
            && ( $discord['token'] === '' || $discord['application_id'] === '' )
        );
    }

    /** @return list<Component> */
    private static function menuState(PageContext $ctx): array
    {
        $failed = BotMenuSync::failures();
        if ($failed !== []) {
            return [
                Component::make('alert', 'bots-menu-failed')->props([
                    'variant' => 'danger',
                    'title' => 'admin-bots.sync.failed_title',
                    'text' => implode(' · ', $failed),
                ]),
            ];
        }

        if (BotCommandSettings::isStale()) {
            return [
                Component::make('alert', 'bots-menu-stale')->props([
                    'variant' => 'warning',
                    'title' => 'admin-bots.sync.stale_title',
                    'text' => 'admin-bots.sync.stale_text',
                ]),
            ];
        }

        if (self::noBot()) {
            return [
                Component::make('alert', 'bots-none')
                    ->props([
                        'variant' => 'warning',
                        'title' => 'admin-bots.none.title',
                        'text' => 'admin-bots.none.text',
                    ])
                    ->child(Component::make('button', 'bots-none-connect')->props([
                        'label' => 'admin-bots.none.action',
                        'variant' => 'secondary',
                        'href' => (string) url($ctx->can('admin.boss') ? TelegramState::URL : DiscordState::URL),
                    ])),
            ];
        }

        return [];
    }

    public function actions(PageContext $ctx): ActionRegistry
    {
        $registry = new ActionRegistry();
        foreach ([
            'toggleBotCommand' => BotCommandActions::toggle(...),
            'setBotPlatforms' => BotCommandActions::platforms(...),
            'toggleBotGreeting' => BotCommandActions::greeting(...),
            'saveBotGreeting' => BotCommandActions::order(...),
            'syncBotMenus' => BotMenuSync::run(...),
        ] as $name => $handler) {
            $registry->register(ActionDescriptor::make($name)->authorize(self::PERMISSION)->handler($handler));
        }
        $registry->register(
            ActionDescriptor::make('editBotCommand')
                ->authorize(self::PERMISSION)
                ->handler(BotCommandActions::edit(...)),
        );

        return $registry;
    }
}
