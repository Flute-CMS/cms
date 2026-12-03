<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Routing;

use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Support\AdminUI;
use Flute\Admin\UI\Surface\AdminSurfaceRegistry;
use Flute\Core\Authorization\AdminAuthorization;
use Flute\Core\Router\Annotations\Route;
use Flute\Core\Support\BaseController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Lazy admin surface render (GET /admin/ui/surface). Read-only; mutations go through SurfaceActionController.
 * A record surface checks authorizeRecord against the trusted route PK before any render (read-side IDOR gate).
 */
final class SurfaceController extends BaseController
{
    public function __construct(
        private readonly AdminSurfaceRegistry $registry,
    ) {
    }

    #[Route(uri: '/admin/ui/surface', methods: ['GET'], name: 'admin.ui.surface', middleware: ['can:admin'])]
    public function show(): Response
    {
        return $this->handle(AdminUI::context());
    }

    /**
     * Pure decision tree, decoupled from the request kernel for testing.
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

        $ability = $surface->recordAbility();
        if ($ability !== null) {
            $record = $surface->resolveRecord($context);
            if ($record === null) {
                return $this->respondWithError(__('def.unknown_error'), Response::HTTP_NOT_FOUND);
            }

            try {
                $this->authorizeRecord($record, $ability, $surface->recordFallbackPermission());
            } catch (AccessDeniedHttpException $e) {
                $message = $e->getMessage() !== '' ? $e->getMessage() : __('def.permission_denied');

                return $this->respondWithError($message, Response::HTTP_FORBIDDEN);
            }
        }

        $html = $surface->render($context);
        if ($html === null) {
            return $this->respondWithError(__('def.unknown_error'), Response::HTTP_NOT_FOUND);
        }

        return response()->make($html, Response::HTTP_OK, [
            'Content-Type' => 'text/html; charset=UTF-8',
        ]);
    }

    /**
     * Per-record gate. Extracted so tests can override without the container.
     * Throws {@see AccessDeniedHttpException} (403) on deny.
     */
    protected function authorizeRecord(object $record, string $ability, ?string $fallback): void
    {
        app(AdminAuthorization::class)->authorizeRecord($record, $ability, $fallback);
    }
}
