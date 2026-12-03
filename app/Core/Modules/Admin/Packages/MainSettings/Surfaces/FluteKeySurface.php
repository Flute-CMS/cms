<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\MainSettings\Surfaces;

use Flute\Admin\Packages\MainSettings\Handlers\ConnectFluteKeyAction;
use Flute\Admin\Packages\MainSettings\Handlers\DisconnectFluteKeyAction;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Form\Form;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Support\AdminUI;
use Flute\Admin\UI\Surface\Contracts\AdminSurface;
use Flute\Core\Platform\Storage\PlatformInstallationStore;

/**
 * 'Connect Flute key' modal. The saved key is never rendered back; the field stays empty.
 */
final class FluteKeySurface implements AdminSurface
{
    public const ID = 'platform.key';

    private const ACTION = '/admin/ui/action?_surface=' . self::ID . '&_action=';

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
        return (new ActionRegistry())
            ->register(
                ActionDescriptor::make('connectKey')
                    ->authorize('admin.boss')
                    ->requiresElevation()
                    ->handler(ConnectFluteKeyAction::class),
            )
            ->register(
                ActionDescriptor::make('disconnectKey')
                    ->authorize('admin.boss')
                    ->requiresElevation()
                    ->handler(DisconnectFluteKeyAction::class),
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
        $activated = (bool) app(PlatformInstallationStore::class)->isActivated();
        $disconnect =
            ( $activated || (string) config('app.flute_key', '') !== '' ) && $context->input('mode') === 'disconnect';

        $form = Form::make('flute-key-form')->action(self::ACTION . ( $disconnect ? 'disconnectKey' : 'connectKey' ));
        $form->dirtyGuard(false);

        if (!$disconnect) {
            // A key the installer saved but never bound is re-sent when the field is left empty.
            $pending = !$activated && (string) config('app.flute_key', '') !== '';

            $form->child(Component::make('raw', 'flute-key-input')->props([
                'html' => view('admin-main-settings::flute-key.input', [
                    'pending' => $pending,
                    'domain' => ConnectFluteKeyAction::domain(),
                ])->render(),
            ]));
        }

        $form->child(Component::make('button', 'flute-key-submit')->props([
            'type' => 'submit',
            'variant' => $disconnect ? 'danger' : 'primary',
            'label' => 'admin-main-settings.flute_key.' . ( $disconnect ? 'disconnect' : 'connect' ),
        ]));

        return view('admin-main-settings::flute-key.modal', [
            'disconnect' => $disconnect,
            'replacing' => $activated && !$disconnect,
            'form' => AdminUI::renderer()->render(Schema::make([$form])),
        ])->render();
    }
}
