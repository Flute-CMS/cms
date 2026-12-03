<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Home\Controllers;

use Flute\Core\Modules\Installer\Middlewares\IsInstalledMiddleware;
use Flute\Core\Router\Annotations\Route;
use Flute\Core\Support\BaseController;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class HomeController extends BaseController
{
    #[Route('/', methods: ['GET'], name: 'home', middleware: IsInstalledMiddleware::class)]
    public function index(): Response|View
    {
        $slugMap = app(\Flute\Core\Modules\Sections\Services\SlugMap::class);
        if ($slugMap->resolve('home') !== null) {
            return app(\Flute\Core\Modules\Sections\Controllers\SectionPageController::class)->show('home');
        }

        return view('flute::pages.home');
    }
}
