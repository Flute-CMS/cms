<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Navigation\Surfaces;

use Flute\Admin\Packages\Navigation\Handlers\SaveNavigationItemAction;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Form\Fields\Hidden;
use Flute\Admin\UI\Form\Fields\Icon;
use Flute\Admin\UI\Form\Fields\Input;
use Flute\Admin\UI\Form\Fields\Picker;
use Flute\Admin\UI\Form\Fields\Select;
use Flute\Admin\UI\Form\Fields\SwitchField;
use Flute\Admin\UI\Form\Fields\Textarea;
use Flute\Admin\UI\Form\Form;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Support\AdminUI;
use Flute\Admin\UI\Surface\Contracts\AdminSurface;
use Flute\Core\Database\Entities\NavbarItem;
use Flute\Core\Database\Entities\Role;

/**
 * Create/edit modal for a navigation item. The record comes from the trusted `id` (absent = create) and passes the
 * read-side IDOR gate via recordAbility() before render; the role list offers only roles the actor may grant.
 */
final class NavigationFormSurface implements AdminSurface
{
    public const ID = 'navigation.form';

    public function id(): string
    {
        return self::ID;
    }

    public function authorize(PageContext $context): bool
    {
        return $context->can('admin.navigation');
    }

    public function actions(PageContext $context): ActionRegistry
    {
        $registry = new ActionRegistry();

        $registry->register(
            ActionDescriptor::make('save')->authorize('admin.navigation')->handler(SaveNavigationItemAction::class),
        );

        return $registry;
    }

    public function resolveRecord(PageContext $context): ?object
    {
        $id = (int) $context->input('id');

        if ($id <= 0) {
            return null;
        }

        return NavbarItem::findByPK($id);
    }

    public function recordAbility(): ?string
    {
        // Only gate when editing an existing record. Create mode reports "no
        // per-record gate" so the controller never demands a record.
        return $this->hasId() ? 'navigation.update' : null;
    }

    public function recordFallbackPermission(): ?string
    {
        return 'admin.navigation';
    }

