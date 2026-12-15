<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Players\Surfaces;

use Flute\Admin\Packages\Players\Handlers\AdjustPlayerBalanceAction;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Form\Fields\ButtonGroup;
use Flute\Admin\UI\Form\Fields\Hidden;
use Flute\Admin\UI\Form\Fields\Input;
use Flute\Admin\UI\Form\Form;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Core\Database\Entities\User;

/** Give / take balance: a signed ledger entry with a reason, never a raw balance edit. */
final class PlayerBalanceSurface extends PlayerModalSurface
{
    public const ID = 'players.balance';

    public function id(): string
    {
        return self::ID;
    }

    public function actions(PageContext $context): ActionRegistry
    {
        return ( new ActionRegistry() )->register(
            $this->descriptor('adjust', 'admin.payments', new AdjustPlayerBalanceAction())->requiresElevation(),
        );
    }

    protected function body(User $user): array
    {
        $currency = (string) config('lk.currency_view', '');

        return [
            $this->title('admin-players.modal.balance.title', $user),
            $this->preview('balance', [
                'label' => __('admin-players.balance'),
                'before' => round($user->balance, 2),
                'currency' => $currency,
            ]),
            Form::make('player-balance-form')
                ->action($this->actionUrl('adjust', $user))
                ->method('post')
                ->dirtyGuard(false)
                ->fields([
                    ButtonGroup::make('direction', __('admin-players.modal.balance.direction'))
                        ->options([
                            'give' => __('admin-players.modal.balance.give'),
                            'take' => __('admin-players.modal.balance.take'),
                        ])
                        ->value('give'),
                    Input::make('amount', __('admin-players.modal.balance.amount', ['currency' => $currency]))
                        ->type('number')
                        ->required()
                        ->prop('min', 0.01)
                        ->placeholder(__('admin-players.modal.balance.amount_placeholder')),
                    Input::make('reason', __('admin-players.modal.reason'))
                        ->required()
                        ->placeholder(__('admin-players.modal.balance.reason_placeholder'))
                        ->help('admin-players.modal.balance.reason_help'),
                    Hidden::make('id')->value((string) $user->id),
                    Hidden::make('nonce')->value(bin2hex(random_bytes(12))),
                    Component::make('button', 'player-balance-submit')->props([
                        'type' => 'submit',
                        'variant' => 'primary',
                        'icon' => 'sl.linear.wallet',
                        'label' => 'admin-players.modal.balance.submit',
                    ]),
                ])
                ->rules(['amount' => ['required'], 'reason' => ['required', 'max:255']]),
        ];
    }
}
