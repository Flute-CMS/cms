<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Pages;

use Flute\Admin\Packages\Server\Handlers\FetchPanelServersAction;
use Flute\Admin\Packages\Server\Handlers\ImportPanelServersAction;
use Flute\Admin\Packages\Server\Integrations\ServerScanService;
use Flute\Admin\Packages\Server\Services\PanelProviderRegistry;
use Flute\Admin\Packages\Server\Support\PanelMatch;
use Flute\Admin\Packages\Server\Support\PanelType;
use Flute\Admin\Packages\Server\Support\PanelTypeCatalog;
use Flute\Admin\Packages\Server\Support\ServerGames;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Form\Fields\Hidden;
use Flute\Admin\UI\Form\Fields\Input;
use Flute\Admin\UI\Form\Fields\Select;
use Flute\Admin\UI\Form\Fields\SwitchField;
use Flute\Admin\UI\Form\Form;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Core\Database\Entities\PanelConnection;
use Flute\Core\Database\Entities\Server;

/**
 * The add-server wizard's "from a hosting panel" branch; the URL carries the whole state, so every step survives refresh.
 */
final class ServerImportPage extends Page
{
    private const METHOD_URL = '/admin/servers/import?step=method';

    public function title(): ?string
    {
        return 'admin-server.import.page_title';
    }

    public function permission(): string|array|null
    {
        return 'admin.servers';
    }

    public function schema(PageContext $ctx): Schema
    {
        $step = (string) $ctx->input('step', 'method');
        $fromAdd = $step === 'method' && (string) $ctx->input('from') === 'add';

        [$key, $heading, $components] = match ($step) {
            'panel' => ['connect', 'admin-server.import.steps.connect', $this->panelStep($ctx)],
            'stored' => ['select', 'admin-server.import.steps.select', $this->storedStep($ctx)],
            'select' => ['select', 'admin-server.import.steps.select', $this->selectStep($ctx)],
            'scan' => ['scan', 'admin-server.import.steps.integrations', $this->scanStep($ctx)],
            default => ['method', 'admin-server.import.method_title', $this->methodStep($fromAdd)],
        };

        $lead = $key === 'scan' ? 'admin-server.scan.step_hint' : '';

        return Schema::make([
            Component::make('wizard', 'server-import')
                ->props([
                    'title' => 'admin-server.import.page_title',
                    'docs' => 'start/servers',
                    'exitUrl' => (string) url($fromAdd ? '/admin/servers/add' : '/admin/servers/panels'),
                    'current' => $key,
                    'wide' => $key === 'method',
                    'steps' => [
                        [
                            'key' => 'method',
                            'label' => 'admin-server.import.steps.source',
                            'href' => (string) url('/admin/servers/import?step=method'),
                        ],
                        ['key' => 'connect', 'label' => 'admin-server.import.steps.connect'],
                        ['key' => 'select', 'label' => 'admin-server.import.steps.select'],
                        ['key' => 'scan', 'label' => 'admin-server.import.steps.integrations'],
                    ],
                ])
                ->children([
                    Component::make('wizard-heading')->props(['title' => $heading, 'lead' => $lead]),
                    ...$components,
                ]),
        ]);
    }

    public function actions(PageContext $ctx): ActionRegistry
    {
        $registry = new ActionRegistry();

        $registry->register(
            ActionDescriptor::make('fetchPanelServers')
                ->authorize('admin.servers')
                ->requiresElevation(static fn(PageContext $c): bool => (string) $c->input('save_connection') === '1')
                ->handler(FetchPanelServersAction::class),
        );

        $registry->register(
            ActionDescriptor::make('importPanelServers')
                ->authorize('admin.servers')
                ->handler(ImportPanelServersAction::class),
        );

        return $registry;
    }

    /** @return list<Component> */
    private function methodStep(bool $fromAdd): array
    {
        $components = [];

        $connected = [];
        foreach (PanelConnection::query()->where('enabled', true)->fetchAll() as $conn) {
            $connected[] = [
                'href' => (string) url('/admin/servers/import?step=stored&connection=' . $conn->id),
                'logoView' => PanelTypeCatalog::logoView($conn->type),
                'title' => $conn->name,
                'desc' => $conn->baseUrl(),
            ];
        }

        if ($connected !== []) {
            $components[] = Component::make('wizard-choices', 'import-connected')->props([
                'title' => 'admin-server.import.connected',
                'choices' => $connected,
            ]);
        }

        $components[] = Component::make('wizard-choices', 'import-types')->props([
            'title' => $connected !== [] ? 'admin-server.import.add_new' : null,
            'choices' => PanelTypeCatalog::choices(),
        ]);
        if ($fromAdd) {
            $components[] = $this->footer('/admin/servers/add');
        }

        return $components;
    }

