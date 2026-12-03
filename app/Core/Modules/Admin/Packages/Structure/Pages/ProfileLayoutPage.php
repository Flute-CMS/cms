<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Structure\Pages;

use Flute\Admin\Packages\Structure\Handlers\SaveProfileLayoutAction;
use Flute\Admin\Support\HubTabs;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Form\Fields\ButtonGroup;
use Flute\Admin\UI\Form\Fields\Hidden;
use Flute\Admin\UI\Form\Form;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Core\Modules\Profile\Services\ProfileOverviewService;
use Flute\Core\Modules\Profile\Support\ProfileOverviewCard;
use Flute\Core\Modules\Profile\Support\ProfileOverviewLayout;

/**
 * Order, width and visibility of the profile «Overview» cards; edits stay in the browser until the save bar posts the form.
 */
final class ProfileLayoutPage extends Page
{
    public const URL = '/admin/structure/profile';

    public const PERMISSION = 'admin.system';

    public const FORM = 'profile-layout-form';

    public function title(): ?string
    {
        return 'admin-structure.profile.title';
    }

    public function permission(): string|array|null
    {
        return self::PERMISSION;
    }

    public function schema(PageContext $ctx): Schema
    {
        $overview = app(ProfileOverviewService::class);
        $settings = $overview->settings();
        $cards = $overview
            ->arrangeable()
            ->map(static fn(ProfileOverviewCard $card): array => [
                'id' => $card->getId(),
                'title' => $card->getTitle(),
                'icon' => $card->getIcon(),
                'span' => $settings->chosenSpan($card->getId()),
                'wide' => $card->isWide(),
                'hidden' => $settings->isHidden($card->getId()),
            ])
            ->all();

        $columns = [];
        foreach (ProfileOverviewLayout::COLUMNS as $count) {
            $columns[$count] = (string) $count;
        }

        return Schema::make([
            Component::make('page-header', 'profile-layout-header')->props([
                'title' => 'admin-structure.profile.title',
                'description' => 'admin-structure.profile.description',
            ]),
            HubTabs::siteStructure($ctx),
            Form::make(self::FORM)
                ->action((string) url(self::URL . '?_action=saveProfileLayout'))
                ->fields([
                    ButtonGroup::make('columns', 'admin-structure.profile.columns')
                        ->options($columns)
                        ->value((string) $settings->columns)
                        ->help('admin-structure.profile.columns_help'),
                    Hidden::make('layout')->value(json_encode(array_map(static fn(array $card): array => [
                        'id' => $card['id'],
                        'span' => $card['span'],
                        'hidden' => $card['hidden'],
                    ], $cards), JSON_UNESCAPED_SLASHES)),
                    Component::make('structure-profile', 'profile-layout-board')->props([
                        'cards' => $cards,
                        'columns' => $settings->columns,
                    ]),
                ]),
        ]);
    }

    public function actions(PageContext $ctx): ActionRegistry
    {
        return ( new ActionRegistry() )->register(
            ActionDescriptor::make('saveProfileLayout')
                ->authorize(self::PERMISSION)
                ->handler(SaveProfileLayoutAction::class),
        );
    }
}
