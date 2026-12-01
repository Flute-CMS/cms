<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Handlers;

use Flute\Admin\Packages\Server\Support\LinkTabBuilder;
use Flute\Admin\Support\AdminAuditRecorder;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\Form\Fields\KeyValue;
use Flute\Admin\UI\PageContext;
use Flute\Core\Api\GameLink\LinkIdentity;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Exceptions\TooManyRequestsException;
use Flute\Core\Servers\CommandDeliveryQueue;
use InvalidArgumentException;

/** Admin test sender: queue one raw command or action for the server's plugin. */
final class SendLinkCommandAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = (int) $ctx->input('id');
        $server = $id > 0 ? Server::findByPK($id) : null;

        if ($server === null) {
            return ActionResult::make()->toast(__('admin-server.messages.server_not_found'), 'error');
        }

        $isAction = $ctx->input('kind') === 'action';
        $field = $isAction ? 'action' : 'command';
        $command = trim((string) $ctx->input($field, ''));
        if ($command === '') {
            return ActionResult::make()->validationErrors([$field => __('admin-server.link.errors.' . $field)]);
        }

        // A raw command into the live server's plugin: same pace as the console twins.
        try {
            throttler()->throttle(['action' => 'link_command', 'who' => user()->getCurrentUser()->id], 30, 60, 1);
        } catch (TooManyRequestsException) {
            return ActionResult::make()->toast(__('def.too_many_requests'), 'error');
        }

        $identityRaw = trim((string) $ctx->input('identity', ''));
        $identity = $identityRaw !== '' ? app(LinkIdentity::class)->tryParse($identityRaw) : null;
        if ($identityRaw !== '' && $identity === null) {
            return ActionResult::make()->validationErrors(['identity' => __('admin-server.link.errors.identity')]);
        }

        $args = KeyValue::parse($ctx->input('args', []));

        $requireOnline = filter_var($ctx->input('require_online', false), FILTER_VALIDATE_BOOLEAN);
        $queue = app(CommandDeliveryQueue::class);

        try {
            $delivery = $isAction
                ? $queue->enqueueAction(
                    $server->id,
                    $command,
                    $args,
                    'admin',
                    player: $identity,
                    requireOnline: $requireOnline,
                )
                : $queue->enqueueCommand(
                    $server->id,
                    $command,
                    'admin',
                    player: $identity,
                    requireOnline: $requireOnline,
                );
        } catch (InvalidArgumentException $e) {
            return ActionResult::make()->validationErrors([$field => $e->getMessage()]);
        }

        ( new AdminAuditRecorder() )->record('admin.server.link_command', 'server', (string) $server->id, [
            'delivery' => $delivery->id,
            'kind' => $delivery->kind,
            'command' => $command,
        ]);

        return ActionResult::make()
            ->toast(__('admin-server.link.sent', ['%id%' => $delivery->id]), 'success')
            ->closeSurface(\Flute\Admin\Packages\Server\Surfaces\ServerLinkCommandSurface::ID)
            ->reload(LinkTabBuilder::QUEUE_ID)
            ->withDedicatedAudit();
    }
}
