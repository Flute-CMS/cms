<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Pages;

use Flute\Admin\Packages\Server\Services\PanelProviderRegistry;
use Flute\Admin\Packages\Server\Support\PanelMatch;
use Flute\Admin\Packages\Server\Support\PanelTypeCatalog;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\Form\Fields\Hidden;
use Flute\Admin\UI\Form\Form;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Core\Database\Entities\PanelConnection;
use Flute\Core\Database\Entities\Server;

/**
 * Links an existing server to a hosting panel. The pick is stashed under a one-time token, so the POST cannot name a server the panel did not return.
 */
final class ServerPanelLinkPage extends Page
{
    private const STASH = 'admin.server.panel_link.';

    public function title(): ?string
    {
        return 'admin-server.panels.link.page_title';
    }

    public function permission(): string|array|null
    {
        return 'admin.servers';
    }

    public function crumbParent(PageContext $ctx): ?array
    {
        $server = Server::findByPK((int) $ctx->input('server'));

        return (
            $server instanceof Server
                ? ['label' => (string) $server->name, 'href' => ServerViewPage::tabUrl($server, 'plugins')]
                : null
        );
    }

    public static function url(Server $server, ?int $panel = null): string
    {
        return (string) url(
            '/admin/servers/panel-link?server=' . $server->id . ( $panel !== null ? '&panel=' . $panel : '' ),
        );
    }

    public function schema(PageContext $ctx): Schema
    {
        $server = Server::findByPK((int) $ctx->input('server'));
        if (!$server instanceof Server) {
            return Schema::make([
                Component::make('page-header')->props([
                    'title' => 'admin-server.panels.link.page_title',
                    'back' => '/admin/servers',
                ]),
                $this->alert('warning', __('admin-server.messages.server_not_found')),
            ]);
        }

        $panels = PanelConnection::query()->where('enabled', true)->fetchAll();
        $panelId =
            $ctx->input('panel') === null && count($panels) === 1 ? (int) $panels[0]->id : (int) $ctx->input('panel');
        $panel = null;
        foreach ($panels as $candidate) {
            $panel = (int) $candidate->id === $panelId ? $candidate : $panel;
        }
        $tab = ServerViewPage::tabUrl($server, 'plugins');

        return Schema::make([
            Component::make('wizard', 'server-panel-link')
                ->props([
                    'title' => 'admin-server.panels.link.page_title',
                    'exitUrl' => $tab,
                    'current' => $panel === null ? 'panel' : 'server',
                    'wide' => true,
                    'steps' => [
                        [
                            'key' => 'panel',
                            'label' => 'admin-server.panels.link.steps.panel',
                            'href' => self::url($server, 0),
                        ],
                        ['key' => 'server', 'label' => 'admin-server.panels.link.steps.server'],
                    ],
                ])
                ->children(
                    $panel === null
                        ? $this->panelStep($server, $panels, $tab)
                        : $this->serverStep($server, $panel, count($panels) > 1 ? self::url($server, 0) : $tab),
                ),
        ]);
    }

    public function actions(PageContext $ctx): ActionRegistry
    {
        $registry = new ActionRegistry();

        $registry->register(ActionDescriptor::make('linkPanel')
            ->authorize('admin.servers')
            ->authorizeRecord(
                static fn(PageContext $c): ?object => Server::findByPK((int) $c->input('server')),
                'servers.update',
                'admin.servers',
            )
            ->handler(static function (PageContext $c): ActionResult {
                $server = Server::findByPK((int) $c->input('server'));
                $stash = cache()->get(self::STASH . (string) $c->input('token'));
                if (
                    !$server instanceof Server
                    || !is_array($stash)
                    || (int) $stash['server_id'] !== (int) $server->id
                ) {
                    return ActionResult::make()->toast(__('admin-server.import.errors.expired'), 'error');
                }

                $picked = null;
                foreach ($stash['servers'] as $row) {
                    $picked = (string) $row['external_id'] === (string) $c->input('pick') ? $row : $picked;
                }
                $identifier = mb_substr((string) ( $picked['identifier'] ?? '' ), 0, 64);
                $panel = PanelConnection::findByPK((int) $stash['connection_id']);
                if ($identifier === '' || $panel === null) {
                    return ActionResult::make()->validationErrors([
                        '_form' => __('admin-server.panels.link.pick_required'),
                    ]);
                }

                $owner = Server::query()
                    ->where('panel_connection_id', (int) $panel->id)
                    ->where('panel_identifier', $identifier)
                    ->where('id', '!=', (int) $server->id)
                    ->fetchOne();
                if ($owner !== null) {
                    return ActionResult::make()->validationErrors([
                        '_form' => __('admin-server.panels.link.taken', ['%name%' => $owner->name]),
                    ]);
                }

                $server->panel_connection_id = (int) $panel->id;
                $server->panel_identifier = $identifier;
                $server->save();
                cache()->delete(self::STASH . (string) $c->input('token'));
                cache()->delete('admin.server.status.' . $server->id);

                return ActionResult::make()
                    ->toast(__('admin-server.panels.link.done', ['%panel%' => $panel->name]))
                    ->location(ServerViewPage::tabUrl($server, 'plugins'));
            }));

        return $registry;
    }

