<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Services;

use Flute\Core\Modules\Sections\Controllers\SectionLiveController;
use Flute\Core\Modules\Sections\Controllers\SectionPageController;
use Flute\Core\Router\Contracts\RouterInterface;

/**
 * Registers section routes. Router has no priority — registration order wins,
 * so this is called from SectionsServiceProvider::boot() (right after Wire in
 * bootstrap) so `/wire` beats the content fallback.
 *
 * Public fallback `GET /{slug}` (excludes admin/studio/wire/_).
 */
final class SectionRouteBinder
{
    public function register(RouterInterface $router): void
    {
        // wire$ — defense-in-depth: /wire is registered earlier (bootstrap), but
        // shadowing an infra endpoint with the content fallback is too costly
        // to rely only on provider order.
        $router->redirect('/home', '/');
        $router->registerAttributeRoutesFromClass(SectionLiveController::class);

        $router
            ->get('/{slug}', [SectionPageController::class, 'show'])
            ->where('slug', '(?!admin$)(?!studio$)(?!wire$)(?!home$)(?!_)[^/]+')
            ->name('sections.fallback');
    }
}
