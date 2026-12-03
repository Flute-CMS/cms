<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Page\Controllers;

use Flute\Core\Modules\Page\Services\PageManager;
use Flute\Core\Router\Annotations\Get;
use Flute\Core\Support\BaseController;
use Flute\Core\Support\FluteRequest;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class PageController extends BaseController
{
    public function index(FluteRequest $request, PageManager $pageManager): Response
    {
        $path = $request->getPathInfo();
        $page = $pageManager->getPage($path);

        if ($page->id ?? null) {
            if (!$page->isAccessibleBy(user()->isLoggedIn())) {
                if (!user()->isLoggedIn() && $page->visibleOnlyForLoggedIn) {
                    return redirect((string) url(route('login')));
                }

                return $this->error(__('def.access_denied'), 403);
            }
        }

        return $pageManager->renderPageContent($page);
    }

    #[Get('offline', name: 'pages.offline')]
    public function offline(): View
    {
        return view('flute::pages.offline');
    }
}