    /** @return list<Component> */
    private function panelStep(PageContext $ctx): array
    {
        $type = PanelTypeCatalog::get((string) $ctx->input(
            'panel',
        )) ?? PanelTypeCatalog::get(PanelConnection::TYPE_PTERODACTYL);

        $hint = Component::make('alert')->props([
            'variant' => 'info',
            'text' => $type->credentialKind === PanelTypeCatalog::KIND_PANEL
                ? __('admin-server.import.connect_hint', ['%panel%' => $type->label])
                : __('admin-server.import.' . $type->key . '.hint'),
        ]);

        $fields = [Hidden::make('panel')->value($type->key)];
        $fields = array_merge($fields, $this->wizardCredentialFields($type));
        $fields[] = Input::make('connection_name', __('admin-server.import.fields.connection_name.label'))
            ->placeholder(__('admin-server.import.fields.connection_name.placeholder'))
            ->help(__('admin-server.import.fields.connection_name.help'));
        $fields[] = SwitchField::make('save_connection', __('admin-server.import.fields.save_connection.label'))
            ->help(__('admin-server.import.fields.save_connection.help'))
            ->value(true);

        $form = Form::make('server-panel-form')
            ->action((string) url('/admin/servers/import?_action=fetchPanelServers'))
            ->method('post')
            ->dirtyGuard(false)
            ->fields($fields)
            ->rules($this->wizardRules($type));

        $form->child($this->footer(self::METHOD_URL, 'admin-server.import.fetch'));

        return [$hint, $form];
    }

    /**
     * Wizard credential inputs for the type's kind; field names are consumed by PanelConnectionBuilder::applyWizard.
     *
     * @return list<mixed>
     */
    private function wizardCredentialFields(PanelType $type): array
    {
        $url = static fn(): Input => Input::make('panel_url', __('admin-server.import.fields.panel_url.label'))
            ->type('text')
            ->placeholder('https://panel.example.com')
            ->help(__('admin-server.import.fields.panel_url.help'))
            ->required();

        $token = static fn(): Input => Input::make('token', __('admin-server.creds.token.label'))
            ->type('password')
            ->placeholder(__('admin-server.creds.token.placeholder'))
            ->help(__('admin-server.creds.token.help'))
            ->required();

        return match ($type->credentialKind) {
            PanelTypeCatalog::KIND_URL_TOKEN => [$url(), $token()],
            PanelTypeCatalog::KIND_URL_USER_KEY => [
                $url(),
                Input::make('username', __($type->userLabelKey()))
                    ->type('text')
                    ->placeholder(__('admin-server.creds.username.placeholder'))
                    ->help(__($type->userHelpKey()))
                    ->required(),
                Input::make('key', __($type->secretLabelKey()))
                    ->type('password')
                    ->placeholder(__('admin-server.creds.key.placeholder'))
                    ->help(__($type->secretHelpKey()))
                    ->required(),
            ],
            PanelTypeCatalog::KIND_TOKEN => [$token()],
            default => [
                $url(),
                Input::make('api_key', __('admin-server.import.fields.api_key.label'))
                    ->type('password')
                    ->placeholder($type->key === PanelConnection::TYPE_PELICAN ? 'peli_… / ptlc_…' : 'ptla_… / ptlc_…')
                    ->help(__('admin-server.import.fields.api_key.help'))
                    ->required(),
            ],
        };
    }

    /** @return array<string, list<string>> */
    private function wizardRules(PanelType $type): array
    {
        return match ($type->credentialKind) {
            PanelTypeCatalog::KIND_URL_TOKEN => ['panel_url' => ['required'], 'token' => ['required']],
            PanelTypeCatalog::KIND_URL_USER_KEY => [
                'panel_url' => ['required'],
                'username' => ['required'],
                'key' => ['required'],
            ],
            PanelTypeCatalog::KIND_TOKEN => ['token' => ['required']],
            default => ['panel_url' => ['required'], 'api_key' => ['required']],
        };
    }

    /** @return list<Component> */
    private function storedStep(PageContext $ctx): array
    {
        $connection = PanelConnection::findByPK((int) $ctx->input('connection'));

        $importKey = (string) ( $connection->application_key ?? '' ) !== ''
            ? (string) $connection->application_key
            : (string) ( $connection->client_key ?? '' );

        if ($connection === null || !$connection->enabled || $importKey === '') {
            return [$this->alert('warning', __('admin-server.panel.errors.connection_missing')), $this->backActions()];
        }

        try {
            $servers = app(PanelProviderRegistry::class)->for($connection)->listServers($connection);
        } catch (\RuntimeException $e) {
            return [$this->alert('danger', $e->getMessage()), $this->backActions()];
        }

        if ($servers === []) {
            return [$this->alert('warning', __('admin-server.import.errors.no_servers')), $this->backActions()];
        }

        $token = bin2hex(random_bytes(12));
        cache()->set(
            'admin.server.panel_import.' . $token,
            [
                'panel' => $connection->type,
                'connection_id' => $connection->id,
                'servers' => $servers,
            ],
            900,
        );

        return [$this->selectForm($servers, $token, (int) $connection->id)];
    }

