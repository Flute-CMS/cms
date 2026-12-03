<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Http;

use Flute\Core\Database\Entities\ApiKey;
use Flute\Core\Database\Entities\Permission;
use Flute\Core\Http\ApiActor;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\FluteTestCase;
use Flute\Tests\Unit\Core\Http\Fixtures\ActorRecordingTokenMiddleware;
use Symfony\Component\HttpFoundation\Response;

final class TokenMiddlewareApiActorTest extends FluteTestCase
{
    public function test_valid_token_stores_api_actor_with_key_permissions(): void
    {
        $middleware = new ActorRecordingTokenMiddleware($this->makeApiKey(), syntheticEnabled: true);
        $request = $this->makeBearerRequest();

        $response = $middleware->handle($request, static fn(): Response => new Response('next'));

        self::assertSame('next', $response->getContent());

        $actor = $request->attributes->get(ApiActor::REQUEST_ATTRIBUTE);

        self::assertInstanceOf(ApiActor::class, $actor);
        self::assertSame(42, $actor->keyId);
        self::assertSame('PHPUnit Key', $actor->name);
        self::assertSame(['admin.pages', 'admin.users'], $actor->permissions);
    }

    public function test_synthetic_user_path_runs_when_flag_enabled(): void
    {
        $middleware = new ActorRecordingTokenMiddleware($this->makeApiKey(), syntheticEnabled: true);

        $middleware->handle($this->makeBearerRequest(), static fn(): Response => new Response('next'));

        self::assertTrue($middleware->syntheticInstalled);
    }

    public function test_synthetic_user_path_is_skipped_when_flag_disabled_but_actor_is_present(): void
    {
        $middleware = new ActorRecordingTokenMiddleware($this->makeApiKey(), syntheticEnabled: false);
        $request = $this->makeBearerRequest();

        $response = $middleware->handle($request, static fn(): Response => new Response('next'));

        self::assertSame('next', $response->getContent());
        self::assertFalse($middleware->syntheticInstalled);
        self::assertInstanceOf(ApiActor::class, $request->attributes->get(ApiActor::REQUEST_ATTRIBUTE));
    }

    public function test_unknown_token_is_rejected_without_actor_or_synthetic_user(): void
    {
        $middleware = new ActorRecordingTokenMiddleware(null, syntheticEnabled: true);
        $request = $this->makeBearerRequest();

        $response = $middleware->handle($request, static fn(): Response => new Response('next'));

        // 401, not 400: the request is well-formed, the credential is not valid.
        self::assertSame(401, $response->getStatusCode());
        self::assertFalse($middleware->syntheticInstalled);
        self::assertFalse($request->attributes->has(ApiActor::REQUEST_ATTRIBUTE));

        $payload = json_decode((string) $response->getContent(), true);

        self::assertIsArray($payload);
        self::assertArrayHasKey(
            'errors',
            $payload,
            'refusal must use the API envelope, not the legacy {"error": …} shape',
        );
        self::assertSame('invalid_token', $payload['errors'][0]['code'] ?? null);
    }

    private function makeApiKey(): ApiKey
    {
        $pages = new Permission();
        $pages->name = 'admin.pages';

        $users = new Permission();
        $users->name = 'admin.users';

        $apiKey = new ApiKey();
        $apiKey->id = 42;
        $apiKey->name = 'PHPUnit Key';
        $apiKey->permissions = [$pages, $users];

        return $apiKey;
    }

    private function makeBearerRequest(): FluteRequest
    {
        return new FluteRequest([], [], [], [], [], ['HTTP_AUTHORIZATION' => 'Bearer phpunit-token']);
    }
}
