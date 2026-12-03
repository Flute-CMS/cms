<?php

declare(strict_types = 1);

namespace Flute\Core\Wire\Controllers;

use Flute\Admin\UI\Action\ActionNotFoundException;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\Action\ActionUnauthorizedException;
use Flute\Admin\UI\PageContext;
use Flute\Core\Authorization\ElevationService;
use Flute\Core\Exceptions\ElevationRequiredException;
use Flute\Core\Http\WriteGuard;
use Flute\Core\Router\Annotations\Route;
use Flute\Core\Router\Middlewares\BanCheckMiddleware;
use Flute\Core\Support\BaseController;
use Flute\Core\Wire\Contracts\StaffSurface;
use Flute\Core\Wire\WireContext;
use Flute\Core\Wire\WireEngine;
use Flute\Core\Wire\WireRegistry;
use Symfony\Component\HttpFoundation\Response;

/**
 * Public wire action dispatch — mirror of the admin {@see \Flute\Admin\UI\Routing\ActionController}.
 *
 * POST /wire?_surface=<id>&_action=<name>
 *
 * Runs under the web middleware group (CSRF and throttling), as every public POST handler does.
 *
 * Surface and action names are resolved against allow-lists, so a request string never reaches an arbitrary method.
 * Results travel as HTMX headers on a 200 (HTMX needs triggers and redirects on 2xx, never 3xx).
 *
 * A form posted without scripts gets a redirect with the result as flash, since it cannot read the headers.
 */
final class WireActionController extends BaseController
{
    public function __construct(
        private readonly WireRegistry $registry,
    ) {
    }

    #[Route(
        uri: '/wire',
        methods: ['POST'],
        name: 'wire.action',
        middleware: ['web', 'ban.check:' . BanCheckMiddleware::SURFACE],
        defaults: [WriteGuard::ACTION_ROUTE => true],
    )]
    public function dispatch(): Response
    {
        $request = request();

        return $this->handle(
            WireContext::fromRequest(),
            !$request->isAjax() && !$request->htmx()->isHtmxRequest(),
            $request->headers->get(WireEngine::ACCEPT_HEADER) === 'body',
        );
    }

    /**
     * Pure dispatch decision tree, decoupled from the request kernel so it is unit-testable.
     *
     * @param bool $native the browser posted the form itself and shows whatever comes back
     * @param bool $bodyAccepted the client reads the events from the body when they outgrow a header
     */
    public function handle(PageContext $context, bool $native = false, bool $bodyAccepted = false): Response
    {
        $fail = $native
            ? fn(string $message, int $status): Response => $this->back('error', $message)
            : fn(string $message, int $status): Response => $this->respondWithError($message, $status);

        $surfaceId = $context->input('_surface');
        if (!is_string($surfaceId) || $surfaceId === '') {
            return $fail(__('def.unknown_error'), Response::HTTP_NOT_FOUND);
        }

        $surface = $this->registry->get($surfaceId);
        if ($surface === null) {
            return $fail(__('def.unknown_error'), Response::HTTP_NOT_FOUND);
        }

        if (!$surface->authorize($context)) {
            return $fail(__('def.permission_denied'), Response::HTTP_FORBIDDEN);
        }

        $name = $context->input('_action');
        if (!is_string($name) || $name === '') {
            return $fail(__('def.unknown_error'), Response::HTTP_NOT_FOUND);
        }

        try {
            $result = WireEngine::executor($surface instanceof StaffSurface)->execute(
                $surface->actions($context),
                $name,
                $context,
            );
        } catch (ActionNotFoundException) {
            return $fail(__('def.unknown_error'), Response::HTTP_NOT_FOUND);
        } catch (ActionUnauthorizedException) {
            return $fail(__('def.permission_denied'), Response::HTTP_FORBIDDEN);
        } catch (ElevationRequiredException $e) {
            // Step-up required: 403 carrying an elevation hint so the client can
            // prompt for re-confirmation and retry. Only reachable when
            // config('auth.step_up_enabled') is true (otherwise the guard is a
            // no-op), so this is inert by default.
            if ($native) {
                return $fail($e->getMessage(), Response::HTTP_FORBIDDEN);
            }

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

        if ($native) {
            return $this->answerNative($result);
        }

        [$body, $headers] = WireEngine::answer($result, $bodyAccepted);

        return response()->make($body, Response::HTTP_OK, $headers);
    }

    private function answerNative(ActionResult $result): Response
    {
        foreach ($result->operations() as $operation) {
            $payload = is_array($operation['payload']) ? $operation['payload'] : [];

            if ($operation['event'] === 'flute:toast' && is_string($payload['message'] ?? null)) {
                flash()->add(is_string($payload['type'] ?? null) ? $payload['type'] : 'success', $payload['message']);
            }

            if ($operation['event'] === 'flute:form.errors' && is_array($payload['errors'] ?? null)) {
                foreach ($payload['errors'] as $messages) {
                    $first = is_array($messages) ? reset($messages) : $messages;
                    if (is_string($first) && $first !== '') {
                        flash()->add('error', $first);
                    }
                }
            }
        }

        $target = $result->getRedirect() ?? $result->getLocation();

        return $target !== null ? redirect($target, Response::HTTP_SEE_OTHER) : $this->back();
    }

    private function back(?string $type = null, string $message = ''): Response
    {
        if ($type !== null && $message !== '') {
            flash()->add($type, $message);
        }

        return redirect()->back(Response::HTTP_SEE_OTHER);
    }
}