    /** @return list<Component> */
    private function selectStep(PageContext $ctx): array
    {
        $token = (string) $ctx->input('token');
        $stash = $token !== '' ? cache()->get('admin.server.panel_import.' . $token) : null;

        if (!is_array($stash) || !is_array($stash['servers'] ?? null) || $stash['servers'] === []) {
            return [$this->alert('warning', __('admin-server.import.errors.expired')), $this->backActions()];
        }

        return [$this->selectForm(
            array_values(array_filter($stash['servers'], 'is_array')),
            $token,
            (int) ( $stash['connection_id'] ?? 0 ) ?: null,
        )];
    }

    /** @return list<Component> */
    private function scanStep(PageContext $ctx): array
    {
        $ids = array_filter(array_map('intval', explode(',', (string) $ctx->input('ids'))));

        $servers = [];
        foreach ($ids as $id) {
            $server = Server::findByPK($id);
            $panel =
                $server !== null && (int) ( $server->panel_connection_id ?? 0 ) > 0
                    ? PanelConnection::findByPK((int) $server->panel_connection_id)
                    : null;
            if ($panel !== null && ServerScanService::supports($panel)) {
                $servers[] = $server;
            }
        }

        $components = [];

        $summary = trim(
            (
                (int) $ctx->input('done') > 0
                    ? __('admin-server.import.done', ['%count%' => (int) $ctx->input('done')])
                    : ''
            )
            . ' '
            . (
                (int) $ctx->input('linked') > 0
                    ? __('admin-server.import.linked', ['%count%' => (int) $ctx->input('linked')])
                    : ''
            ),
        );
        if ($summary !== '') {
            $components[] = $this->alert('success', $summary);
        }

        if ($servers === []) {
            $components[] = $this->alert('warning', __('admin-server.panel.errors.not_linked'));
            $components[] = $this->backActions();

            return $components;
        }

        $components[] = Component::make('raw', 'import-scan')->props([
            'html' => (string) view('admin-server::import.step-scan', ['servers' => $servers])->toHtml(),
        ]);
        // [data-scan-apply-all] connects every ticked integration, then follows the href.
        $components[] = Component::make('wizard-footer')->props([
            'href' => (string) url('/admin/servers'),
            'label' => 'admin-server.scan.finish',
            'data' => ['scan-apply-all' => '1'],
        ]);

        return $components;
    }

    /**
     * @param list<array<string, mixed>> $servers
     */
    private function selectForm(array $servers, string $token, ?int $connectionId): Form
    {
        $matches = PanelMatch::match($servers, $connectionId, Server::findAll());

        $modOptions = ['' => __('admin-server.fields.mod.placeholder')];
        foreach (ServerGames::options() as $appId => $label) {
            $modOptions[(string) $appId] = (string) ( is_array($label) ? $label['text'] ?? $appId : $label );
        }

        $form = Form::make('server-import-form')
            ->action((string) url('/admin/servers/import?_action=importPanelServers'))
            ->method('post')
            ->dirtyGuard(false)
            ->fields([Hidden::make('token')->value($token)]);

        // The game select only concerns servers that will be created.
        $hasUnknown = false;
        $selectable = 0;
        foreach ($servers as $server) {
            $site = $matches[(string) $server['external_id']] ?? null;
            if ($site === null) {
                $selectable++;
                $hasUnknown = $hasUnknown || trim((string) ( $server['game'] ?? '' )) === '';
            } elseif (
                $connectionId !== null
                && !(
                    (int) $site->panel_connection_id === $connectionId
                    && (string) $site->panel_identifier === (string) $server['identifier']
                )
            ) {
                $selectable++;
            }
        }

        $form->child(Component::make('raw')->props([
            'html' => (string) view('admin-server::import.step-select', [
                'servers' => $servers,
                'matches' => $matches,
                'connectionId' => $connectionId,
            ])->toHtml(),
        ]));

        if ($hasUnknown) {
            $form->child(
                Select::make('mod', __('admin-server.import.mod_label'))
                    ->options($modOptions)
                    ->help(__('admin-server.import.mod_help')),
            );
        }

        $form->child(
            $selectable > 0
                ? $this->footer(self::METHOD_URL, 'admin-server.import.import_btn')
                : Component::make('wizard-footer')->props([
                    'back' => (string) url(self::METHOD_URL),
                    'href' => (string) url('/admin/servers/panels'),
                    'label' => 'admin-server.import.review.close',
                ]),
        );

        return $form;
    }

    private function alert(string $variant, string $text): Component
    {
        return Component::make('alert')->props(['variant' => $variant, 'text' => $text]);
    }

    private function backActions(): Component
    {
        return $this->footer(self::METHOD_URL);
    }

    /** Wizard footer; no label = back only (the step's choices are the action). */
    private function footer(string $back, ?string $label = null): Component
    {
        return Component::make('wizard-footer')->props([
            'back' => (string) url($back),
            'label' => (string) $label,
            'hidePrimary' => $label === null,
        ]);
    }
}
