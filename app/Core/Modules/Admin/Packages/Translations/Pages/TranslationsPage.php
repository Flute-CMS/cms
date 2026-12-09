<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Translations\Pages;

use Flute\Admin\Packages\Translations\Handlers\SaveTranslationsAction;
use Flute\Admin\Packages\Translations\Handlers\SyncCommunityNowAction;
use Flute\Admin\Packages\Translations\Handlers\ToggleCommunitySyncAction;
use Flute\Admin\Packages\Translations\Support\TranslationRows;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Form\Form;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Core\Modules\Translation\Services\CommunityTranslationSync;

/**
 * Every admin-written text in every language side by side; rich texts open in their own form.
 */
class TranslationsPage extends Page
{
    public const URL = '/admin/translations';

    protected const SCOPE = 'content';

    /** Rows per page: content fits on one, interface phrases run into thousands. */
    protected const PER_PAGE = 500;

    /** Most languages shown side by side; more switch to source + one picked target. */
    private const WIDE = 3;

    public function title(): ?string
    {
        return 'admin-translations.title';
    }

    public function permission(): string|array|null
    {
        return 'admin.translate';
    }

    public function schema(PageContext $ctx): Schema
    {
        $header = Component::make('page-header', 'translations-header')->props([
            'title' => 'admin-translations.title',
            'description' => 'admin-translations.description.' . static::SCOPE,
            'docs' => 'site/translations',
        ]);

        $locales = TranslationRows::locales(static::SCOPE);
        if (count($locales) < 2) {
            return Schema::make([
                $header,
                self::tabs(),
                Component::make('empty-state', 'translations-single')
                    ->props([
                        'icon' => 'sl.linear.global',
                        'title' => 'admin-translations.single.title',
                        'description' => 'admin-translations.single.text',
                    ])
                    ->child(Component::make('button', 'translations-languages')->props([
                        'label' => 'admin-translations.languages.add',
                        'variant' => 'secondary',
                        'href' => (string) url(LanguagesPage::URL),
                    ])),
            ]);
        }

        $filters = (array) $ctx->input('translations_filters', []);
        $state = in_array($filters['state'] ?? '', ['missing', 'wrong'], true) ? (string) $filters['state'] : '';
        $query = mb_substr(trim((string) ( $filters['q'] ?? '' )), 0, 100);

        $all = TranslationRows::all($ctx, static::SCOPE);
        if (static::SCOPE === 'content' && $ctx->can('admin.system')) {
            // Built anyway: keep the sidebar badge exact for free (admin.system sees every source).
            TranslationRows::refreshCount($all);
        }
        $untranslated = TranslationRows::untranslated($all, $locales);

        // Source column is read-only; more than WIDE languages switch to source + one picked target.
        // A language texts are really written in beats the default (the owner writes Russian on an English site).
        $wide = count($locales) > self::WIDE || in_array($filters['to'] ?? '', $locales, true);
        $stray = TranslationRows::stray($all);
        // Otherwise the language most texts are written in, not an emptied default.
        $filled = array_map(
            static fn(string $l): int => count(array_filter(
                $all,
                static fn(array $r): bool => ( $r['map'][$l] ?? '' ) !== '',
            )),
            array_combine($locales, $locales),
        );
        $natural =
            $stray['locale']
            ?? (
                ( $filled[$locales[0]] * 2 ) >= max($filled)
                    ? $locales[0]
                    : (string) array_search(max($filled), $filled, true)
            );
        $from = in_array($filters['from'] ?? '', $locales, true) ? (string) $filters['from'] : $natural;
        $targets = array_values(array_diff($locales, [$from]));
        usort($targets, static fn(string $a, string $b): int => $untranslated[$b] <=> $untranslated[$a]);
        $pick = $stray !== null && in_array($locales[0], $targets, true) ? $locales[0] : $targets[0];
        $to = in_array($filters['to'] ?? '', $targets, true) ? (string) $filters['to'] : $pick;
        $columns = $wide ? [$from, $to] : [$from, ...$targets];

        // Untranslated = has text somewhere, but a target column on screen is empty or not in its language.
        $inputs = array_values(array_diff($columns, [$from]));
        $missing = static fn(array $r): bool => (
            $r['map'] !== []
            && array_filter(
                $inputs,
                static fn(string $l): bool => ( $r['map'][$l] ?? '' ) === '' || in_array($l, $r['wrong'], true),
            ) !== []
        );
        $wrong = static fn(array $r): bool => array_intersect($columns, $r['wrong']) !== [];

        $found = TranslationRows::search($all, $query);
        $shown = array_values(match ($state) {
            'missing' => array_filter($found, $missing),
            'wrong' => array_filter($found, $wrong),
            default => $found,
        });
        $pages = max(1, (int) ceil(count($shown) / static::PER_PAGE));
        $page = min($pages, max(1, (int) $ctx->input('translations_page', 1)));

        $view = [
            'scope' => static::SCOPE,
            'locales' => $locales,
            'columns' => $columns,
            'wide' => $wide,
            'source' => $from,
            'from' => $from,
            'to' => $to,
            'targets' => $targets,
            'state' => $state,
            'query' => $query,
            'counts' => [
                '' => count($found),
                'missing' => count(array_filter($found, $missing)),
                'wrong' => count(array_filter($found, $wrong)),
            ],
            'untranslated' => $untranslated,
            'stray' => $stray,
            'rows' => array_slice($shown, ( $page - 1 ) * static::PER_PAGE, static::PER_PAGE),
            'total' => count($shown),
            'page' => $page,
            'pages' => $pages,
            'perPage' => static::PER_PAGE,
            'aiReady' => ai()->assistant() && ai()->available(),
            'aiOffer' => ai()->offer(),
            'canAi' => ai()->assistant(),
        ];

        $components = [$header, self::tabs()];

        if (static::SCOPE === 'interface') {
            $components[] = $this->communityCard();
        }

        $components[] = Component::make('raw', 'translations-toolbar')->props([
            'html' => (string) view('admin-translations::toolbar', $view),
        ]);
        $components[] = Form::make('translations-form')
            ->action((string) url(static::URL . '?_action=saveTranslations'))
            ->method('post')
            ->child(Component::make('raw', 'translations-table')->props([
                'html' => (string) view('admin-translations::table', $view),
            ]));

        return Schema::make($components);
    }

