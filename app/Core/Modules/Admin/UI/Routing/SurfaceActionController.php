<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Routing;

use Flute\Admin\UI\Action\ActionNotFoundException;
use Flute\Admin\UI\Action\ActionUnauthorizedException;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Support\AdminUI;
use Flute\Admin\UI\Surface\AdminSurfaceRegistry;
use Flute\Core\Authorization\ElevationService;
use Flute\Core\Exceptions\ElevationRequiredException;
use Flute\Core\Http\WriteGuard;
use Flute\Core\Router\Annotations\Route;
use Flute\Core\Support\BaseController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Admin surface action dispatch: POST /admin/ui/action?_surface=<id>&_action=<name>.
 * HTMX needs triggers and redirects on a 2xx, never a 3xx; the ActionResult is serialized into headers.
 */
final class SurfaceActionController extends BaseController
{
    public function __construct(
        private readonly AdminSurfaceRegistry $registry,
    ) {
    }

    #[Route(
        uri: '/admin/ui/action',
        methods: ['POST'],
        name: 'admin.ui.action',
        middleware: ['can:admin', 'csrf'],
        defaults: [WriteGuard::ACTION_ROUTE => true],
    )]
    public function dispatch(): Response
    {
        return $this->handle(AdminUI::context());
    }

    /**
     * Pure dispatch decision tree, decoupled from the request kernel. The
     * `can:admin` + `csrf` middleware have already run by the time this runs.
     */
    public function handle(PageContext $context): Response
    {
        $surfaceId = $context->input('_surface');
        if (!is_string($surfaceId) || $surfaceId === '') {
            return $this->respondWithError(__('def.unknown_error'), Response::HTTP_NOT_FOUND);
        }

        $surface = $this->registry->get($surfaceId);
        if ($surface === null) {
            return $this->respondWithError(__('def.unknown_error'), Response::HTTP_NOT_FOUND);
        }

        if (!$surface->authorize($context)) {
            return $this->respondWithError(__('def.permission_denied'), Response::HTTP_FORBIDDEN);
        }

        $name = $context->input('_action');
        if (!is_string($name) || $name === '') {
            return $this->respondWithError(__('def.unknown_error'), Response::HTTP_NOT_FOUND);
        }

        try {
            $result = AdminUI::executor()->execute($surface->actions($context), $name, $context);
        } catch (ActionNotFoundException) {
            return $this->respondWithError(__('def.unknown_error'), Response::HTTP_NOT_FOUND);
        } catch (ActionUnauthorizedException|AccessDeniedHttpException) {
            return $this->respondWithError(__('def.permission_denied'), Response::HTTP_FORBIDDEN);
        } catch (ElevationRequiredException $e) {
            $response = $this->respondWithError($e->getMessage(), Response::HTTP_FORBIDDEN);
            $response->headers->set('HX-Trigger', json_encode(['flute:elevation.required' => [
                'action' => $name,
            ]], JSON_THROW_ON_ERROR));
            $response->headers->set('X-Elevation-Required', app(ElevationService::class)->method());
            if ($e->reason !== null) {
                $response->headers->set('X-Elevation-Reason', rawurlencode($e->reason));
            }

            return $response;
        }

        return response()->make('', Response::HTTP_OK, AdminUI::events()->toHeaders($result));
    }
}