    public function render(PageContext $context): ?string
    {
        $id = (int) $context->input('id');
        $item = $id > 0 ? NavbarItem::findByPK($id) : null;

        if ($id > 0 && $item === null) {
            return null;
        }

        $isEdit = $item !== null;

        $audience = 'all';
        if ($isEdit && $item->visibleOnlyForGuests) {
            $audience = 'guests';
        } elseif ($isEdit && $item->visibleOnlyForLoggedIn) {
            $audience = 'logged_in';
        }

        $selectedRoles = [];
        if ($isEdit) {
            foreach ($item->roles as $role) {
                $selectedRoles[] = (string) $role->id;
            }
        }

        $form = Form::make('navigation-form')
            ->action((string) url('/admin/ui/action'))
            ->rules([
                'title' => ['required', 'max:255'],
            ])
            ->bind([
                '_surface' => self::ID,
                '_action' => 'save',
                'id' => $isEdit ? (string) $item->id : '',
                'title' => $isEdit ? $item->title : $this->initial($context, 'title'),
                'description' => $isEdit ? (string) ( $item->description ?? '' ) : '',
                'url' => $isEdit ? (string) ( $item->url ?? '' ) : $this->initial($context, 'url'),
                'icon' => $isEdit ? (string) ( $item->icon ?? '' ) : '',
                'new_tab' => $isEdit ? (bool) $item->new_tab : false,
                'parent_id' => $isEdit && $item->parent !== null ? (string) $item->parent->id : '',
                'visibility' => $isEdit ? $item->visibility : 'all',
                'visibility_auth' => $audience,
                'roles' => $selectedRoles,
            ])
            ->fields([
                Hidden::make('_surface'),
                Hidden::make('_action'),
                Hidden::make('id'),

                Input::make('title', __('admin-navigation.modal.item.fields.title.label'))
                    ->type('text')
                    ->translatable()
                    ->required()
                    ->placeholder(__('admin-navigation.modal.item.fields.title.placeholder'))
                    ->help(__('admin-navigation.modal.item.fields.title.help')),

                Picker::make('url', __('admin-navigation.modal.item.fields.url.label'))
                    ->source('site-pages')
                    ->single()
                    ->allowCustom()
                    ->placeholder(__('admin-navigation.modal.item.fields.url.placeholder'))
                    ->help(__('admin-navigation.modal.item.fields.url.help')),

                Icon::make('icon', __('admin-navigation.modal.item.fields.icon.label')),

                Component::make('disclosure', 'navigation-more')->children([
                    Textarea::make('description', __('admin-navigation.modal.item.fields.description.label'))
                        ->translatable()
                        ->placeholder(__('admin-navigation.modal.item.fields.description.placeholder'))
                        ->help(__('admin-navigation.modal.item.fields.description.help')),

                    SwitchField::make('new_tab', __('admin-navigation.modal.item.fields.new_tab.label'))->help(__(
                        'admin-navigation.modal.item.fields.new_tab.help',
                    )),

                    Select::make('parent_id', __('admin-navigation.fields.parent.label'))
                        ->options($this->parentOptions($isEdit ? $item->id : 0))
                        ->help(__('admin-navigation.fields.parent.help')),

                    Select::make('visibility', __('admin-navigation.modal.item.fields.visibility.label'))
                        ->options([
                            'all' => __('admin-navigation.modal.item.fields.visibility.options.all'),
                            'desktop' => __('admin-navigation.modal.item.fields.visibility.options.desktop'),
                            'mobile' => __('admin-navigation.modal.item.fields.visibility.options.mobile'),
                        ])
                        ->help(__('admin-navigation.modal.item.fields.visibility.help')),

                    Select::make('visibility_auth', __('admin-navigation.modal.item.fields.visibility_auth.label'))
                        ->options([
                            'all' => __('admin-navigation.modal.item.fields.visibility_auth.options.all'),
                            'guests' => __('admin-navigation.modal.item.fields.visibility_auth.options.guests'),
                            'logged_in' => __('admin-navigation.modal.item.fields.visibility_auth.options.logged_in'),
                        ])
                        ->required()
                        ->help(__('admin-navigation.modal.item.fields.visibility_auth.help')),

                    Picker::make('roles', __('admin-navigation.modal.item.roles.title'))
                        ->source('roles')
                        ->only(array_keys($this->roleOptions()))
                        ->help(__('admin-navigation.modal.item.roles.help')),
                ]),

                Component::make('button', 'navigation-save')->props([
                    'type' => 'submit',
                    'variant' => 'primary',
                    'icon' => 'sl.linear.diskette',
                    'label' => $isEdit ? 'def.save' : 'admin-navigation.buttons.create',
                ]),
            ]);

        $heading = Component::make('page-header', 'navigation-form-header')->props([
            'title' => $isEdit
                ? __('admin-navigation.modal.item.edit_title')
                : __('admin-navigation.modal.item.create_title'),
            'icon' => 'sl.linear.list',
        ]);

        return AdminUI::renderer()->render(Schema::make([$heading, $form]));
    }

    /**
     * @return array<int|string, string>
     */
    private function parentOptions(int $excludeId): array
    {
        $options = ['' => __('admin-navigation.fields.parent.none')];

        $items = rep(NavbarItem::class)->select()->orderBy('position', 'ASC')->fetchAll();
        foreach ($items as $item) {
            if ($item->id === $excludeId) {
                continue;
            }
            $options[(string) $item->id] = transValue($item->title);
        }

        return $options;
    }

    /**
     * @return array<int, string>
     */
    private function roleOptions(): array
    {
        $isBoss = user()->can('admin.boss');
        $ceiling = user()->getHighestPriority();

        $options = [];
        foreach (Role::findAll() as $role) {
            if (!$isBoss && $role->priority > $ceiling) {
                continue;
            }
            $options[(string) $role->id] = (string) $role->name;
        }

        return $options;
    }

    private function hasId(): bool
    {
        return (int) AdminUI::context()->input('id') > 0;
    }

    /** A value the opener suggests for a new item (a page offered for the menu). */
    private function initial(PageContext $context, string $name): string
    {
        $value = $context->input($name, '');

        return is_string($value) ? mb_substr(trim($value), 0, 255) : '';
    }
}
