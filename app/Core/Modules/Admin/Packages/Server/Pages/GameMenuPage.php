<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Pages;

use Flute\Admin\Packages\Server\Support\GameMenuAdmin;
use Flute\Admin\Packages\Server\Support\GameMenuPreview;
use Flute\Admin\Packages\Server\Support\LinkSetup;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Form\Fields\Select;
use Flute\Admin\UI\Form\Fields\SwitchField;
use Flute\Admin\UI\Form\Form;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Core\Api\GameLink\Menu\LinkMenuService;
use Flute\Core\Api\GameLink\Menu\MenuOverrides;
use Flute\Core\Database\Entities\LinkMenuOverride;
use Flute\Core\Database\Entities\Server;
use Flute\Core\ModulesManager\ModuleManager;
use Flute\Core\Servers\ServerGroups;

/**
 * In-game menu as the site serves it, with admin overrides per scope (every server or one) and a kill switch.
 */
final class GameMenuPage extends Page
{
    public const URL = '/admin/servers/menu';

    public function title(): ?string
    {
        return 'admin-server.menu.title';
    }

    public function permission(): string|array|null
    {
        return 'admin.servers.view';
    }

    public function schema(PageContext $ctx): Schema
    {
        $server = GameMenuAdmin::scope($ctx);
        $locale = GameMenuAdmin::locale($ctx);
        $params = ( new GameMenuAdmin() )->params($ctx);
        $overrides = app(MenuOverrides::class)->for($server?->id);
        $admin = app(LinkMenuService::class)->tree(GameMenuAdmin::context($server, $locale), withHidden: true);
        $viewer = GameMenuPreview::viewer($ctx);
        $view = GameMenuPreview::active($ctx, $server);

        return Schema::make([
            Component::make('page-header', 'game-menu-header')
                ->props([
                    'title' => 'admin-server.menu.title',
                    'description' => 'admin-server.menu.description',
                    'icon' => 'sl.linear.server',
                    'docs' => 'servers/game-menu',
                ])
                ->children([
                    // A destructive reset stays one step away, never the first control on a phone.
                    Component::make('more-menu', 'game-menu-more')->props([
                        'items' => [[
                            'label' => 'admin-server.menu.reset_all',
                            'icon' => 'sl.linear.restart',
                            'action' => 'resetGameMenu',
                            'params' => $params,
                            'confirm' => __('admin-server.menu.confirm_reset_all'),
                            'danger' => true,
                        ]],
                    ]),
                ]),
            \Flute\Admin\Packages\Server\Support\ServersArea::tabs(),
            ...(
                LinkSetup::missing()
                    ? [Component::make('alert', 'game-menu-no-link')
                        ->props([
                            'variant' => 'warning',
                            'title' => 'admin-server.hints.menu_no_link_title',
                            'text' => 'admin-server.hints.menu_no_link',
                        ])
                        ->children($ctx->can('admin.servers') ? [LinkSetup::button('game-menu-no-link-action')] : [])]
                    : []
            ),
            Component::make('raw', 'game-menu-scope')->props([
                'html' => (string) view('admin-server::game-menu.scope', [
                    'fields' => $this->scopeFields($server, $locale, $viewer, $view),
                ])->toHtml(),
            ]),
            Component::make('split', 'game-menu-body')
                ->props(['side' => 'lg', 'sticky' => true])
                ->children([
                    Component::make('stack', 'game-menu-main')
                        ->props(['gap' => 'lg'])
                        ->children([
                            $this->settingsForm($server),
                            Component::make('card', 'game-menu-tree-card')
                                ->props([
                                    'title' => 'admin-server.menu.tree_title',
                                    'description' => 'admin-server.menu.tree_desc',
                                ])
                                ->children([
                                    Component::make('sortable-tree', GameMenuAdmin::TREE_ID)->props([
                                        'items' => $this->nodes((array) ( $admin['items'] ?? [] ), $overrides, $params),
                                        'saveUrl' => url(self::URL) . '?' . http_build_query([
                                            '_action' => 'saveGameMenuOrder',
                                        ] + $params),
                                        'maxLevels' => 4,
                                        'hint' => 'admin-server.menu.tree_hint',
                                    ]),
                                ]),
                        ]),
                    Component::make('card', GameMenuAdmin::PREVIEW_ID)
                        ->props([
                            'title' => 'admin-server.menu.preview_title',
                            'description' => 'admin-server.menu.preview_desc',
                        ])
                        ->children([$this->preview($server, $locale, $viewer, $view)]),
                ]),
        ]);
    }

