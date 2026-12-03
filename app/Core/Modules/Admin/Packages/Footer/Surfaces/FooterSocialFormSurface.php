<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Footer\Surfaces;

use Flute\Admin\Packages\Footer\Handlers\SaveFooterSocialAction;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Form\Fields\Hidden;
use Flute\Admin\UI\Form\Fields\Icon;
use Flute\Admin\UI\Form\Fields\Input;
use Flute\Admin\UI\Form\Form;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Support\AdminUI;
use Flute\Admin\UI\Surface\Contracts\AdminSurface;
use Flute\Core\Database\Entities\FooterSocial;

final class FooterSocialFormSurface implements AdminSurface
{
    public const ID = 'footer.social.form';

    public function id(): string
    {
        return self::ID;
    }

    public function authorize(PageContext $context): bool
    {
        return $context->can('admin.footer');
    }

    public function actions(PageContext $context): ActionRegistry
    {
        $registry = new ActionRegistry();

        $registry->register(
            ActionDescriptor::make('save')->authorize('admin.footer')->handler(SaveFooterSocialAction::class),
        );

        return $registry;
    }

    public function resolveRecord(PageContext $context): ?object
    {
        $id = (int) $context->input('id');

        if ($id <= 0) {
            return null;
        }

        return FooterSocial::findByPK($id);
    }

    public function recordAbility(): ?string
    {
        return $this->hasId() ? 'footer.update' : null;
    }

    public function recordFallbackPermission(): ?string
    {
        return 'admin.footer';
    }

    public function render(PageContext $context): ?string
    {
        $id = (int) $context->input('id');
        $social = $id > 0 ? FooterSocial::findByPK($id) : null;

        if ($id > 0 && $social === null) {
            return null;
        }

        $isEdit = $social !== null;

        $form = Form::make('footer-social-form')
            ->action((string) url('/admin/ui/action'))
            ->rules([
                'social_name' => ['required', 'max:255'],
                'icon' => ['required', 'max:255'],
                'url' => ['required', 'max:255'],
            ])
            ->bind([
                '_surface' => self::ID,
                '_action' => 'save',
                'id' => $isEdit ? (string) $social->id : '',
                'social_name' => $isEdit ? $social->name : '',
                'icon' => $isEdit ? $social->icon : '',
                'url' => $isEdit ? $social->url : '',
            ])
            ->fields([
                Hidden::make('_surface'),
                Hidden::make('_action'),
                Hidden::make('id'),

                Input::make('social_name', __('admin-footer.modal.social.fields.name.label'))
                    ->type('text')
                    ->translatable()
                    ->required()
                    ->placeholder(__('admin-footer.modal.social.fields.name.placeholder'))
                    ->help(__('admin-footer.modal.social.fields.name.help')),

                Icon::make('icon', __('admin-footer.modal.social.fields.icon.label'))
                    ->package('si')
                    ->required()
                    ->help(__('admin-footer.modal.social.fields.icon.help')),

                Input::make('url', __('admin-footer.modal.social.fields.url.label'))
                    ->type('text')
                    ->required()
                    ->placeholder(__('admin-footer.modal.social.fields.url.placeholder'))
                    ->help(__('admin-footer.modal.social.fields.url.help')),

                Component::make('button', 'footer-social-save')->props([
                    'type' => 'submit',
                    'variant' => 'primary',
                    'icon' => 'sl.linear.diskette',
                    'label' => $isEdit ? __('def.save') : __('def.create'),
                ]),
            ]);

        $heading = Component::make('page-header', 'footer-social-form-header')->props([
            'title' => $isEdit
                ? __('admin-footer.modal.social.edit_title')
                : __('admin-footer.modal.social.create_title'),
            'icon' => 'sl.linear.share',
        ]);

        return AdminUI::renderer()->render(Schema::make([$heading, $form]));
    }

    private function hasId(): bool
    {
        return (int) AdminUI::context()->input('id') > 0;
    }
}
