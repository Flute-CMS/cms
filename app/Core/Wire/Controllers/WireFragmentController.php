<?php

declare(strict_types = 1);

namespace Flute\Core\Wire\Controllers;

use Flute\Admin\UI\PageContext;
use Flute\Core\Router\Annotations\Route;
use Flute\Core\Router\Middlewares\BanCheckMiddleware;
use Flute\Core\Support\BaseController;
use Flute\Core\Wire\WireContext;
use Flute\Core\Wire\WireRegistry;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Public wire fragment render — mirror of the admin {@see \Flute\Admin\UI\Routing\FragmentController}.
 *
 * GET /wire?_surface=<id>&_fragment=<id>
 *
 * Renders one fragment for targeted HTMX swaps; the surface is the allow-list, so undeclared ids get 404. Read-only, so plain GET.
 */
final class WireFragmentController extends BaseController
{
    public function __construct(
        private readonly WireRegistry $registry,
    ) {
    }

    #[Route(
        uri: '/wire',
        methods: ['GET'],
        name: 'wire.fragment',
        middleware: 'ban.check:' . BanCheckMiddleware::SURFACE,
    )]
    public function show(): Response
    {
        return self::conditional($this->handle(WireContext::fromRequest()), request());
    }

    /**
     * Answers 304 when the ETag still matches (a poll with nothing changed). A fragment is never a page: it must not move the address bar under an inherited hx-push-url.
     */
    public static function conditional(Response $response, Request $request): Response
    {
        if ($response->getStatusCode() === Response::HTTP_OK) {
            $response->headers->set('HX-Push-Url', 'false');
            $response->setEtag(hash('xxh3', (string) $response->getContent()));
            $response->isNotModified($request);
        }

        return $response;
    }

    /**
     * Pure render decision tree, decoupled from the request kernel for testing.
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

        $fragmentId = $context->input('_fragment');
        if (!is_string($fragmentId) || $fragmentId === '') {
            return $this->respondWithError(__('def.unknown_error'), Response::HTTP_NOT_FOUND);
        }

        $html = $surface->renderFragment($fragmentId, $context);
        if ($html === null) {
            return $this->respondWithError(__('def.unknown_error'), Response::HTTP_NOT_FOUND);
        }

        return response()->make($html, Response::HTTP_OK, [
            'Content-Type' => 'text/html; charset=UTF-8',
        ]);
    }
}
