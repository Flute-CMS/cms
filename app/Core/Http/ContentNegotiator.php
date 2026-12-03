<?php

declare(strict_types = 1);

namespace Flute\Core\Http;

use Flute\Core\Enums\BootContext;
use Flute\Core\Support\FluteRequest;
use Symfony\Component\HttpFoundation\Response;

final class ContentNegotiator
{
    public function __construct(
        private readonly FluteRequest $request,
    ) {
    }

    public function wantsJson(): bool
    {
        if ($this->request->expectsJson() || $this->request->isAjax()) {
            return true;
        }

        $accept = (string) $this->request->headers->get('Accept', '');
        if (str_contains($accept, 'application/json') && !str_contains($accept, 'text/html')) {
            return true;
        }

        return str_starts_with($this->request->getPathInfo(), BootContext::Api->pathPrefix() . '/');
    }

    public function wantsHtmxFragment(): bool
    {
        return $this->request->htmx()->isHtmxRequest() && !$this->wantsJson();
    }

    /**
     * @param array<string, mixed>|string $message
     */
    public function error(array|string $message, int $status, bool $reportHttpFailure = true): Response
    {
        if ($this->wantsJson()) {
            return json([
                'data' => null,
                'meta' => null,
                'error' => is_array($message)
                    ? $message
                    : [
                        'code' => (string) $status,
                        'message' => $message,
                        'details' => null,
                    ],
            ], $status);
        }

        return response()->error(
            $status,
            is_string($message) ? $message : $message['message'] ?? 'Error',
            $reportHttpFailure,
        );
    }
}
