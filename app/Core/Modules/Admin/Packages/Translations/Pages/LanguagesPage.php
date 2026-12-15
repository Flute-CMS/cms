<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Translations\Pages;

use Flute\Admin\Packages\Translations\Handlers\LanguageActions;
use Flute\Admin\Packages\Translations\Support\TranslationRows;
use Flute\Admin\Packages\Translations\Surfaces\LanguageAddSurface;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Table\Column;
use Flute\Admin\UI\Table\Table;
use Flute\Core\Localization\Languages;
use Flute\Core\Localization\LocaleText;

/** The site's languages: how much of each is translated, who sees it, and its phrases as a file. */
final class LanguagesPage extends Page
{
    public const URL = '/admin/translations/languages';

    public const TABLE = 'languages-table';

    private const PERMISSION = 'admin.system';

    public function title(): ?string
    {
        return 'admin-translations.languages.title';
    }

    public function permission(): string|array|null
    {
        return 'admin.translate';
    }

    public function schema(PageContext $ctx): Schema
    {
        $manages = $ctx->can(self::PERMISSION);
        $header = Component::make('page-header', 'languages-header')->props([
            'title' => 'admin-translations.title',
            'description' => 'admin-translations.languages.description',
            'docs' => 'site/translations#languages',
        ]);
        if ($manages && Languages::addable() !== []) {
            $header->child(Component::make('button', 'languages-add')->props([
                'label' => 'admin-translations.languages.add',
                'icon' => 'sl.linear.add-circle',
                'variant' => 'primary',
                'surface' => LanguageAddSurface::ID,
            ]));
        }

        $rows = $this->rows($ctx, $manages);

        return Schema::make([
            $header,
            TranslationsPage::tabs(),
            Component::make('raw', 'languages-bar')->props([
                'html' => (string) view('admin-translations::languages'),
            ]),
            Table::make(self::TABLE)
                ->columns([
                    Column::make('name', __('admin-translations.languages.language'))->view(
                        'admin-translations::cells.language',
                    ),
                    Column::make('percent', __('admin-translations.languages.progress'))->view(
                        'admin-translations::cells.progress',
                    ),
                    Column::make('visible', __('admin-translations.languages.on_site'))->view(
                        'admin::ui.cells.toggle',
                        $manages
                            ? [
                                'action' => 'toggleLanguage',
                                'lockedKey' => 'default',
                                'lockedLabel' => 'admin-translations.languages.default_locked',
                            ] : [],
                    ),
                    Column::make('menu', '')->align('right')->view('admin-translations::cells.menu'),
                ])
                ->rows($rows)
                ->total(count($rows))
                ->footer(false),
        ]);
    }

    /** @return list<array<string, mixed>> */
    private function rows(PageContext $ctx, bool $manages): array
    {
        // The Interface tab's rows and rule, so both screens agree on what is untranslated.
        $phrases = TranslationRows::all($ctx, 'interface');
        $total = count(array_filter($phrases, static fn(array $r): bool => $r['map'] !== []));
        $missing = TranslationRows::untranslated($phrases, Languages::editable());
        $visible = LocaleText::locales();
        $ai = $ctx->can('admin.ai') && ai()->assistant() && ai()->available();
        $rows = [];

        foreach (Languages::editable() as $code) {
            $done = $total - $missing[$code];
            $default = $code === LocaleText::defaultLocale();
            $rows[] = [
                'id' => $code,
                'name' => __('langs.' . $code),
                'default' => $default,
                'visible' => in_array($code, $visible, true),
                'done' => $done,
                'total' => $total,
                // Never 100 while a phrase is missing.
                'percent' => $total > 0 ? (int) floor(( $done * 100 ) / $total) : 0,
                // Flute AI drafts only empty phrases: a language off by a wrong-script phrase alone has nothing to draft.
                'menu' => $this->menu($code, $default, $manages, $ai && self::hasEmpty($phrases, $code)),
            ];
        }

        return $rows;
    }

    /** @param list<array{map: array<string, string>}> $phrases */
    private static function hasEmpty(array $phrases, string $code): bool
    {
        foreach ($phrases as $phrase) {
            if ($phrase['map'] !== [] && ( $phrase['map'][$code] ?? '' ) === '') {
                return true;
            }
        }

        return false;
    }

    /** @return list<array<string, mixed>> */
    private function menu(string $code, bool $default, bool $manages, bool $ai): array
    {
        $base = (string) url(self::URL . '/' . $code);
        $items = [
            [
                'label' => 'admin-translations.languages.menu.translate',
                'href' =>
                    url(InterfaceTranslationsPage::URL)
                        . '?'
                        . http_build_query(['translations_filters' => ['to' => $code, 'state' => 'missing']]),
            ],
        ];
        if ($ai) {
            $items[] = ['label' => 'admin-translations.languages.menu.draft', 'data' => ['language-draft' => $base]];
        }
        $items[] = ['label' => 'admin-translations.languages.menu.export', 'href' => $base . '/export'];
        $items[] = ['label' => 'admin-translations.languages.menu.import', 'data' => ['language-import' => $base]];
        if ($manages && !$default) {
            $items[] = [
                'label' => 'admin-translations.languages.menu.remove',
                'action' => 'removeLanguage',
                'rowId' => $code,
                'danger' => true,
                'confirm' => __('admin-translations.languages.remove_confirm', [':lang' => __('langs.' . $code)]),
            ];
        }

        return $items;
    }

    public function actions(PageContext $ctx): ActionRegistry
    {
        return (new ActionRegistry())
            ->register(
                ActionDescriptor::make('toggleLanguage')
                    ->authorize(self::PERMISSION)
                    ->handler(LanguageActions::toggle(...)),
            )
            ->register(
                ActionDescriptor::make('removeLanguage')
                    ->authorize(self::PERMISSION)
                    ->handler(LanguageActions::remove(...)),
            );
    }
}