    public static function tabs(): Component
    {
        return Component::make('page-tabs', 'translations-scopes')->props([
            'tabs' => [
                ['label' => 'admin-translations.scopes.content', 'href' => self::URL, 'exact' => true],
                ['label' => 'admin-translations.scopes.interface', 'href' => InterfaceTranslationsPage::URL],
                ['label' => 'admin-translations.languages.title', 'href' => LanguagesPage::URL],
            ],
        ]);
    }

    private function communityCard(): Component
    {
        $last = app(CommunityTranslationSync::class)->lastSyncAt();

        return Component::make('card', 'translations-community')
            ->props([
                'title' => 'admin-translations.community.title',
                'description' => 'admin-translations.community.description',
            ])
            ->child(Component::make('raw', 'translations-community-toggle')->props([
                'html' => (string) view('admin-translations::community', [
                    'on' => (bool) config('lang.community_sync', true),
                    'last' => $last,
                ]),
            ]));
    }

    public function actions(PageContext $ctx): ActionRegistry
    {
        return (new ActionRegistry())
            ->register(
                ActionDescriptor::make('saveTranslations')
                    ->authorize('admin.translate')
                    ->handler(SaveTranslationsAction::class),
            )
            ->register(
                ActionDescriptor::make('toggleCommunitySync')
                    ->authorize('admin.translate')
                    ->handler(ToggleCommunitySyncAction::class),
            )
            ->register(
                ActionDescriptor::make('syncCommunityNow')
                    ->authorize('admin.translate')
                    ->handler(SyncCommunityNowAction::class),
            );
    }
}
