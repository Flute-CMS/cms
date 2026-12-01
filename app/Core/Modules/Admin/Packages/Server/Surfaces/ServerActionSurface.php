<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Surfaces;

use Flute\Admin\Packages\Server\Support\ServerExtensions;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\Form\ActionFields;
use Flute\Admin\UI\Form\Fields\Hidden;
use Flute\Admin\UI\Form\Form;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Support\AdminUI;
use Flute\Admin\UI\Surface\Contracts\AdminSurface;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Players\Values\QuickAction;
use Flute\Core\Surfaces\Values\Field;

/**
 * Asks the input of a module's server quick action before it runs; an action without fields posts straight from the page.
 */
final class ServerActionSurface implements AdminSurface
{
    public const ID = 'server.action';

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

    /** What the opener passes: `data-surface-params` of a button or a menu item. */
    public static function params(QuickAction $action): string
    {
        return (string) json_encode(['type' => 'modal', 'action' => $action->id]);
    }

    public function actions(PageContext $context): ActionRegistry
    {
        $entry = self::entry($context);

        return ( new ActionRegistry() )->register(ActionDescriptor::make('run')
            ->authorize('admin.servers')
            ->authorizeRecord(static fn(PageContext $c): ?object => self::server($c), 'servers.update', 'admin.servers')
            ->requiresElevation($entry !== null && $entry['action']->elevated)
            ->handler(static fn(PageContext $c): ActionResult => self::run($c)));
    }

    public function render(PageContext $context): ?string
    {
        $server = self::server($context);
        $entry = self::entry($context);
        if ($server === null || $entry === null) {
            return null;
        }

        $action = $entry['action'];

        return AdminUI::renderer()->render(Schema::make([
            Component::make('page-header', self::ID . '-header')->props(['title' => __($action->label)]),
            Form::make('server-action-form')
                ->action((string) url('/admin/ui/action?_surface=' . self::ID . '&_action=run&id=' . $server->id))
                ->method('post')
                ->dirtyGuard(false)
                ->fields([
                    ...ActionFields::map($action->fields, 'server-action'),
                    Hidden::make('action')->value($action->id),
                    Component::make('button', 'server-action-submit')->props([
                        'type' => 'submit',
                        'variant' => $action->variant === 'danger' ? 'danger' : 'primary',
                        'label' => 'def.save',
                    ]),
                ]),
        ]));
    }

    private static function run(PageContext $ctx): ActionResult
    {
        $server = self::server($ctx);
        $entry = self::entry($ctx);
        if ($server === null || $entry === null) {
            return ActionResult::make()->toast(__('admin-server.messages.server_not_found'), 'error');
        }

        [, $errors] = Field::check($entry['action']->fields, $ctx->all());
        if ($errors !== []) {
            return ActionResult::make()->validationErrors($errors);
        }

        $card = (string) url('/admin/servers/' . $server->id);
        $outcome = $entry['provider']->handle($server, request());
        if ($outcome instanceof ActionResult) {
            return $outcome->finishing(self::ID, $card);
        }

        $result = ActionResult::make()->closeSurface(self::ID)->location($card);

        return is_string($outcome) && $outcome !== '' ? $result->toast($outcome) : $result;
    }

    /** @return null|array{action: QuickAction, provider: \Flute\Core\Servers\Contracts\ServerQuickAction} */
    private static function entry(PageContext $context): ?array
    {
        $server = self::server($context);

        return $server === null ? null : ServerExtensions::asked($context, $server, (string) $context->input('action'));
    }

    private static function server(PageContext $context): ?Server
    {
        $id = (int) $context->input('id');

        return $id > 0 ? Server::findByPK($id) : null;
    }
}
