<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\SiteKit;

use DI\Container;
use Flute\Core\Events\OnRouteFoundEvent;
use Flute\Core\Localization\LocaleText;
use Flute\Core\Modules\Sections\Document\DocumentTranslations;
use Flute\Core\Modules\Studio\Http\StarterPreviewController;
use Flute\Core\Modules\Studio\Http\StudioInjector;
use Flute\Core\Modules\Studio\Starters\StarterApplier;
use Flute\Core\Modules\Studio\Starters\StarterCatalog;
use Flute\Core\Modules\Studio\Starters\StarterSite;
use Flute\Core\Modules\Studio\Translate\SiteTranslator;
use Flute\Core\Modules\Studio\Wire\StudioSeoSurface;
use Flute\Core\Modules\Studio\Wire\StudioStartersSurface;
use Flute\Core\Modules\Studio\Wire\StudioThemeSurface;
use Flute\Core\Modules\Studio\Wire\StudioTranslateSurface;
use Flute\Core\Wire\WireRegistry;

/**
 * Game starters, page SEO and site translation: container definitions and boot, kept out of StudioServiceProvider.
 * Reviewing a translation: `?studio_lang=<locale>` on the shell makes only that canvas request speak the language.
 */
final class SiteKitWiring
{
    public const REVIEW_PARAM = 'studio_lang';

    /**
     * @return array<string, mixed>
     */
    public static function definitions(): array
    {
        return [
            StarterCatalog::class => \DI\autowire(),
            StarterSite::class => \DI\autowire(),
            StarterApplier::class => \DI\autowire(),
            SiteTranslator::class => \DI\autowire(),
            StudioStartersSurface::class => \DI\autowire(),
            StudioTranslateSurface::class => \DI\autowire(),
            StudioSeoSurface::class => \DI\autowire(),
        ];
    }

    /**
     * @mago-ignore analysis:mixed-method-access,invalid-method-access,non-existent-class-like
     *
     * @mago-ignore analysis:mixed-assignment — untyped JSON / container data, narrowed where read
     */
    public static function boot(Container $container): void
    {
        $wire = $container->get(WireRegistry::class);
        $wire->lazy(StudioStartersSurface::SURFACE_ID, StudioStartersSurface::class);
        $wire->lazy(StudioTranslateSurface::SURFACE_ID, StudioTranslateSurface::class);
        $wire->lazy(StudioSeoSurface::SURFACE_ID, StudioSeoSurface::class);

        router()->registerAttributeRoutesFromClass(StarterPreviewController::class);

        // Decided once the route is found: the editor's session is known by then (not at boot), and
        // it comes after the translator's own switch, which knows only ?lang= and the cookie.
        events()->addListener(
            OnRouteFoundEvent::NAME,
            static function (): void {
                $locale = self::reviewLocale();
                // Also with null: the forced locale is static and a worker serves the next request with it.
                DocumentTranslations::force($locale);

                if ($locale === null) {
                    return;
                }

                // The canvas speaks the language; a wire call only re-renders the blocks in it (the shell's
                // own answers — status, toasts — stay in the editor's language).
                if (!str_starts_with(request()->getPathInfo(), '/wire')) {
                    app()->setLang($locale);
                }
            },
            -10,
        );
    }

    /**
     * The topbar language switcher, null on a one-language site. `current` is the language the shell reviews
     * (null = the original); each entry links the same editor page in its language.
     *
     * @return array{current: ?string, ai: bool, list: list<array{code: string, name: string, url: string}>}|null
     *
     * @mago-ignore analysis:mixed-assignment — untyped request query, narrowed where read
     */
    public static function switcher(): ?array
    {
        if (!LocaleText::isMultilingual()) {
            return null;
        }

        $default = LocaleText::defaultLocale();
        $asked = request()->query->get(self::REVIEW_PARAM);
        $query = request()->query->all();
        unset($query[self::REVIEW_PARAM]);
        $list = [];

        foreach (LocaleText::locales() as $code) {
            $list[] = [
                'code' => $code,
                'name' => __('langs.' . $code),
                'url' => StudioInjector::urlOf(
                    request()->getPathInfo() ?: '/',
                    $code === $default ? $query : $query + [self::REVIEW_PARAM => $code],
                    StudioInjector::SHELL,
                ),
            ];
        }

        return [
            'current' => is_string($asked) && $asked !== $default && in_array($asked, LocaleText::locales(), true)
                ? $asked
                : null,
            'ai' => user()->can(StudioTranslateSurface::AI) && ai()->available(),
            'list' => $list,
        ];
    }

    /**
     * The language under review on this request, or null. Wire calls from a reviewing shell re-render blocks in it;
     * only the page they come from knows the language.
     *
     * @mago-ignore analysis:mixed-assignment — untyped JSON / container data, narrowed where read
     */
    public static function reviewLocale(): ?string
    {
        if (!function_exists('request') || !StudioThemeSurface::isEditor()) {
            return null;
        }

        $request = request();
        $value = null;

        // A wire call first: the canvas's own fetches carry `studio=canvas` but only the page they come from knows the language.
        if (str_starts_with($request->getPathInfo(), '/wire')) {
            $from = [];
            parse_str((string) parse_url((string) $request->headers->get('referer', ''), PHP_URL_QUERY), $from);
            $value = in_array($from['studio'] ?? null, ['1', StudioInjector::CANVAS], true)
                ? $from[self::REVIEW_PARAM] ?? null
                : null;
        } elseif (StudioInjector::modeOf(StudioInjector::requested()) === StudioInjector::CANVAS) {
            $value = $request->query->get(self::REVIEW_PARAM);
        }

        return is_string($value) && in_array($value, LocaleText::locales(), true) ? $value : null;
    }
}
