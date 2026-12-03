<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\GlobalSearch\Admin\Package\Pages;

use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Form\Fields\Input;
use Flute\Admin\UI\Form\Fields\Select;
use Flute\Admin\UI\Form\Fields\SwitchField;
use Flute\Admin\UI\Form\Form;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Table\Column;
use Flute\Admin\UI\Table\RowAction;
use Flute\Admin\UI\Table\Table;
use Flute\Admin\UI\Table\TableState;
use Flute\Core\Modules\GlobalSearch\Admin\Package\Handlers\SaveSearchSettingsAction;
use Flute\Core\Modules\GlobalSearch\Admin\Package\Handlers\ToggleSearchProviderAction;
use Flute\Core\Modules\GlobalSearch\Services\SearchRegistry;

/**
 * Module-wide switches in a bound form; each provider row toggles through its own action, so a stale form cannot disable one by omission.
 */
final class SearchSettingsPage extends Page
{
    public const URL = '/admin/search-module/settings';

    public const FORM_ID = 'search-settings-form';

    public function title(): ?string
    {
        return 'search_module.admin.settings';
    }

    public function permission(): string|array|null
    {
        return 'admin.search';
    }

    public function schema(PageContext $ctx): Schema
    {
        return Schema::make([
            Component::make('page-header', 'search-settings-header')->props([
                'title' => 'search_module.admin.settings',
                'description' => 'search_module.admin.settings_description',
                'icon' => 'sl.linear.magnifer',
            ]),
            Component::make('card', 'search-settings-general')
                ->props(['title' => 'search_module.admin.sections.general'])
                ->child($this->form()),
            Component::make('card', 'search-settings-providers')
                ->props([
                    'title' => 'search_module.admin.sections.providers',
                    'description' => 'search_module.admin.sections.providers_desc',
                ])
                ->child($this->providers()),
        ]);
    }

    public function actions(PageContext $ctx): ActionRegistry
    {
        $registry = new ActionRegistry();

        $registry->register(
            ActionDescriptor::make('saveSearchSettings')
                ->authorize('admin.search')
                ->handler(SaveSearchSettingsAction::class),
        );

        $registry->register(
            ActionDescriptor::make('toggleProvider')
                ->authorize('admin.search')
                ->handler(ToggleSearchProviderAction::class),
        );

        return $registry;
    }

    private function form(): Component
    {
        $displayMode = (string) config('search.display_mode', 'modal');
        $displayMode = in_array($displayMode, ['modal', 'dropdown'], true) ? $displayMode : 'modal';

        $enabled = filter_var(config('search.enabled', true), FILTER_VALIDATE_BOOLEAN);
        $onlyAuth = filter_var(config('search.only_authenticated', true), FILTER_VALIDATE_BOOLEAN);
        $minLength = (int) config('search.min_length', 2);
        $limit = (int) config('search.limit', 20);

        $submit = Component::make('button', self::FORM_ID . '-submit')->props([
            'type' => 'submit',
            'variant' => 'primary',
            'icon' => 'sl.linear.diskette',
            'label' => 'def.save',
        ]);

        return Form::make(self::FORM_ID)
            ->action((string) url(self::URL . '?_action=saveSearchSettings'))
            ->method('post')
            ->fields([
                SwitchField::make('enabled', __('search_module.admin.enabled'))
                    ->help(__('search_module.admin.enabled_help'))
                    ->value($enabled),
                SwitchField::make('only_authenticated', __('search_module.admin.only_authenticated'))
                    ->help(__('search_module.admin.only_authenticated_help'))
                    ->value($onlyAuth),
                Select::make('display_mode', __('search_module.admin.display_mode'))
                    ->help(__('search_module.admin.display_mode_help'))
                    ->options([
                        'modal' => (string) __('search_module.admin.display_mode_modal'),
                        'dropdown' => (string) __('search_module.admin.display_mode_dropdown'),
                    ])
                    ->allowEmpty(false)
                    ->value($displayMode),
                Input::make('min_length', __('search_module.admin.min_length'))
                    ->type('number')
                    ->help(__('search_module.admin.min_length_help'))
                    ->value((string) $minLength),
                Input::make('limit', __('search_module.admin.limit'))
                    ->type('number')
                    ->help(__('search_module.admin.limit_help'))
                    ->value((string) $limit),
                $submit,
            ])
            ->rules([
                'min_length' => ['numeric'],
                'limit' => ['numeric'],
            ])
            ->bind([
                'enabled' => $enabled,
                'only_authenticated' => $onlyAuth,
                'display_mode' => $displayMode,
                'min_length' => $minLength,
                'limit' => $limit,
            ]);
    }

    private function providers(): Table
    {
        $registry = app(SearchRegistry::class);

        $rows = [];
        foreach ($registry->all() as $provider) {
            $key = $provider->getKey();
            $rows[] = [
                'id' => $key,
                'key' => $key,
                'title' => $provider->getTitle(),
                'desc' => $provider->getDescription(),
                'enabled' => $registry->isProviderEnabled($key),
            ];
        }

        return Table::make('search-providers')
            ->columns([
                Column::make('title', 'search_module.admin.table.provider')->view('admin::ui.cells.title-desc'),
                Column::make('key', 'search_module.admin.table.key')->copyable(),
                Column::make('enabled', 'search_module.admin.table.status')
                    ->align('center')
                    ->view('admin::ui.cells.boolean-pill', [
                        'trueLabel' => 'search_module.admin.table.enabled',
                        'falseLabel' => 'search_module.admin.table.disabled',
                    ]),
            ])
            ->state(TableState::fromQuery([], 'search-providers', [], []))
            ->rows($rows)
            ->total(count($rows))
            ->rowActions([
                RowAction::make('toggleProvider', 'search_module.admin.table.enabled')->icon('sl.linear.power'),
            ])
            ->emptyText('search_module.admin.table.empty');
    }
}
