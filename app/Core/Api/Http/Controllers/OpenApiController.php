<?php

declare(strict_types = 1);

namespace Flute\Core\Api\Http\Controllers;

use Flute\Core\Api\OpenApi\OpenApiGenerator;
use Flute\Core\Database\Entities\ApiKey;
use Flute\Core\Router\Annotations\Route;
use Flute\Core\Support\FluteRequest;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Serves the API contract, generated from the live registry so it matches the running surface.
 *
 * Visibility is gated (config `api.openapi`): the document is NOT anonymous by
 * default. Without `public => true` a caller must present a valid API key and
 * only sees the resources that key may read — the same least-privilege view the
 * discovery endpoint gives. Operators opt into a fully open spec explicitly.
 */
final class OpenApiController
{
    #[Route(uri: '/api/v1/openapi.json', methods: ['GET'], name: 'api.v1.openapi', middleware: ['throttle:ip,60,60'])]
    public function spec(FluteRequest $request): Response
    {
        if (!$this->enabled()) {
            return $this->deny(404, 'not_found', 'The API reference is disabled.');
        }

        if ($this->isPublic()) {
            return $this->specResponse(null);
        }

        $scopes = $this->keyScopes($request);
        if ($scopes === null) {
            return $this->deny(401, 'unauthorized', 'A valid API key is required to read the spec.');
        }

        return $this->specResponse($scopes);
    }

    #[Route(uri: '/api/v1/docs', methods: ['GET'], name: 'api.v1.docs', middleware: ['throttle:ip,60,60'])]
    public function docs(FluteRequest $request): Response
    {
        if (!$this->enabled()) {
            return new Response('Not found', 404);
        }

        // The viewer fetches openapi.json with the browser's own (cookie-less,
        // header-less) request, so it only works when the spec is public. In
        // keyed mode point tooling (Postman, codegen) at openapi.json with a
        // Bearer key instead.
        if (!$this->isPublic()) {
            return $this->deny(
                401,
                'unauthorized',
                'The interactive docs are disabled. Set api.openapi.public=true, or fetch /api/v1/openapi.json with a Bearer API key.',
            );
        }

        return $this->docsResponse();
    }

    /** @param list<string>|null $scopes */
    private function specResponse(?array $scopes): JsonResponse
    {
        $spec = app(OpenApiGenerator::class)->generate($scopes);

        $response = new JsonResponse($spec);
        $response->headers->set('Cache-Control', $scopes === null ? 'public, max-age=300' : 'private, no-store');

        return $response;
    }

    /**
     * Resolve the request's Bearer token to the granting key's scopes, or null
     * when absent/invalid. Legacy keys with no scope list resolve to an empty
     * list — a valid key, but one that sees no entity resources.
     *
     * @return list<string>|null
     */
    private function keyScopes(FluteRequest $request): ?array
    {
        $token = $request->getAuthorizationBearerToken();
        if (!$token) {
            return null;
        }

        $key = ApiKey::findByPlainKey($token, true);
        if (!$key instanceof ApiKey) {
            return null;
        }

        $key->updateLastUsed();

        return $key->scopeList();
    }

    private function enabled(): bool
    {
        return (bool) config('api.openapi.enabled', true);
    }

    private function isPublic(): bool
    {
        return (bool) config('api.openapi.public', false);
    }

    private function deny(int $status, string $code, string $message): JsonResponse
    {
        return new JsonResponse([
            'data' => null,
            'meta' => [],
            'errors' => [['code' => $code, 'message' => $message, 'details' => []]],
        ], $status);
    }

    private function docsResponse(): Response
    {
        $specUrl = url('/api/v1/openapi.json')->get();
        $specUrlJs = json_encode(
            $specUrl,
            JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP,
        );

        $html = (string) view('flute::pages.api-docs', [
            'title' => (string) config('app.name', 'Flute') . ' API',
            'specUrlJs' => $specUrlJs,
        ]);

        $response = new Response($html);
        $response->headers->set('Content-Type', 'text/html; charset=UTF-8');
        $response->headers->set('Cache-Control', 'public, max-age=300');

        return $response;
    }
}
