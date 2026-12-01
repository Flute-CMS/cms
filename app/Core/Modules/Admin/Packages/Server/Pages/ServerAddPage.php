<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Pages;

use Flute\Admin\Packages\Server\Handlers\AddServerAddressAction;
use Flute\Admin\Packages\Server\Handlers\AddServerCreateAction;
use Flute\Admin\Packages\Server\Handlers\AddServerGameAction;
use Flute\Admin\Packages\Server\Integrations\IntegrationCatalog;
use Flute\Admin\Packages\Server\Support\GamePreview;
use Flute\Admin\Packages\Server\Support\PluginConnect;
use Flute\Admin\Packages\Server\Support\ServerAddDraft;
use Flute\Admin\Packages\Server\Support\ServerConnectionProbe;
use Flute\Admin\Packages\Server\Support\ServerGames;
use Flute\Admin\Packages\Server\Surfaces\ServerFormBuilder;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\Form\Form;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Core\Database\Entities\DatabaseConnection;
use Flute\Core\Database\Entities\Server;
use Flute\Core\ServerQuery\GameCatalog;

/**
 * The server is created when the check step is left, or from the address step when the check is skipped.
 */
final class ServerAddPage extends Page
{
    private const BASE = '/admin/servers/add';

    public const TEST_RESULTS_ID = 'server-add-test-results';

    public function title(): ?string
    {
        return 'admin-server.add.title';
    }

    public function permission(): string|array|null
    {
        return 'admin.servers';
    }

    public function schema(PageContext $ctx): Schema
    {
        $draft = ServerAddDraft::get();
        $step = (string) $ctx->input('step', 'game');
        $server = in_array($step, ['plugins', 'done'], true) ? Server::findByPK((int) $ctx->input('id')) : null;

        // A step that needs earlier answers falls back to the first missing one.
        if (in_array($step, ['address', 'check'], true) && ( $draft['mod'] ?? '' ) === '') {
            $step = 'game';
        } elseif ($step === 'check' && ( $draft['ip'] ?? '' ) === '') {
            $step = 'address';
        } elseif (in_array($step, ['plugins', 'done'], true) && $server === null) {
            $step = 'game';
        } elseif (!in_array($step, ['game', 'address', 'check', 'plugins', 'done'], true)) {
            $step = 'game';
        }

        $body = match ($step) {
            'address' => $this->addressStep($draft),
            'check' => $this->checkStep($ctx, $draft),
            'plugins' => $this->pluginsStep($ctx, $server),
            'done' => $this->doneStep($ctx, $server),
            default => $this->gameStep($draft),
        };

        return Schema::make([
            Component::make('wizard', 'server-add')
                ->props([
                    'title' => 'admin-server.add.title',
                    'exitUrl' => $server !== null ? url('/admin/servers/' . $server->id) : url('/admin/servers'),
                    'current' => $step === 'check' ? 'address' : $step,
                    'wide' => $step === 'game' || $step === 'plugins' && $ctx->input('plugin', '') === '',
                    'steps' => $this->steps($server === null),
                ])
                ->children($body),
        ]);
    }

    public function actions(PageContext $ctx): ActionRegistry
    {
        $registry = new ActionRegistry();

        foreach ([
            'addGame' => AddServerGameAction::class,
            'addAddress' => AddServerAddressAction::class,
            'addCreate' => AddServerCreateAction::class,
        ] as $name => $handler) {
            $registry->register(ActionDescriptor::make($name)->authorize('admin.servers')->handler($handler));
        }

        $registry->register(ActionDescriptor::make('addPlugin')
            ->authorize('admin.servers')
            ->authorizeRecord(
                static fn(PageContext $c): ?object => Server::findByPK((int) $c->input('id')),
                'servers.update',
                'admin.servers',
            )
            ->handler(static function (PageContext $c): ActionResult {
                $server = Server::findByPK((int) $c->input('id'));
                if ($server === null) {
                    return ActionResult::make()->toast(__('admin-server.messages.server_not_found'), 'error');
                }
                $saved = PluginConnect::save($c, $server, null);
                if ($saved instanceof ActionResult) {
                    return $saved;
                }

                return ActionResult::make()
                    ->toast(__('admin-server.plugins.connect.ok', [
                        '%name%' => IntegrationCatalog::plugin($saved->integration)['label'],
                    ]))
                    ->location(self::url('plugins', $server))
                    ->withDedicatedAudit();
            }));

        return $registry;
    }

    public static function url(string $step, ?Server $server = null, string $extra = ''): string
    {
        return (string) url(self::BASE . '?step=' . $step . ( $server !== null ? '&id=' . $server->id : '' ) . $extra);
    }

    /**
     * Four short names that never truncate; the check is part of «Address».
     * Before the server exists, done steps link back.
     *
     * @return list<array{key: string, label: string, href?: string}>
     */
    private function steps(bool $editable): array
    {
        $steps = [
            ['key' => 'game', 'label' => 'admin-server.add.steps.game'],
            ['key' => 'address', 'label' => 'admin-server.add.steps.address'],
            ['key' => 'plugins', 'label' => 'admin-server.add.steps.plugins'],
            ['key' => 'done', 'label' => 'admin-server.add.steps.done'],
        ];
        if ($editable) {
            $steps[0]['href'] = self::url('game');
            $steps[1]['href'] = self::url('address');
        }

        return $steps;
    }