    public function actions(PageContext $ctx): ActionRegistry
    {
        $admin = new GameMenuAdmin();
        $registry = new ActionRegistry();

        foreach ([
            'saveGameMenuOrder' => $admin->saveOrder(...),
            'toggleGameMenuItem' => $admin->toggle(...),
            'openGameMenuItem' => $admin->open(...),
            'resetGameMenu' => $admin->reset(...),
            'saveGameMenuSettings' => $admin->saveSettings(...),
        ] as $name => $handler) {
            $registry->register(
                ActionDescriptor::make($name)
                    ->authorize('admin.servers')
                    ->authorizeRecord(GameMenuAdmin::scope(...), 'servers.update', 'admin.servers')
                    ->handler($handler),
            );
        }

        return $registry;
    }

    private function settingsForm(?Server $server): Form
    {
        $action =
            url(self::URL)
            . '?'
            . http_build_query([
                '_action' => 'saveGameMenuSettings',
                'server' => $server?->id,
            ]);

        $field = $server === null
            ? SwitchField::make('menu_enabled', __('admin-server.menu.enabled'))
                ->help('admin-server.menu.enabled_desc')
                ->value((bool) config('gamelink.menu_enabled', true))
            : Select::make('mode', __('admin-server.menu.server_mode', ['%name%' => $server->name]))
                ->options([
                    '' => __('admin-server.menu.mode_inherit'),
                    'on' => __('admin-server.menu.mode_on'),
                    'off' => __('admin-server.menu.mode_off'),
                ])
                ->help(__('admin-server.menu.enabled_desc'))
                ->value((string) $server->getSetting(MenuOverrides::SERVER_SETTING));

        return Form::make('game-menu-settings-form')
            ->action($action)
            ->method('post')
            ->fields([
                Component::make('settings-group', 'game-menu-settings')->children([$field]),
            ]);
    }

    /**
     * Scope pickers as kit selects; the scope form is a plain GET, so the page URL stays shareable.
     *
     * @return list<Select>
     */
    private function scopeFields(?Server $server, string $locale, string $viewer, ?string $view): array
    {
        // '0' rather than '': the kit select shows an empty value as a placeholder.
        $servers = ['0' => __('admin-server.menu.scope_all')];
        foreach (Server::findAll() as $item) {
            $servers[(string) $item->id] = $item->name;
        }

        $locales = [];
        foreach ((array) config('lang.available', ['en']) as $code) {
            $name = __('langs.' . $code);
            $locales[(string) $code] = $name === 'langs.' . $code ? strtoupper((string) $code) : $name;
        }

        return [
            Select::make('server', __('admin-server.menu.scope'))
                ->options($servers)
                ->groups(app(ServerGroups::class)->sections(array_keys($servers), [0]))
                ->allowEmpty(false)
                ->value((string) ( $server->id ?? 0 )),
            Select::make('locale', __('admin-server.menu.locale'))
                ->options($locales)
                ->allowEmpty(false)
                ->value($locale),
            Select::make('as', __('admin-server.menu.as'))
                ->options(GameMenuPreview::viewers($server))
                ->allowEmpty(false)
                ->value($viewer),
            ...(
                count($renderers = GameMenuPreview::renderers($server)) > 1
                    ? [Select::make('view', __('admin-server.menu.view'))
                        ->options($renderers)
                        ->allowEmpty(false)
                        ->value($view)]
                    : []
            ),
        ];
    }

    /**
     * @param array<mixed> $items
     * @param array<string, LinkMenuOverride> $overrides
     * @param array<string, string> $params
     * @return list<array<string, mixed>>
     */
    private function nodes(array $items, array $overrides, array $params, string $parentSource = 'core'): array
    {
        $out = [];
        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }
            $id = (string) $item['id'];
            if (str_ends_with($id, '.empty')) {
                continue;
            }

