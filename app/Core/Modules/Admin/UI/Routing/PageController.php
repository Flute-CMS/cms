<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Routing;

use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Shell\ModuleTabs;
use Flute\Admin\UI\Shell\ShellCrumbs;
use Flute\Admin\UI\Support\AdminUI;
use Flute\Core\Router\Route;
use Flute\Core\Support\BaseController;
use Symfony\Component\HttpFoundation\Response;

final class PageController extends BaseController
{
    /**
     * @return Response the rendered page, or a 403 when unauthorized, a 404 when there is nothing to show
     */
    public function show(Page $page, PageContext $context): Response
    {
        if (!$page->exists($context)) {
            return $this->respondWithError(__('def.page_not_found'), Response::HTTP_NOT_FOUND);
        }

        if (!$page->authorize($context)) {
            return $this->respondWithError(__('def.permission_denied'), Response::HTTP_FORBIDDEN);
        }

        $schema = $page->schema($context);
        ModuleTabs::decorate($page, $schema, $context);
        // Hub tabs stand above the page header: headers of sibling pages differ in height and would move the strip.
        $schema->moveToFront('page-tabs');
        $schemaHtml = AdminUI::renderer()->render($schema);

        // Full navigation renders the Product Shell chrome; an htmx fragment
        // request gets the chrome-less body so idiomorph swaps only #screen-container.
        $view = request()->htmx()->isHtmxRequest() ? 'admin::ui.page' : 'admin::ui.shell-chrome';
        $route = router()->getCurrentRoute();
        // htmx swaps only a 2xx answer: in-panel navigation keeps the page's own empty state on screen.
        $status = request()->htmx()->isHtmxRequest() ? Response::HTTP_OK : $page->httpStatus($context);

        return response()->view(
            $view,
            [
                'schemaHtml' => $schemaHtml,
                'title' => $page->title(),
                'crumbParent' => $page->crumbParent($context),
                // A route with a placeholder (`/admin/servers/{id}`) is a record page:
                // the top-bar trail names it by its own heading. Any page may name its step itself (a create form).
                'crumbRecord' =>
                    $page->crumbRecord($context)
                        ?? (
                            $route instanceof Route && str_contains($route->getSymfonyRoute()->getPath(), '{')
                                ? ShellCrumbs::heading($schemaHtml)
                                : null
                        ),
            ],
            $status,
        );
    }
}