    /**
     * @param array<string, mixed> $draft
     * @return list<Component|Form>
     */
    private function gameStep(array $draft): array
    {
        $names = ServerGames::options();
        $order = array_unique([...array_intersect(ServerAddDraft::POPULAR, array_keys($names)), ...array_keys($names)]);
        $games = [];
        foreach ($order as $mod) {
            $games[] = [
                'mod' => (string) $mod,
                'name' => $names[$mod],
                'aliases' => ServerGames::aliases((string) $mod),
                'about' => GamePreview::about((string) $mod),
                'art' => ServerGames::art((string) $mod),
            ];
        }

        return [
            Component::make('wizard-heading')->props([
                'title' => 'admin-server.add.game.title',
                'lead' => 'admin-server.add.game.lead',
            ]),
            Form::make('server-add-game')
                ->action($this->actionUrl('addGame'))
                ->method('post')
                ->dirtyGuard(false)
                ->fields([
                    self::raw('server-add-tiles', 'admin-server::add.game-tiles', [
                        'games' => $games,
                        'current' => (string) ( $draft['mod'] ?? '' ),
                        'previewUrl' => (string) url('/admin/servers/game-preview'),
                    ]),
                    Component::make('wizard-footer')->props(['back' => null]),
                ]),
            self::raw('server-add-panel', 'admin-server::add.panel-line', []),
        ];
    }

    /**
     * @param array<string, mixed> $draft
     * @return list<Component|Form>
     */
    private function addressStep(array $draft): array
    {
        $mod = (string) $draft['mod'];
        [$address, $rcon, $more] = ServerFormBuilder::connectionFields(null, $draft);

        return [
            Component::make('wizard-heading')->props([
                'title' => 'admin-server.add.address.title',
                'lead' => __('admin-server.add.address.lead', ['%game%' => ServerGames::name($mod)]),
            ]),
            Form::make('server-add-address')
                ->action($this->actionUrl('addAddress'))
                ->method('post')
                ->dirtyGuard(false)
                ->fields([
                    $address,
                    $rcon,
                    ServerFormBuilder::nameField((string) ( $draft['name'] ?? '' ))
                        ->required(false)
                        ->help(__('admin-server.add.check.name_help')),
                    ...( GameCatalog::token($mod) !== null ? [ServerFormBuilder::tokenField(null)] : [] ),
                    Component::make('disclosure', 'server-add-more')
                        ->props(['label' => 'admin-server.add.address.more'])
                        ->children($more->getChildren()),
                    Component::make('wizard-footer')->props([
                        'back' => self::url('game'),
                        'label' => 'admin-server.add.address.submit',
                        'secondary' => ['label' => 'admin-server.add.address.skip', 'submit' => 'skip_check'],
                    ]),
                ]),
        ];
    }

    /**
     * @param array<string, mixed> $draft
     * @return list<Component|Form>
     */
    private function checkStep(PageContext $ctx, array $draft): array
    {
        $retry = self::url('check');

        // Probe runs only on the fragment GET: the page itself renders a loading row first.
        if ($ctx->input('_fragment') === self::TEST_RESULTS_ID) {
            // Release the session lock first: a dead address holds the probe
            // for seconds and every other click of this admin would queue.
            session()->close();
            $result = app(ServerConnectionProbe::class)->run($draft);
            ServerAddDraft::putStatus($result['status']);
            $checks = Component::make('wizard-checks', self::TEST_RESULTS_ID)->props([
                'checks' => $result['checks'],
                'retry' => $retry,
                'hint' => 'admin-server.add.test.hint',
            ]);
        } else {
            $checks = Component::make('wizard-checks', self::TEST_RESULTS_ID)->props([
                'url' => $retry . '&_fragment=' . self::TEST_RESULTS_ID,
            ]);
        }

        $mod = (string) $draft['mod'];
        $gameFields = ServerFormBuilder::gameFields($mod);
        $fields = [
            ServerFormBuilder::nameField((string) ( $draft['name'] ?? '' ))
                ->required(false)
                ->placeholder(ServerAddDraft::fallbackName($mod, (string) $draft['ip'], (string) $draft['port']))
                ->help(__('admin-server.add.check.name_help')),
        ];
        if ($gameFields !== []) {
            $fields[] = Component::make('disclosure', 'server-add-game-options')
                ->props(['label' => 'admin-server.add.game_options'])
                ->children($gameFields);
        }
        $fields[] = Component::make('wizard-footer')->props([
            'back' => self::url('address'),
            'label' => 'admin-server.add.check.submit',
        ]);

        return [
            Component::make('wizard-heading')->props([
                'title' => 'admin-server.add.check.title',
                'lead' => __('admin-server.add.check.lead', [
                    '%address%' => $draft['ip'] . ':' . $draft['port'],
                ]),
            ]),
            $checks,
            Form::make('server-add-create')
                ->action($this->actionUrl('addCreate'))
                ->method('post')
                ->dirtyGuard(false)
                ->fields($fields),
        ];
    }

