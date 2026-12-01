<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\AvatarFrames\Surfaces;

use Flute\Admin\Packages\AvatarFrames\Handlers\GrantCosmeticAction;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Form\Fields\Hidden;
use Flute\Admin\UI\Form\Fields\Picker;
use Flute\Admin\UI\Form\Form;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Support\AdminUI;
use Flute\Admin\UI\Surface\Contracts\AdminSurface;
use Flute\Core\Enums\CosmeticKind;

/**
 * "Grant to a player" / "Take from a player" modal of one catalogue item, one per
 * cosmetic kind; `op` in the query picks which of the two it is.
 */
final class CosmeticGrantSurface implements AdminSurface
{
    public function __construct(
        private readonly CosmeticKind $kind = CosmeticKind::Frame,
    ) {
    }

    public static function idFor(CosmeticKind $kind): string
    {
        return 'cosmetic.' . $kind->value . '.grant';
    }

    public function id(): string
    {
        return self::idFor($this->kind);
    }

    public function authorize(PageContext $context): bool
    {
        return $this->kind->enabled() && $context->can('admin.boss');
    }

    public function actions(PageContext $context): ActionRegistry
    {
        $registry = new ActionRegistry();

        $registry->register(
            ActionDescriptor::make('grant')
                ->authorize('admin.boss')
                ->authorizeRecord(
                    fn(PageContext $c): ?object => $this->kind->find((int) $c->input('id')),
                    'avatar_frames.update',
                    'admin.boss',
                )
                ->handler(new GrantCosmeticAction($this->kind)),
        );

        return $registry;
    }

    public function resolveRecord(PageContext $context): ?object
    {
        return $this->kind->find((int) $context->input('id'));
    }

    public function recordAbility(): ?string
    {
        return 'avatar_frames.update';
    }

    public function recordFallbackPermission(): ?string
    {
        return 'admin.boss';
    }

    public function render(PageContext $context): ?string
    {
        $item = $this->kind->find((int) $context->input('id'));
        if ($item === null) {
            return null;
        }

        $op = $context->input('op') === 'revoke' ? 'revoke' : 'grant';
        $lang = 'admin-avatar-frames.grant.' . $op . '.';

        $heading = Component::make('page-header', $this->id() . '-header')->props([
            'title' => $lang . 'title',
        ]);
        $note = Component::make('raw', $this->id() . '-note')->props([
            'html' => view('admin-avatar-frames::note', [
                'text' => __($lang . 'description', [':name' => $item->name]),
            ])->render(),
        ]);

        $form = Form::make('cosmetic-grant-form')
            ->action((string) url('/admin/ui/action?_surface=' . $this->id() . '&id=' . $item->id . '&_action=grant'))
            ->method('post')
            ->dirtyGuard(false)
            ->fields([
                Hidden::make('op')->value($op),
                $note,
                Picker::make('user_id', __('admin-avatar-frames.grant.user'))->source('users')->single()->required(),
                Component::make('button', 'cosmetic-grant-submit')->props([
                    'type' => 'submit',
                    'variant' => 'primary',
                    'label' => $lang . 'submit',
                ]),
            ]);

        return AdminUI::renderer()->render(Schema::make([$heading, $form]));
    }
}
