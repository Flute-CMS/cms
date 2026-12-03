<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Surfaces;

use Flute\Admin\Support\AdminAuditRecorder;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\Form\Fields\ButtonGroup;
use Flute\Admin\UI\Form\Fields\Hidden;
use Flute\Admin\UI\Form\Fields\Textarea;
use Flute\Admin\UI\Form\Form;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Support\AdminUI;
use Flute\Admin\UI\Surface\Contracts\AdminSurface;
use Flute\Core\Api\GameLink\LinkIdentity;
use Flute\Core\Api\GameLink\LinkLiveState;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Servers\CommandDeliveryQueue;

/**
 * Player quick action via GameLink on its next sync; only the actions the plugin reported are offered.
 * Identity is re-checked against the server's own rules; the server id is gated on render and submit.
 */
final class ServerPlayerSurface implements AdminSurface
{
    public const ID = 'server.player';

    /** kind => GameLink protocol action. */
    public const ACTIONS = ['kick' => 'player.kick', 'message' => 'message.player', 'ban' => 'ban.apply'];

    private const BAN_TERMS = ['3600', '86400', '604800', '0'];

    public function id(): string
    {
        return self::ID;
    }

    public function authorize(PageContext $context): bool
    {
        return $context->can('admin.servers');
    }

    public function resolveRecord(PageContext $context): ?object
    {
        return self::server($context);
    }

    public function recordAbility(): ?string
    {
        return 'servers.update';
    }

    public function recordFallbackPermission(): ?string
    {
        return 'admin.servers';
    }

    /** @return list<string> kinds the server's plugin can run */
    public static function kinds(int $serverId): array
    {
        $reported = LinkLiveState::actions($serverId);

        return array_keys(array_filter(self::ACTIONS, static fn(string $a): bool => in_array($a, $reported, true)));
    }

    public function actions(PageContext $context): ActionRegistry
    {
        return ( new ActionRegistry() )->register(ActionDescriptor::make('run')
            ->authorize('admin.servers')
            ->authorizeRecord(static fn(PageContext $c): ?object => self::server($c), 'servers.update', 'admin.servers')
            ->handler(static fn(PageContext $c): ActionResult => self::run($c)));
    }

    public function render(PageContext $context): ?string
    {
        $server = self::server($context);
        $identity = (string) $context->input('identity', '');
        $kinds = $server !== null ? self::kinds($server->id) : [];

        if ($server === null || $kinds === [] || app(LinkIdentity::class)->tryParseFor($server, $identity) === null) {
            return null;
        }

        $name = mb_substr(trim((string) $context->input('name', '')), 0, 64);
        $terms = [];
        foreach (self::BAN_TERMS as $term) {
            $terms[$term] = __('admin-server.page.ban_terms.' . $term);
        }

        $options = [];
        foreach ($kinds as $kind) {
            $options[$kind] = __('admin-server.page.player_kinds.' . $kind);
        }

        return AdminUI::renderer()->render(Schema::make([
            Component::make('page-header', self::ID . '-header')->props([
                'title' => __('admin-server.page.player_title', ['%name%' => $name !== '' ? $name : $identity]),
                'description' => __('admin-server.page.player_desc'),
            ]),
            Form::make('server-player-form')
                ->action((string) url('/admin/ui/action?_surface=' . self::ID . '&_action=run&id=' . $server->id))
                ->method('post')
                ->dirtyGuard(false)
                ->fields([
                    ButtonGroup::make('kind', __('admin-server.page.player_action'))
                        ->options($options)
                        ->value($kinds[0]),
                    Textarea::make('text', __('admin-server.page.player_text'))
                        ->rows(2)
                        ->placeholder(__('admin-server.page.player_text_ph')),
                    Component::make('when', 'server-player-ban')
                        ->props(['field' => 'kind', 'value' => 'ban'])
                        ->child(
                            ButtonGroup::make('duration', __('admin-server.page.ban_duration'))
                                ->options($terms)
                                ->value('86400'),
                        ),
                    Hidden::make('identity')->value($identity),
                    Hidden::make('name')->value($name),
                    Component::make('button', 'server-player-submit')->props([
                        'type' => 'submit',
                        'variant' => 'primary',
                        'icon' => 'sl.linear.plain',
                        'label' => 'admin-server.page.player_send',
                    ]),
                ]),
        ]));
    }

    private static function run(PageContext $ctx): ActionResult
    {
        $server = self::server($ctx);
        $kind = (string) $ctx->input('kind', '');
        $text = trim((string) $ctx->input('text', ''));

        if ($server === null || !in_array($kind, self::kinds($server->id), true)) {
            return ActionResult::make()->toast(__('admin-server.page.player_unsupported'), 'error');
        }

        $identity = app(LinkIdentity::class)->tryParseFor($server, $ctx->input('identity'));
        if ($identity === null) {
            return ActionResult::make()->toast(__('admin-server.link.errors.identity'), 'error');
        }

        if ($kind === 'message' && $text === '') {
            return ActionResult::make()->validationErrors(['text' => __('admin-server.page.player_text_required')]);
        }

        $args = match ($kind) {
            'message' => ['text' => mb_substr($text, 0, 256)],
            'ban' => [
                'reason' => mb_substr($text, 0, 256),
                'duration' => in_array((string) $ctx->input('duration'), self::BAN_TERMS, true)
                    ? (int) $ctx->input('duration')
                    : 86400,
            ],
            default => ['reason' => mb_substr($text, 0, 256)],
        };

        $name = mb_substr(trim((string) $ctx->input('name', '')), 0, 64);
        $delivery = app(CommandDeliveryQueue::class)->enqueueAction(
            $server->id,
            self::ACTIONS[$kind],
            $args,
            'admin',
            player: $identity,
            playerName: $name !== '' ? $name : null,
            requireOnline: $kind !== 'ban',
        );

        ( new AdminAuditRecorder() )->record('admin.server.link_command', 'server', (string) $server->id, [
            'delivery' => $delivery->id,
            'kind' => $delivery->kind,
            'command' => self::ACTIONS[$kind] . ' ' . $identity->type . ':' . $identity->value,
        ]);

        return ActionResult::make()
            ->toast(__('admin-server.page.player_queued', [
                '%name%' => $name !== '' ? $name : $identity->value,
            ]), 'success')
            ->closeSurface(self::ID)
            ->withDedicatedAudit();
    }

    private static function server(PageContext $context): ?Server
    {
        $id = (int) $context->input('id');

        return $id > 0 ? Server::findByPK($id) : null;
    }
}
