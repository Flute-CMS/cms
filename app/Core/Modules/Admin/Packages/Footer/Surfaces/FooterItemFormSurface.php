<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Footer\Surfaces;

use Flute\Admin\Packages\Footer\Handlers\SaveFooterItemAction;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Form\Fields\CheckBox;
use Flute\Admin\UI\Form\Fields\Hidden;
use Flute\Admin\UI\Form\Fields\Icon;
use Flute\Admin\UI\Form\Fields\Input;
use Flute\Admin\UI\Form\Fields\Picker;
use Flute\Admin\UI\Form\Form;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Support\AdminUI;
use Flute\Admin\UI\Surface\Contracts\AdminSurface;
use Flute\Core\Database\Entities\FooterItem;

/** Create / edit modal for a footer item. */
final class FooterItemFormSurface implements AdminSurface
{
    public const ID = 'footer.item.form';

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
            ActionDescriptor::make('save')->authorize('admin.footer')->handler(SaveFooterItemAction::class),
        );

        return $registry;
    }

    public function resolveRecord(PageContext $context): ?object
    {
        $id = (int) $context->input('id');

        if ($id <= 0) {
            return null;
        }

        return FooterItem::findByPK($id);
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
        $item = $id > 0 ? FooterItem::findByPK($id) : null;

        if ($id > 0 && $item === null) {
            return null;
        }

        $isEdit = $item !== null;

        $form = Form::make('footer-item-form')
            ->action((string) url('/admin/ui/action'))
            ->rules([
                'title' => ['required', 'max:255'],
                'icon' => ['max:255'],
                'url' => ['max:255'],
            ])
            ->bind([
                '_surface' => self::ID,
                '_action' => 'save',
                'id' => $isEdit ? (string) $item->id : '',
                'title' => $isEdit ? $item->title : '',
                'icon' => $isEdit ? (string) ( $item->icon ?? '' ) : '',
                'url' => $isEdit ? (string) ( $item->url ?? '' ) : '',
                'new_tab' => $isEdit ? (bool) $item->new_tab : false,
            ])
            ->fields([
                Hidden::make('_surface'),
                Hidden::make('_action'),
                Hidden::make('id'),

                Input::make('title', __('admin-footer.modal.footer_item.fields.title.label'))
                    ->type('text')
                    ->translatable()
                    ->required()
                    ->placeholder(__('admin-footer.modal.footer_item.fields.title.placeholder'))
                    ->help(__('admin-footer.modal.footer_item.fields.title.help')),

                Picker::make('url', __('admin-footer.modal.footer_item.fields.url.label'))
                    ->source('site-pages')
                    ->single()
                    ->allowCustom()
                    ->placeholder(__('admin-footer.modal.footer_item.fields.url.placeholder'))
                    ->help(__('admin-footer.modal.footer_item.fields.url.help')),

                Component::make('disclosure', 'footer-item-more')->children([
                    Icon::make('icon', __('admin-footer.modal.footer_item.fields.icon.label'))->help(__(
                        'admin-footer.modal.footer_item.fields.icon.help',
                    )),

                    CheckBox::make('new_tab', __('admin-footer.modal.footer_item.fields.new_tab.label'))->help(__(
                        'admin-footer.modal.footer_item.fields.new_tab.help',
                    )),
                ]),

                Component::make('button', 'footer-item-save')->props([
                    'type' => 'submit',
                    'variant' => 'primary',
                    'icon' => 'sl.linear.diskette',
                    'label' => $isEdit ? __('def.save') : __('def.create'),
                ]),
            ]);

        $heading = Component::make('page-header', 'footer-item-form-header')->props([
            'title' => $isEdit
                ? __('admin-footer.modal.footer_item.edit_title')
                : __('admin-footer.modal.footer_item.create_title'),
            'icon' => 'sl.linear.link',
        ]);

        return AdminUI::renderer()->render(Schema::make([$heading, $form]));
    }

    private function hasId(): bool
    {
        return (int) AdminUI::context()->input('id') > 0;
    }
}