            $override = $overrides[$id] ?? null;
            $hidden = !empty($item['_hidden']);
            $source = self::source((string) ( $item['_source'] ?? '' ));
            // The extension chip stands on the row that brings it in, not on every child below it.
            $badges = $source === 'core' || $source === $parentSource ? [] : [['label' => $source, 'tone' => 'muted']];
            if ($hidden) {
                $badges[] = [
                    'label' => $override?->hiddenUntil !== null && !$override->hidden
                        ? __('admin-server.menu.hidden_until', [
                            '%date%' => $override->hiddenUntil->format('d.m.Y H:i'),
                        ])
                        : __('admin-server.menu.hidden'),
                    'tone' => 'warning',
                    'icon' => 'sl.linear.eye-closed',
                ];
            }
            if (!empty($override->labels)) {
                $badges[] = ['label' => __('admin-server.menu.renamed'), 'tone' => 'info', 'icon' => 'sl.linear.pen'];
            }

            $out[] = [
                'id' => $id,
                'label' => (string) ( $item['label'] ?? $item['title'] ?? $item['text'] ?? $id ),
                'icon' => $item['type'] === 'page' ? 'sl.linear.folder' : 'sl.linear.document-text',
                'badges' => $badges,
                'actions' => [
                    [
                        'action' => 'toggleGameMenuItem',
                        'label' => __($hidden ? 'admin-server.menu.show' : 'admin-server.menu.hide'),
                        'icon' => $hidden ? 'sl.linear.eye' : 'sl.linear.eye-closed',
                        'params' => $params,
                    ],
                    [
                        'action' => 'openGameMenuItem',
                        'label' => __('admin-server.menu.edit'),
                        'icon' => 'sl.linear.pen',
                        'params' => $params,
                    ],
                ],
                'children' => $item['type'] === 'page'
                    ? $this->nodes((array) ( $item['items'] ?? [] ), $overrides, $params, $source)
                    : [],
            ];
        }

        return $out;
    }

    /** Contributor class → the extension it ships in (third namespace segment), or «core». */
    private static function source(string $class): string
    {
        $parts = explode('\\', $class);

        return in_array($parts[1] ?? 'Core', ['Core', 'Admin'], true)
            ? 'core'
            : app(ModuleManager::class)->titleOf((string) ( $parts[2] ?? 'core' ));
    }

    private function preview(?Server $server, string $locale, string $viewer, ?string $view): Component
    {
        $game = static fn(string $key): string => __('admin-server.menu.game.' . $key, [], $locale);
        $labels = ['sim' => $game('sim'), 'closed' => __('admin-server.menu.closed')];
        foreach ([
            'cs_yes',
            'cs_no',
            'on',
            'off',
            'nav_back',
            'nav_next',
            'nav_exit',
            'mc_inventory',
            'mc_back',
            'mc_prev',
            'mc_next',
            'mc_close',
            'mc_confirm_title',
            'mc_confirm',
            'mc_cancel',
            'mc_status',
            'mc_price',
            'mc_open',
            'mc_pick',
            'mc_toggle',
            'mc_locked',
            'mc_page',
            'nui_back',
            'nui_close',
            'nui_yes',
            'nui_no',
            'nui_empty',
            'nui_move',
            'nui_pick',
        ] as $key) {
            $labels[$key] = $game($key);
        }

        return Component::make('raw', 'game-menu-preview-body')->props([
            'html' => (string) view('admin-server::game-menu.preview', [
                'preview' => $view === null ? null : ( new GameMenuPreview() )->build($server, $locale, $viewer, $view),
                'labels' => $labels,
                'hint' => __(match ($view) {
                    'css-centerhtml' => 'admin-server.menu.hint_wasd',
                    'css-chat' => 'admin-server.menu.hint_chat',
                    'chest' => 'admin-server.menu.hint_chest',
                    'nui' => 'admin-server.menu.hint_nui',
                    default => 'admin-server.menu.hint_keys',
                }),
            ])->toHtml(),
        ]);
    }
}
