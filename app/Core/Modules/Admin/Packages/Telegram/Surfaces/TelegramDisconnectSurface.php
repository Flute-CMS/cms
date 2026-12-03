<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Telegram\Surfaces;

use Flute\Admin\Packages\Telegram\Handlers\DisconnectTelegramAction;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Form\Form;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Support\AdminUI;
use Flute\Admin\UI\Surface\Contracts\AdminSurface;

/**
 * Sudo-gated like every other credential removal.
 */
final class TelegramDisconnectSurface implements AdminSurface
{
    public const ID = 'telegram.disconnect';

    public function id(): string
    {
        return self::ID;
    }

    public function authorize(PageContext $context): bool
    {
        return $context->can('admin.boss');
    }

    public function actions(PageContext $context): ActionRegistry
    {
        return ( new ActionRegistry() )->register(
            ActionDescriptor::make('disconnect')
                ->authorize('admin.boss')
                ->requiresElevation()
                ->handler(DisconnectTelegramAction::class),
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
        return 'admin.boss';
    }

    public function render(PageContext $context): ?string
    {
        $form = Form::make('telegram-disconnect-form')
            ->action('/admin/ui/action?_surface=' . self::ID . '&_action=disconnect')
            ->dirtyGuard(false)
            ->child(Component::make('button', 'telegram-disconnect-submit')->props([
                'type' => 'submit',
                'variant' => 'danger',
                'label' => 'admin-telegram.disconnect.submit',
            ]));

        return view('admin-telegram::disconnect', [
            'form' => AdminUI::renderer()->render(Schema::make([$form])),
        ])->render();
    }
}
