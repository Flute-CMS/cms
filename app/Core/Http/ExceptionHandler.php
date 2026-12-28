<?php

declare(strict_types = 1);

namespace Flute\Core\Http;

use Clickfwd\Yoyo\Exceptions\HttpException;
use Flute\Core\Enums\BootContext;
use Flute\Core\Exceptions\ForcedRedirectException;
use Flute\Core\Http\Exceptions\ValidationException;
use Flute\Core\ModulesManager\ModuleLicence;
use Flute\Core\Support\ExceptionReporter;
use Flute\Core\Support\FluteRequest;
use Flute\Core\Theme\ThemeHealth;
use Flute\Core\Theme\ThemePreview;
use Symfony\Component\HttpFoundation\Exception\RequestExceptionInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class ExceptionHandler
{
    public function __construct(
        private readonly ContentNegotiator $negotiator,
        private readonly FluteRequest $request,
        private readonly DebugExceptionRenderer $debugRenderer,
    ) {
    }

    public function render(Throwable $exception): Response
    {
        ThemeHealth::failed($exception);
        $response = $this->respond($exception);

        // theme_check reads why a theme failed to render from the response it asked for.
        if (ThemePreview::checking()) {
            $response->headers->set(ThemePreview::ERROR_HEADER, ThemePreview::describe($exception));
        }

        return $response;
    }

    private function respond(Throwable $exception): Response
    {
        if ($exception instanceof ForcedRedirectException) {
            return response()->redirect($exception->getUrl(), $exception->getStatusCode());
        }

        if ($exception instanceof ValidationException) {
            return $this->negotiator->error([
                'code' => '422',
                'message' => $exception->getMessage(),
                'details' => $exception->getErrors(),
            ], 422);
        }

        if ($exception instanceof HttpException) {
            return $this->renderHttpException($exception->getStatusCode(), $exception->getMessage(), $exception);
        }

        if ($exception instanceof \Symfony\Component\HttpKernel\Exception\HttpException) {
            $response = $this->renderHttpException($exception->getStatusCode(), $exception->getMessage(), $exception);
            // Carry protocol headers the thrower set (e.g. Retry-After on a 429).
            $response->headers->add($exception->getHeaders());

            return $response;
        }

        // `?page[]=1` where a scalar is read: the visitor's address is wrong, the site is not broken.
        if ($exception instanceof RequestExceptionInterface) {
            return $this->renderHttpException(400, __('def.bad_request'), $exception);
        }

        // A module whose licence ran out after this process booted it: its pages are gone, not broken.
        if (ModuleLicence::isLicenceError($exception)) {
            logs('modules')->warning('A module refused to load: ' . $exception->getMessage());

            return $this->renderHttpException(404, __('def.page_not_found'), $exception);
        }

        if (is_debug()) {
            return $this->renderDebugResponse($exception);
        }

        ExceptionReporter::report($exception, 'http');

        return $this->negotiator->error(__('def.internal_server_error'), 500, false);
    }

    private function renderHttpException(int $status, string $message, Throwable $exception): Response
    {
        if ($status >= 500) {
            if (is_debug()) {
                $debugException = $exception->getPrevious() ?? $exception;

                return $this->renderDebugResponse($debugException);
            }

            ExceptionReporter::report($exception, 'http');

            return $this->negotiator->error(__('def.internal_server_error'), $status, false);
        }

        return $this->negotiator->error($message, $status);
    }

    private function renderDebugResponse(Throwable $exception): Response
    {
        ExceptionReporter::report($exception, 'http');

        $debug = $this->debugRenderer->render($exception);
        $status = $debug['status'];
        $html = $debug['html'];

        if ($this->negotiator->wantsHtmxFragment()) {
            // Fullscreen overlay: do not swap into the triggering component.
            // Header alone is enough for htmx/Wire handlers.
            return new Response($html, $status, [
                'Content-Type' => 'text/html; charset=UTF-8',
                'HX-Reswap' => 'none',
                'X-Flute-Debug-Exception' => '1',
            ]);
        }

        if (
            $this->request->expectsJson()
            || str_starts_with($this->request->getPathInfo(), BootContext::Api->pathPrefix() . '/')
        ) {
            return new JsonResponse(
                [
                    'data' => null,
                    'meta' => null,
                    'error' => [
                        'code' => (string) $status,
                        'message' => $exception->getMessage(),
                        'details' => null,
                    ],
                    'debug' => [
                        'html' => $html,
                        'class' => $exception::class,
                        'file' => $exception->getFile(),
                        'line' => $exception->getLine(),
                    ],
                ],
                $status,
                [
                    'X-Flute-Debug-Exception' => '1',
                ],
            );
        }

        return new Response($html, $status, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'X-Flute-Debug-Exception' => '1',
        ]);
    }
}
