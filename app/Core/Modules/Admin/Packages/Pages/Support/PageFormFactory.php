<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Pages\Support;

use Flute\Admin\UI\Form\Field;
use Flute\Admin\UI\Form\Fields\Hidden;
use Flute\Admin\UI\Form\Fields\Input;
use Flute\Admin\UI\Form\Fields\Media;
use Flute\Admin\UI\Form\Fields\Picker;
use Flute\Admin\UI\Form\Fields\Select;
use Flute\Admin\UI\Form\Fields\SwitchField;
use Flute\Admin\UI\Form\Fields\Textarea;
use Flute\Admin\UI\Form\Form;
use Flute\Admin\UI\Schema\Component;
use Flute\Core\Database\Entities\Page;
use Flute\Core\Database\Entities\PageBlock;

/**
 * Page settings modal body: one form, one save. Legacy blocks sit outside it, since their delete buttons are forms of their own.
 */
final class PageFormFactory
{
    /**
     * @return list<Component>
     */
    public function build(Page $page): array
    {
        return [$this->mainForm($page), $this->blocksDisclosure($page)];
    }

    /** A new page: what it is called and what it says; the rest is set up later, in Studio or in the page settings. */
    public function createForm(bool $canEditMenu): Form
    {
        $fields = [
            Input::make('title', __('admin-pages.fields.title.label'))
                ->required()
                ->placeholder(__('admin-pages.fields.title.placeholder')),
            Input::make('route', __('admin-pages.fields.route.label'))
                ->placeholder(__('admin-pages.fields.route.placeholder'))
                ->help(__('admin-pages.fields.route.help_new')),
        ];
        if ($canEditMenu) {
            $fields[] = SwitchField::make('in_menu', __('admin-pages.fields.in_menu.label'))->help(__(
                'admin-pages.fields.in_menu.help',
            ));
        }
        $fields[] = Component::make('disclosure', 'page-content-more')
            ->props(['label' => 'admin-pages.fields.content.toggle'])
            ->child(
                Textarea::make('content', __('admin-pages.fields.content.label'))
                    ->richtext()
                    ->rows(5)
                    ->help(__('admin-pages.fields.content.help')),
            );

        return Form::make('page-main-form')
            ->action($this->endpoint('savePage'))
            ->method('post')
            ->fields($fields)
            ->rules(['route' => ['max:255'], 'title' => ['required', 'max:190']])
            ->child(Component::make('button')->props([
                'type' => 'submit',
                'label' => 'admin-pages.buttons.create',
                'variant' => 'primary',
            ]))
            ->bind(['title' => '', 'content' => '', 'route' => '', 'in_menu' => false]);
    }

    public function mainForm(Page $page): Form
    {
        $form = Form::make('page-main-form')
            ->action($this->endpoint('updatePage'))
            ->method('post')
            ->fields($this->mainFields($page))
            ->rules([
                'route' => ['required', 'max:255'],
                'title' => ['required'],
            ]);

        $form->child(Component::make('button')->props([
            'type' => 'submit',
            'label' => 'admin-pages.buttons.save',
            'variant' => 'primary',
            'icon' => 'sl.linear.diskette',
        ]));

        $form->bind($this->values($page));

        return $form;
    }

    /**
     * @return list<Field|Component>
     */
    private function mainFields(Page $page): array
    {
        return [
            Hidden::make('_action')->value('updatePage'),
            Hidden::make('id')->value((string) $page->id),

            Input::make('title', __('admin-pages.fields.title.label'))
                ->translatable()
                ->required()
                ->placeholder(__('admin-pages.fields.title.placeholder')),

            Input::make('route', __('admin-pages.fields.route.label'))
                ->required()
                ->placeholder(__('admin-pages.fields.route.placeholder'))
                ->help(__('admin-pages.fields.route.help')),

            Component::make('disclosure', 'page-seo')
                ->props(['label' => 'admin-pages.more.seo', 'hint' => $this->seoHint($page)])
                ->children([
                    Textarea::make('description', __('admin-pages.fields.description.label'))
                        ->translatable()
                        ->rows(3)
                        ->placeholder(__('admin-pages.fields.description.placeholder'))
                        ->help(__('admin-pages.fields.description.help')),
                    Picker::make('keywords', __('admin-pages.fields.keywords.label'))
                        ->options([])
                        ->allowCustom()
                        ->placeholder(__('admin-pages.fields.keywords.placeholder')),
                    Select::make('robots', __('admin-pages.fields.robots.label'))
                        ->options($this->robotsOptions((string) $page->robots))
                        ->help(__('admin-pages.fields.robots.help')),
                    Media::make('og_image', __('admin-pages.fields.og_image.label'))->help(__(
                        'admin-pages.fields.og_image.help',
                    )),
                ]),

            Component::make('disclosure', 'page-access')
                ->props(['label' => 'admin-pages.more.access', 'hint' => $this->audienceLabel($page)])
                ->children([
                    SwitchField::make(
                        'visibleOnlyForLoggedIn',
                        __('admin-pages.fields.visible_only_for_logged_in.label'),
                    )->help(__('admin-pages.fields.visible_only_for_logged_in.help')),
                    SwitchField::make(
                        'visibleOnlyForGuests',
                        __('admin-pages.fields.visible_only_for_guests.label'),
                    )->help(__('admin-pages.fields.visible_only_for_guests.help')),
                    Picker::make('permissions', __('admin-pages.title.permissions'))
                        ->source('permissions')
                        ->help(__('admin-pages.permissions.help')),
                ]),
        ];
    }

