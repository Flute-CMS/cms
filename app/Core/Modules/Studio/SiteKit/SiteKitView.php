<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\SiteKit;

use Flute\Core\Localization\LocaleText;
use Flute\Core\Modules\Sections\Document\DocumentTranslations;
use Flute\Core\Modules\Sections\Sections\SectionRegistry;
use Flute\Core\Modules\Studio\Content\EditTarget;
use Flute\Core\Modules\Studio\Http\StudioBoot;
use Flute\Core\Modules\Studio\Starters\StarterCatalog;
use Flute\Core\Modules\Studio\Starters\StarterSite;
use Flute\Core\Modules\Studio\Translate\DocumentUnit;
use Flute\Core\Modules\Studio\Translate\SiteTranslator;

/** What the shell's starters, SEO and translate UI need at boot (studio-starters/-seo/-translate.js). */
final class SiteKitView
{
    private const TEXT = [
        'starters.apply',
        'starters.applying',
        'starters.theme_row',
        'starters.theme_detail',
        'starters.replace',
        'starters.create',
        'starters.fill_prompt',
        'starters.done',
        'translate.progress',
        'translate.unit',
        'translate.done',
        'translate.nothing',
        'translate.stopped',
        'translate.source',
        'translate.planning',
        'translate.review_counts',
        'translate.accepted',
        'translate.pick_one',
        'translate.review_none',
        'seo.count',
        'seo.title_long',
        'seo.title_short',
        'seo.title_empty',
        'seo.desc_long',
        'seo.desc_short',
        'seo.desc_empty',
        'seo.shooting',
        'seo.shot_failed',
        'seo.generating',
        'seo.image_none',
        'seo.from',
    ];

    /**
     * @mago-ignore analysis:mixed-method-access,mixed-assignment,mixed-argument — container services
     *
     * @mago-ignore analysis:invalid-iterator,mixed-operand,redundant-cast — untyped JSON / container data, narrowed where read
     */
    public static function config(): string
    {
        $locale = StarterSite::baseLocale();
        $target = EditTarget::current();
        $page = $target?->page();
        $starters = [];

        foreach (app(StarterCatalog::class)->all() as $key => $starter) {
            $starters[] = [
                'key' => (string) $key,
                'label' => StarterCatalog::pick($starter['label'] ?? $key, $locale),
                'hint' => StarterCatalog::pick($starter['hint'] ?? '', $locale),
                'preview' => (string) url('/_studio/starter/' . $key),
            ];
        }

        $texts = $page === null ? [] : DocumentTranslations::texts($page->draft, app(SectionRegistry::class));
        $text = [];

        foreach (self::TEXT as $key) {
            $text[$key] = __('studio-kit.' . $key);
        }

        return (string) json_encode(
            [
                'page' => $page->id ?? 0,
                'pageTitle' => $page->name ?? '',
                'ai' => StudioBoot::assistant()?->boot() !== null,
                'canTheme' => user()->can('sections.theme'),
                'starters' => $starters,
                'languages' => array_map(static fn(string $code): array => [
                    'code' => $code,
                    'name' => __('langs.' . $code),
                ], LocaleText::locales()),
                'source' => $texts === [] ? LocaleText::defaultLocale() : DocumentUnit::sourceOf($texts),
                'review' => (string) ( request()->query->get(SiteKitWiring::REVIEW_PARAM) ?? '' ),
                'reviewParam' => SiteKitWiring::REVIEW_PARAM,
                'site' => [
                    'name' => transConfig('app.name'),
                    'url' => rtrim((string) config('app.url'), '/'),
                    'favicon' => (string) asset('favicon.ico'),
                    'image' => (string) asset('assets/img/social-image.jpg'),
                    'description' => transConfig('app.description'),
                ],
                'text' => $text,
            ],
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        );
    }

    /**
     * The canvas's review rows (this page and the zones around it) in the language under review.
     *
     * @mago-ignore analysis:mixed-method-access,mixed-assignment — container services
     */
    public static function review(): ?string
    {
        $locale = SiteKitWiring::reviewLocale();
        $target = EditTarget::current();

        if ($locale === null) {
            return null;
        }

        $rows = app(SiteTranslator::class)->review($target?->id() ?? 0, $locale);

        return (string) json_encode(
            ['locale' => $locale, 'rows' => $rows],
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        );
    }
}
