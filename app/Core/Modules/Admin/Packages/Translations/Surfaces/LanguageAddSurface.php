<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Translations\Surfaces;

use Flute\Admin\Packages\Translations\Handlers\LanguageActions;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Form\Fields\Select;
use Flute\Admin\UI\Form\Fields\SwitchField;
use Flute\Admin\UI\Form\Form;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Support\AdminUI;
use Flute\Admin\UI\Surface\Contracts\AdminSurface;
use Flute\Core\Localization\Languages;
use Flute\Core\Localization\LocaleText;

final class LanguageAddSurface implements AdminSurface
{
    public const ID = 'language.add';

    public function id(): string
    {
        return self::ID;
    }

    public function authorize(PageContext $context): bool
    {
        return $context->can('admin.system');
    }

    public function actions(PageContext $context): ActionRegistry
    {
        return ( new ActionRegistry() )->register(
            ActionDescriptor::make('addLanguage')
                ->authorize('admin.system')
                ->handler(LanguageActions::add(...)),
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
        $shipped = Languages::shipped();
        $options = [];
        $meta = [];
        foreach (Languages::addable() as $code) {
            $options[$code] = __('langs.' . $code);
            $meta[$code] = ['image' => LocaleText::flag($code)];
        }
        asort($options, SORT_NATURAL | SORT_FLAG_CASE);
        $codes = array_map(strval(...), array_keys($options));
        $groups = array_filter([
            __('admin-translations.languages.ready') => array_values(array_intersect($codes, $shipped)),
            __('admin-translations.languages.empty') => array_values(array_diff($codes, $shipped)),
        ]);

        return AdminUI::renderer()->render(Schema::make([
            Component::make('page-header', self::ID . '-header')->props([
                'title' => 'admin-translations.languages.add',
                'icon' => 'sl.linear.global',
            ]),
            Form::make('language-add-form')
                ->action((string) url('/admin/ui/action?_surface=' . self::ID . '&_action=addLanguage'))
                ->fields([
                    Select::make('code', __('admin-translations.languages.language'))
                        ->options($options)
                        ->groups($groups)
                        ->optionsMeta($meta)
                        ->searchable()
                        ->required(),
                    SwitchField::make('visible', __('admin-translations.languages.visible'))->help(__(
                        'admin-translations.languages.visible_help',
                    )),
                    Component::make('button', 'language-add-submit')->props([
                        'type' => 'submit',
                        'variant' => 'primary',
                        'label' => 'admin-translations.languages.add',
                    ]),
                ]),
        ]));
    }
}