    /**
     * @param list<PanelConnection> $panels
     * @return list<Component>
     */
    private function panelStep(Server $server, array $panels, string $tab): array
    {
        $heading = Component::make('wizard-heading')->props([
            'title' => 'admin-server.panels.link.pick_title',
            'lead' => 'admin-server.panels.link.lead',
        ]);

        if ($panels === []) {
            return [
                $heading,
                $this->alert('info', __('admin-server.panels.link.none')),
                Component::make('wizard-footer')->props([
                    'back' => $tab,
                    'href' => (string) url('/admin/servers/import'),
                    'label' => 'admin-server.panel.add_connection',
                ]),
            ];
        }

        $choices = [];
        foreach ($panels as $panel) {
            $choices[] = [
                'href' => self::url($server, (int) $panel->id),
                'logoView' => PanelTypeCatalog::logoView($panel->type),
                'title' => $panel->name,
                'desc' => PanelTypeCatalog::get($panel->type)->label ?? $panel->type,
            ];
        }

        return [
            $heading,
            Component::make('wizard-choices', 'panel-link-panels')->props(['choices' => $choices]),
            Component::make('wizard-footer')->props(['back' => $tab, 'hidePrimary' => true]),
        ];
    }

    /** @return list<Component> */
    private function serverStep(Server $server, PanelConnection $panel, string $back): array
    {
        $heading = Component::make('wizard-heading')->props([
            'title' => __('admin-server.panels.link.server_title', ['%panel%' => $panel->name]),
            'lead' => __('admin-server.panels.link.server_lead', ['%address%' => $server->ip . ':' . $server->port]),
        ]);

        session()->close(); // the panel may take seconds; don't hold other clicks on the session lock

        try {
            $rows = app(PanelProviderRegistry::class)->for($panel)->listServers($panel);
        } catch (\RuntimeException $e) {
            return [$heading, $this->alert('danger', $e->getMessage()), $this->back($back)];
        }

        if ($rows === []) {
            return [$heading, $this->alert('warning', __('admin-server.import.errors.no_servers')), $this->back($back)];
        }

        $matches = PanelMatch::match($rows, (int) $panel->id, [$server]);
        $match = array_key_first($matches);
        $guess = false;
        foreach ($rows as $row) {
            $guess =
                $match !== null && (string) $row['external_id'] === (string) $match
                    ? PanelMatch::isGuess($row, $server, (int) $panel->id)
                    : $guess;
        }
        $match = $match !== null ? (string) $match : null; // numeric external ids come back as int keys
        $taken = [];
        foreach (Server::query()
            ->where('panel_connection_id', (int) $panel->id)
            ->fetchAll() as $other) {
            if ((int) $other->id !== (int) $server->id) {
                $taken[(string) $other->panel_identifier] = $other->name;
            }
        }
        usort(
            $rows,
            static fn(array $a, array $b): int => (
                ( (string) $b['external_id'] === (string) $match )
                <=> ( (string) $a['external_id'] === (string) $match )
            ),
        );

        $token = bin2hex(random_bytes(12));
        cache()->set(
            self::STASH . $token,
            [
                'server_id' => (int) $server->id,
                'connection_id' => (int) $panel->id,
                'servers' => $rows,
            ],
            900,
        );

        return [
            $heading,
            Form::make('server-panel-link-form')
                ->action((string) url('/admin/servers/panel-link?_action=linkPanel&server=' . $server->id))
                ->method('post')
                ->dirtyGuard(false)
                ->fields([
                    Hidden::make('token')->value($token),
                    Component::make('raw', 'panel-link-pick')->props([
                        'html' => (string) view('admin-server::panels.pick', [
                            'rows' => $rows,
                            'match' => $match,
                            'current' => (int) $server->panel_connection_id === (int) $panel->id
                                ? (string) $server->panel_identifier
                                : null,
                            'taken' => $taken,
                            'guess' => $guess,
                        ])->toHtml(),
                    ]),
                    Component::make('wizard-footer')->props([
                        'back' => $back,
                        'label' => 'admin-server.panels.link.submit',
                    ]),
                ]),
        ];
    }

    private function back(string $url): Component
    {
        return Component::make('wizard-footer')->props(['back' => $url, 'hidePrimary' => true]);
    }

    private function alert(string $variant, string $text): Component
    {
        return Component::make('alert')->props(['variant' => $variant, 'text' => $text]);
    }
}
