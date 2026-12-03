<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Routing;

use Flute\Admin\UI\Action\ActionNotFoundException;
use Flute\Admin\UI\Action\ActionUnauthorizedException;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Support\AdminUI;
use Flute\Core\Authorization\ElevationService;
use Flute\Core\Exceptions\ElevationRequiredException;
use Flute\Core\Support\BaseController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Dispatches a named server action declared by a page. Names resolve only against the page's own ActionRegistry, so a request string never reaches an arbitrary method.
 * HTMX needs triggers and redirects on a 2xx, never a 3xx.
 */
final class ActionController extends BaseController
{
    public function dispatch(Page $page, PageContext $context): Response
    {
        // The page gate covers every action; a descriptor's own permission only narrows it.
        if (!$page->authorize($context)) {
            return $this->respondWithError(__('def.permission_denied'), Response::HTTP_FORBIDDEN);
        }

        $name = $context->input('_action');

        if (!is_string($name) || $name === '') {
            return $this->respondWithError(__('def.unknown_error'), Response::HTTP_NOT_FOUND);
        }

        $registry = $page->actions($context);

        try {
            $result = AdminUI::executor()->execute($registry, $name, $context);
        } catch (ActionNotFoundException) {
            return $this->respondWithError(__('def.unknown_error'), Response::HTTP_NOT_FOUND);
        } catch (ActionUnauthorizedException|AccessDeniedHttpException) {
            return $this->respondWithError(__('def.permission_denied'), Response::HTTP_FORBIDDEN);
        } catch (ElevationRequiredException $e) {
            // Step-up required: 403 carrying an elevation hint so the client can
            // prompt for re-confirmation (password / 2FA) and retry. Only ever
            // reached when config('auth.step_up_enabled') is true.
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

        $headers = AdminUI::events()->toHeaders($result);

        return response()->make('', Response::HTTP_OK, $headers);
    }
}
