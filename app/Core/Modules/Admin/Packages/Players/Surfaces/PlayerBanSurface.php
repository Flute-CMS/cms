<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Players\Surfaces;

use Flute\Admin\Packages\User\Handlers\BlockUserAction;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Form\Fields\ButtonGroup;
use Flute\Admin\UI\Form\Fields\DatePicker;
use Flute\Admin\UI\Form\Fields\Hidden;
use Flute\Admin\UI\Form\Fields\Textarea;
use Flute\Admin\UI\Form\Form;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Core\Authorization\ElevationClass;
use Flute\Core\Database\Entities\User;

/** Ban a site account: reason + term. Game-side punishments stay with their module. */
final class PlayerBanSurface extends PlayerModalSurface
{
    public const ID = 'players.ban';

    private const TERMS = ['1', '7', '30', 'forever', 'custom'];

    public function id(): string
    {
        return self::ID;
    }

    public function actions(PageContext $context): ActionRegistry
    {
        return ( new ActionRegistry() )->register($this->descriptor(
            'ban',
            'admin.users',
            new BlockUserAction(),
        )->requiresElevation(
            true,
            ElevationClass::Moderation,
            static fn(PageContext $c): int => (int) $c->input('id'),
        ));
    }

    protected function body(User $user): array
    {
        $terms = [];
        foreach (self::TERMS as $term) {
            $terms[$term] = __('admin-players.modal.term.' . ( ctype_digit($term) ? 'days' : $term ), [
                'count' => $term,
            ]);
        }

        return [
            $this->title('admin-players.modal.ban.title', $user),
            $this->preview('ban', [
                'label' => __('admin-players.status'),
                'before' => __('admin-players.modal.ban.active'),
            ]),
            Form::make('player-ban-form')
                ->action($this->actionUrl('ban', $user))
                ->method('post')
                ->dirtyGuard(false)
                ->fields([
                    Textarea::make('reason', __('admin-players.modal.reason'))
                        ->rows(3)
                        ->required()
                        ->placeholder(__('admin-users.fields.block_reason.placeholder'))
                        ->help('admin-players.modal.ban.reason_help'),
                    ButtonGroup::make('duration', __('admin-players.modal.duration'))->options($terms)->value('7'),
                    Component::make('when', 'player-ban-custom')
                        ->props(['field' => 'duration', 'value' => 'custom'])
                        ->child(
                            DatePicker::make('blockedUntil', __('admin-users.fields.block_until.label'))->withTime(),
                        ),
                    Hidden::make('id')->value((string) $user->id),
                    Component::make('button', 'player-ban-submit')->props([
                        'type' => 'submit',
                        'variant' => 'danger',
                        'icon' => 'sl.linear.lock',
                        'label' => 'admin-players.modal.ban.submit',
                    ]),
                ])
                ->rules(['reason' => ['required', 'max:255']]),
        ];
    }
}