    /**
     * "a, b" as stored ⇄ one chip per word in the form.
     *
     * @return list<string>
     */
    public static function keywordList(mixed $value): array
    {
        $words = is_array($value) ? $value : explode(',', (string) $value);

        return array_values(array_unique(array_filter(
            array_map(static fn(mixed $word): string => is_scalar($word) ? trim((string) $word) : '', $words),
            static fn(string $word): bool => $word !== '',
        )));
    }

    /**
     * The site-wide choices plus "as on the site"; a stored value outside them stays selectable.
     *
     * @return array<string, string>
     */
    private function robotsOptions(string $current): array
    {
        $options = [
            '' => __('admin-pages.fields.robots.inherit'),
            'index, follow' => __('admin-main-settings.options.robots.index_follow'),
            'index, nofollow' => __('admin-main-settings.options.robots.index_nofollow'),
            'noindex, nofollow' => __('admin-main-settings.options.robots.noindex_nofollow'),
            'noindex, follow' => __('admin-main-settings.options.robots.noindex_follow'),
        ];

        return $options + [$current => $current];
    }

    /**
     * @return array<string, mixed>
     */
    private function values(Page $page): array
    {
        return [
            'id' => $page->id,
            'route' => $page->route,
            'title' => $page->title,
            'description' => $page->description,
            'keywords' => self::keywordList($page->keywords),
            'robots' => $page->robots,
            'og_image' => $page->og_image,
            'visibleOnlyForLoggedIn' => $page->visibleOnlyForLoggedIn,
            'visibleOnlyForGuests' => $page->visibleOnlyForGuests,
            'permissions' => $this->selectedPermissionNames($page),
        ];
    }

    private function seoHint(Page $page): string
    {
        $filled = 0;
        foreach ([$page->description, $page->keywords, $page->og_image] as $value) {
            $filled += trim((string) $value) !== '' ? 1 : 0;
        }

        return __('admin-pages.more.seo_filled', [':filled' => $filled, ':total' => 3]);
    }

    private function audienceLabel(Page $page): string
    {
        return match (true) {
            $page->visibleOnlyForLoggedIn => __('admin-pages.status.members'),
            $page->visibleOnlyForGuests => __('admin-pages.status.guests'),
            default => __('admin-pages.status.public'),
        };
    }

    /**
     * Legacy widget blocks, read-only. Delete stays so an operator can clear a block that breaks the page.
     */
    private function blocksDisclosure(Page $page): Component
    {
        $blocks = $page->blocks;

        $children = [
            Component::make('alert', 'page-blocks-hint')->props([
                'variant' => 'info',
                'text' => 'admin-pages.more.blocks_hint',
            ]),
        ];
        foreach ($blocks as $block) {
            if ($block instanceof PageBlock) {
                $children[] = $this->blockRow($block);
            }
        }

        return Component::make('disclosure', 'page-blocks')
            ->props(['label' => 'admin-pages.more.blocks', 'hint' => (string) count($blocks)])
            ->children($children);
    }

    private function blockRow(PageBlock $block): Component
    {
        return Component::make('stack', 'page-block-' . $block->id)
            ->props(['direction' => 'horizontal', 'gap' => 'sm', 'align' => 'center'])
            ->children([
                Component::make('badge', 'page-block-name-' . $block->id)->props([
                    'text' => $block->widget,
                    'color' => 'muted',
                    'icon' => 'sl.linear.widget-4',
                ]),
                // Page-level action (PageListPage): it carries the confirm dialog.
                Component::make('button', 'page-block-delete-' . $block->id)->props([
                    'label' => 'admin-pages.buttons.delete',
                    'icon' => 'sl.linear.trash-bin-trash',
                    'variant' => 'danger-ghost',
                    'size' => 'small',
                    'action' => 'deleteBlock',
                    'params' => ['block_id' => (string) $block->id],
                    'confirm' => 'admin-pages.blocks.delete.confirm',
                ]),
            ]);
    }

    /**
     * @return list<string>
     */
    private function selectedPermissionNames(Page $page): array
    {
        $names = [];
        foreach ($page->permissions as $permission) {
            $names[] = (string) $permission->name;
        }

        return $names;
    }

    private function endpoint(string $action): string
    {
        return '/admin/ui/action?_surface=' . rawurlencode('pages.form') . '&_action=' . rawurlencode($action);
    }
}
