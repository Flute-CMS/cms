<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Surfaces;

use Flute\Admin\Packages\Server\Support\GameMenuAdmin;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Form\Fields\DatePicker;
use Flute\Admin\UI\Form\Fields\Input;
use Flute\Admin\UI\Form\Fields\SwitchField;
use Flute\Admin\UI\Form\Form;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Support\AdminUI;
use Flute\Admin\UI\Surface\Contracts\AdminSurface;
use Flute\Core\Database\Entities\LinkMenuOverride;

/** Modal: one in-game menu item's overrides in the current scope (server or all). */
final class GameMenuItemSurface implements AdminSurface
{
    public const ID = 'gamelink.menu-item';

    public function id(): string
    {
        return self::ID;
    }

    public function authorize(PageContext $context): bool
    {
        return $context->can('admin.servers');
    }

    public function actions(PageContext $context): ActionRegistry
    {
        $admin = new GameMenuAdmin();

        return (new ActionRegistry())
            ->register(
                ActionDescriptor::make('save')
                    ->authorize('admin.servers')
                    ->authorizeRecord(GameMenuAdmin::scope(...), 'servers.update', 'admin.servers')
                    ->handler($admin->saveItem(...)),
            )
            ->register(
                ActionDescriptor::make('reset')
                    ->authorize('admin.servers')
                    ->authorizeRecord(GameMenuAdmin::scope(...), 'servers.update', 'admin.servers')
                    ->handler($admin->reset(...)),
            );
    }

    public function resolveRecord(PageContext $context): ?object
    {
        return null;
    }

    public function recordAbility(): ?string
    {
        return null;
    }

    public function recordFallbackPermission(): ?string
    {
        return null;
    }

    public function render(PageContext $context): ?string
    {
        $itemId = (string) $context->input('id', '');
        $server = GameMenuAdmin::scope($context);
        $locale = GameMenuAdmin::locale($context);
        $override = LinkMenuOverride::findOne(['item_id' => $itemId, 'server_id' => $server?->id]);
        $query = http_build_query([
            '_surface' => self::ID,
            'id' => $itemId,
            'server' => $server?->id,
            'locale' => $locale,
        ]);

        $form = Form::make('game-menu-item-form')
            ->action((string) url('/admin/ui/action?_action=save&' . $query))
            ->method('post')
            ->fields([
                SwitchField::make('hidden', __('admin-server.menu.item.hidden'))->value(GameMenuAdmin::hiddenSwitch(
                    $override,
                    $itemId,
                    $server?->id,
                )),
                DatePicker::make('hidden_until', __('admin-server.menu.item.hidden_until'))
                    ->withTime()
                    ->help(__('admin-server.menu.item.hidden_until_help'))
                    ->value($override?->hiddenUntil?->format('Y-m-d H:i')),
                Input::make('label', __('admin-server.menu.item.label', ['%locale%' => $locale]))
                    ->help(__('admin-server.menu.item.label_help'))
                    ->value($override?->labels[$locale] ?? ''),
                Component::make('button', 'game-menu-item-save')->props([
                    'type' => 'submit',
                    'variant' => 'primary',
                    'icon' => 'sl.linear.diskette',
                    'label' => 'def.save',
                ]),
            ]);

        return AdminUI::renderer()->render(Schema::make([
            Component::make('page-header', self::ID . '-header')->props([
                'title' => GameMenuAdmin::label($server, $locale, $itemId) ?? __('admin-server.menu.edit'),
                'description' => $server !== null
                    ? __('admin-server.menu.scope_server', ['%name%' => $server->name])
                    : __('admin-server.menu.scope_all'),
                'icon' => 'sl.linear.hamburger-menu',
            ]),
            $form,
            Component::make('raw', self::ID . '-reset')->props([
                'html' => (string) view('admin-server::game-menu.reset', [
                    'action' => (string) url('/admin/ui/action?_action=reset&' . $query),
                ])->toHtml(),
            ]),
        ]));
    }
}
