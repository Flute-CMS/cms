<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Home\Controllers;

use Flute\Core\Modules\Installer\Middlewares\IsInstalledMiddleware;
use Flute\Core\Modules\Sections\Controllers\SectionPageController;
use Flute\Core\Modules\Sections\Services\SlugMap;
use Flute\Core\Modules\Studio\Content\EditTarget;
use Flute\Core\Modules\Studio\Http\StudioInjector;
use Flute\Core\Router\Annotations\Route;
use Flute\Core\Support\BaseController;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class HomeController extends BaseController
{
    #[Route('/', methods: ['GET'], name: 'home', middleware: IsInstalledMiddleware::class)]
    public function index(): Response|View
    {
        $slugMap = app(SlugMap::class);
        $hasPage =
            $slugMap->resolve('home') !== null
            || StudioInjector::modeOf(StudioInjector::requested()) !== ''
            && EditTarget::allowed()
            && $slugMap->draftOnly('home') !== null;

        if ($hasPage) {
            return app(SectionPageController::class)->show('home');
        }

        return view('flute::pages.home');
    }
}
