<?php

declare(strict_types = 1);

namespace Flute\Core\Support;

use Flute\Core\Exceptions\TooManyRequestsException;
use Flute\Core\Support\Htmx\HtmxControllerTrait;
use Flute\Core\Support\Htmx\Response\HtmxResponse;
use Flute\Core\Validator\FluteValidator;
use Illuminate\Support\Arr;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

abstract class BaseController
{
    use HtmxControllerTrait;

    protected array $middlewares = [];

    /**
     * @param string|array<string, mixed> $message
     */
    public function error(string|array $message, int|string $status = 403): Response
    {
        $status = (int) $status;

        // Mask like Response::error(): raw exception messages (SQL, paths) must not reach clients.
        if ($status >= 500 && is_string($message) && function_exists('is_debug') && !is_debug()) {
            $message = __('def.internal_server_error');
        }

        /** @var FluteRequest $request */
        $request = app(FluteRequest::class);

        if ($request->expectsJson() || $request->isAjax()) {
            return json([
                'error' => $message,
            ], $status);
        }

        return response()->error(
            $status,
            is_array($message) ? implode(' ', array_filter(Arr::flatten($message), 'is_string')) : $message,
        );
    }

    public function errors(): ErrorHandler
    {
        return new ErrorHandler($this);
    }

    /**
     * @param string|null $message Error message
     * @param int $status HTTP status code
     */
    public function respondWithError(?string $message = null, int $status = 403): Response
    {
        return $this->error($message ?? '', $status);
    }

    public function success(mixed $message = null, int $status = 200): JsonResponse
    {
        return json([
            'success' => $message,
        ], $status);
    }

    public function flash(string $message, string $type = 'error'): void
    {
        flash()->add($type, $message);
    }

    public function toast(string $message, string $type = 'error'): void
    {
        toast()->$type($message)->push();
    }

    public function json(array $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status);
    }

    /**
     * @param string $key The action key.
     * @param int $maxRequest The maximum number of requests allowed.
     * @param int $perMinute The time period in minutes.
     * @param int $burstiness The maximum number of requests in a burst.
     * @throws TooManyRequestsException
     */
    protected function throttle(string $key, int $maxRequest = 5, int $perMinute = 60, int $burstiness = 5): void
    {
        throttler()->throttle(['action' => $key, request()->ip()], $maxRequest, $perMinute, $burstiness);
    }

    /**
     * @param array $requestParams Parameters to validate.
     * @param array $requiredParams List of required parameter keys.
     */
    protected function validate(
        array $requestParams,
        array $requiredParams,
        array $messages = [],
        ?string $prefix = null,
    ): FluteValidator|bool|JsonResponse {
        $validator = validator();

        $validated = $validator->validate($requestParams, $requiredParams, $messages, $prefix);

        if (!$validator->hasErrors()) {
            return true;
        }

        if (request()->expectsJson() || request()->isAjax()) {
            return $this->json($validator->getErrors()->toArray(), 422);
        }

        return $validator;
    }

    protected function htmx(): HtmxResponse
    {
        return response()->htmx();
    }

    protected function htmxRender(string $view, array $parameters = [], ?HtmxResponse $response = null): HtmxResponse
    {
        $content = render($view, $parameters)->render();

        if ($response) {
            $response->setContent($content);

            return $response;
        }

        return new HtmxResponse($content);
    }
}