    /** @return list<Component|Form> */
    private function pluginsStep(PageContext $ctx, Server $server): array
    {
        $plugin = (string) $ctx->input('plugin', '');
        $list = self::url('plugins', $server);

        if ($plugin === 'flute-link') {
            return PluginConnect::linkSetup($server, $list, $list);
        }

        if ($plugin !== '') {
            return PluginConnect::step(
                $server,
                $plugin,
                null,
                $this->actionUrl('addPlugin', '&id=' . $server->id),
                $list,
            );
        }

        $rows = PluginConnect::rows($server);

        return [
            Component::make('wizard-heading')->props([
                'title' => 'admin-server.add.plugins.title',
                'lead' => 'admin-server.add.plugins.lead',
            ]),
            self::raw('server-add-plugins', 'admin-server::plugins.list', ['rows' => $rows]),
            PluginConnect::picker(
                $server,
                static fn(string $key): string => self::url('plugins', $server, '&plugin=' . rawurlencode($key)),
                self::url('plugins', $server, '&plugin=flute-link'),
            ),
            Component::make('wizard-footer')->props([
                'href' => self::url('done', $server),
                'label' => $rows === [] ? 'admin-server.add.plugins.skip' : 'admin-server.add.plugins.finish',
            ]),
        ];
    }

    /**
     * @return list<Component>
     */
    private function doneStep(PageContext $ctx, Server $server): array
    {
        $created = ServerAddDraft::get()['created'] ?? [];
        $created = is_array($created) && ( $created['id'] ?? null ) === $server->id ? $created : ['id' => $server->id];
        if ($ctx->input('recheck') !== null) {
            $created =
                ['id' => $server->id]
                + app(ServerConnectionProbe::class)->run([
                    'mod' => (string) $server->mod,
                    'ip' => (string) $server->ip,
                    'port' => (string) $server->port,
                    'settings' => $server->getSettings(),
                ])['status'];
            ServerAddDraft::merge(['created' => $created]);
        }
        $online = !empty($created['online']);
        $checked = array_key_exists('online', $created);
        $plugins = array_map(
            static fn(DatabaseConnection $c): string => IntegrationCatalog::plugin($c->integration)['label'],
            array_values(PluginConnect::connections($server)),
        );
        if ((string) ( $server->connect_token_prefix ?? '' ) !== '') {
            array_unshift($plugins, 'GameLink');
        }

        return [
            Component::make('wizard-done', 'server-add-done')
                ->props([
                    'tone' => $online ? 'success' : 'warning',
                    'title' => __('admin-server.add.done.added', ['%name%' => $server->name]),
                    'text' => $online
                        ? __('admin-server.add.done.online_text', [
                            '%players%' => (int) ( $created['players'] ?? 0 ),
                            '%max%' => (int) ( $created['maxPlayers'] ?? 0 ),
                        ])
                        : 'admin-server.add.done.' . ( $checked ? 'offline_text' : 'unchecked_text' ),
                    'action' => $online
                        ? null
                        : [
                            'label' => 'admin-server.add.done.' . ( $checked ? 'recheck' : 'check' ),
                            'href' => self::url('done', $server, '&recheck=1'),
                        ],
                    'facts' => [
                        ['label' => 'admin-server.add.steps.game', 'value' => ServerGames::name((string) $server->mod)],
                        [
                            'label' => 'admin-server.add.steps.address',
                            'value' => $server->getConnectionString(),
                            'copy' => true,
                        ],
                        [
                            'label' => 'admin-server.add.steps.plugins',
                            'value' => $plugins !== []
                                ? implode(', ', $plugins)
                                : __('admin-server.add.done.no_plugins'),
                        ],
                    ],
                ])
                ->children([
                    Component::make('button', 'server-add-open')->props([
                        'label' => 'admin-server.add.done.open',
                        'variant' => 'primary',
                        'href' => (string) url('/admin/servers/' . $server->id),
                    ]),
                    Component::make('button', 'server-add-another')->props([
                        'label' => 'admin-server.add.done.another',
                        'variant' => 'secondary',
                        'href' => self::url('game'),
                    ]),
                    ...(
                        (string) ( $server->connect_token_prefix ?? '' ) === ''
                            ? [Component::make('button', 'server-add-link')->props([
                                'label' => 'admin-server.hints.link_action',
                                'variant' => 'secondary',
                                'href' => self::url('plugins', $server, '&plugin=flute-link'),
                            ])]
                            : []
                    ),
                ]),
        ];
    }

    private function actionUrl(string $action, string $extra = ''): string
    {
        return (string) url(self::BASE . '?_action=' . $action . $extra);
    }

    /** @param array<string, mixed> $data */
    private static function raw(string $id, string $view, array $data): Component
    {
        return Component::make('raw', $id)->props(['html' => (string) view($view, $data)->toHtml()]);
    }
}
