<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Announcements\Providers;

use Flute\Core\Calendar\Sources\AnnouncementsSource;
use Flute\Core\Events\OnRouteFoundEvent;
use Flute\Core\Modules\Announcements\Services\AnnouncementService;
use Flute\Core\Modules\Announcements\Services\AnnouncementView;
use Flute\Core\Support\AbstractServiceProvider;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Flute\Core\Template\Template;
use Flute\Core\Template\TemplateAssets;

/**
 * Serves the public side of site announcements: the bar and pop-up render into the `before-content` slot once a front GET route is found. Nothing live means no markup and no script.
 */
final class AnnouncementsServiceProvider extends AbstractServiceProvider
{
    // @mago-expect analysis:non-existent-class-like — mago does not index vendor/php-di
    public function register(\DI\ContainerBuilder $containerBuilder): void
    {
        // @mago-expect analysis:invalid-method-access — php-di is outside mago's view
        $containerBuilder->addDefinitions([AnnouncementService::class => \DI\autowire()]);
    }

    // @mago-expect analysis:non-existent-class-like — mago does not index vendor/php-di
    public function boot(\DI\Container $container): void
    {
        if (!is_installed()) {
            return;
        }

        $base = dirname(__DIR__);
        $this->addNamespace('announcements', $base . '/Resources/views');
        translation()->loadTranslationsFromDirectory($base . '/Resources/lang');
        router()->registerAttributeRoutes([$base . '/Controllers'], 'Flute\\Core\\Modules\\Announcements\\Controllers');
        $container->get(SurfaceRegistry::class)->add(SurfaceKeys::CALENDAR_SOURCE, AnnouncementsSource::class);

        // Folded into the theme master at boot, never per request: the warmed bundle's cache key must
        // equal what a front page reads, or the first visitor pays the full inline compile.
        app(TemplateAssets::class)->addScssFile($base . '/Resources/assets/announcements.scss', 'main');

        if (!is_cli()) {
            events()->addListener(OnRouteFoundEvent::NAME, static fn(OnRouteFoundEvent $event) => self::inject(
                $event,
                $base,
            ));
        }
    }

    private static function inject(OnRouteFoundEvent $event, string $base): void
    {
        $request = $event->getRequest();
        $path = '/' . ltrim($request->getPathInfo(), '/');

        if (
            $request->getMethod() !== 'GET'
            || preg_match('#^/(admin|api|live|wire|_[a-z]*)(/|$)#', $path) === 1
            || $request->htmx()->isHtmxRequest() && !$request->htmx()->isBoosted()
        ) {
            return;
        }

        // Styles for the bar ride in the theme master (boot()); a prefetch needs no markup of its own.
        if ($request->isPrefetch()) {
            return;
        }

        /** @var TemplateAssets $assets */
        $assets = app(TemplateAssets::class);

        /** @var AnnouncementService $service */
        $service = app(AnnouncementService::class);
        $user = user()->isLoggedIn() ? user()->getCurrentUser() : null;
        $cookie = $request->cookies->get(AnnouncementService::COOKIE);
        $visible = $service->visible(
            $path,
            $user,
            AnnouncementService::cookieTokens(is_string($cookie) ? $cookie : null),
        );

        if ($visible['bar'] === null && $visible['popup'] === null) {
            return;
        }

        /** @var Template $template */
        $template = app(Template::class);
        $template->prependTemplateToSection('before-content', 'announcements::slot', [
            'bar' => $visible['bar'] !== null ? AnnouncementView::present($visible['bar']) : null,
            'popup' => $visible['popup'] !== null ? AnnouncementView::present($visible['popup']) : null,
            'units' => AnnouncementView::units(),
            'dismissUrl' => $user !== null ? (string) url('/announcements/{id}/dismiss') : null,
            'script' => $assets->assetFunction('Core/Modules/Announcements/Resources/assets/announcements.js', true),
        ]);
    }
}
