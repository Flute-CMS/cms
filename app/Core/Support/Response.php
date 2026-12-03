<?php

declare(strict_types = 1);

namespace Flute\Core\Support;

use Flute\Core\Support\Htmx\Response\HtmxClientRedirectResponse;
use Flute\Core\Support\Htmx\Response\HtmxClientRefreshResponse;
use Flute\Core\Support\Htmx\Response\HtmxResponse;
use Flute\Core\Support\Htmx\Response\HtmxStopPollingResponse;
use Flute\Core\Template\Template;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class Response
{
    protected Template $template;

    protected SymfonyResponse $response;

    public function __construct(Template $template)
    {
        $this->template = $template;
        $this->response = new SymfonyResponse();
    }

    public function success(mixed $message = 'success', int $status = 200): JsonResponse
    {
        return $this->json([
            'success' => $message,
        ], $status);
    }

    public function error(
        int $status = 404,
        ?string $message = null,
        bool $reportHttpFailure = true,
    ): JsonResponse|SymfonyResponse {
        if ($reportHttpFailure) {
            ExceptionReporter::reportHttpFailure($status, $message);
        }

        /** @var FluteRequest $request */
        $request = app(FluteRequest::class);

        if ($status >= 500 && function_exists('is_debug') && !is_debug()) {
            $message = __('def.internal_server_error');
        }

        if ($request->expectsJson() || $request->isAjax()) {
            return $this->json([
                'error' => $message,
            ], $status);
        }

        // Router-level 404/403 skips route middleware, so auth may not be
        // hydrated yet when the error layout reads user()->isLoggedIn().
        if (function_exists('user') && function_exists('is_installed') && is_installed()) {
            try {
                user()->authSession(true);
            } catch (\Throwable) {
                // @mago-expect lint:no-empty-catch-clause — an unhydrated session renders the error page as a guest.
            }
        }

        return $this->make(
            $this->template
                ->renderError($status, [
                    'message' => $message,
                ])
                ->render(),
            $status,
        );
    }

    /**
     * @return $this
     */
    public function header(string $key, string $value): self
    {
        $this->response->headers->set($key, $value);

        return $this;
    }

    /**
     * @return $this
     */
    public function withHeaders(array $headers): self
    {
        foreach ($headers as $key => $value) {
            $this->header($key, $value);
        }

        return $this;
    }

    public function make(string $content = '', int $status = 200, array $headers = []): SymfonyResponse
    {
        $response = $this->response;

        if ($this->currentRequestMethod() === 'HEAD') {
            $content = '';
        }
        $response->setContent($content);
        $response->setStatusCode($status);
        $this->withHeaders($headers);

        $this->response = new SymfonyResponse();

        return $response;
    }

    protected function currentRequestMethod(): string
    {
        try {
            return request()->getMethod();
        } catch (\Throwable) {
            return 'GET';
        }
    }

    public function view(string $view, array $data = [], int $status = 200, array $headers = []): SymfonyResponse
    {
        $content = view($view, $data)->toHtml();

        return $this->make($content, $status, $headers);
    }

    public function json(mixed $data, int $status = 200, array $headers = [], bool $json = false): JsonResponse
    {
        return new JsonResponse($data, $status, $headers, $json);
    }

    public function redirect(
        string $url,
        int $status = 302,
        array $headers = [],
        bool $redirectForced = false,
    ): RedirectResponse {
        $redirect = app()->make(RedirectResponse::class, ['to' => $url, 'status' => $status, 'headers' => $headers]);

        return $redirectForced ? $redirect->send() : $redirect;
    }

    /**
     * Forces a redirect and immediately halts execution.
     */
    public function forceRedirect(string $url, int $status = 302, array $headers = []): void
    {
        $redirect = app()->make(RedirectResponse::class, ['to' => $url, 'status' => $status, 'headers' => $headers]);
        $redirect->send();
        exit();
    }

    public function file(string $file, int $status = 200, array $headers = []): BinaryFileResponse
    {
        return new BinaryFileResponse($file, $status, $headers);
    }

    public function streamable(callable $callback, int $status = 200, array $headers = []): StreamedResponse
    {
        return new StreamedResponse($callback, $status, $headers);
    }

    public function noContent(int $status = 204, array $headers = []): SymfonyResponse
    {
        return $this->make('', $status, $headers);
    }

    public function htmxRedirect(string $url): HtmxClientRedirectResponse
    {
        return new HtmxClientRedirectResponse($url);
    }

    public function htmxRefresh(): HtmxClientRefreshResponse
    {
        return new HtmxClientRefreshResponse();
    }

    public function htmxStopPolling(): HtmxStopPollingResponse
    {
        return new HtmxStopPollingResponse();
    }

    public function htmx(): HtmxResponse
    {
        return new HtmxResponse();
    }
}
