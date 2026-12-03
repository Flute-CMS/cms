<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Ai\Capabilities\CapabilityRegistry;
use Flute\Core\Api\Http\Controllers\ActionApiController;
use Flute\Core\Api\Scope\ScopeRegistry;
use Flute\Core\Http\ApiActor;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Integration\Core\Fixtures\ApiActionCapability;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** `POST /api/v1/actions/{capability}/{method}`: scope by writing, the key's permissions, approval needs a key of repeat. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ApiActionRouteTest extends IntegrationTestCase
{
    public function test_a_capability_method_is_called_within_its_scope_and_permission(): void
    {
        $this->bootApp();
        app(CapabilityRegistry::class)->register(new ApiActionCapability());

        $scopes = array_column(app(ScopeRegistry::class)->all(), 'scope');
        self::assertContains('actions.zzapi:read', $scopes);
        self::assertContains('actions.zzapi:write', $scopes);

        self::assertSame(403, $this->call('echo', ['text' => 'hi'], [], ['admin.zzapi.view'])['status']);
        $read = $this->call('echo', ['text' => 'hi'], ['actions.zzapi:read'], ['admin.zzapi.view']);
        self::assertSame(200, $read['status']);
        self::assertSame('hi', $read['body']['data']['text']);
        self::assertFalse($read['body']['meta']['writes']);

        self::assertSame(403, $this->call('note', ['text' => 'x'], ['actions.zzapi:read'], ['admin.zzapi'])['status']);
        self::assertSame(
            403,
            $this->call('note', ['text' => 'x'], ['actions.zzapi:write'], ['admin.zzapi.view'])['status'],
        );
        self::assertSame(200, $this->call('note', ['text' => 'x'], ['actions.zzapi:write'], ['admin.zzapi'])['status']);
        self::assertSame(['x'], ApiActionCapability::$written);

        self::assertSame(422, $this->call('wipe', [], ['actions.zzapi:write'], ['admin.zzapi'])['status']);
        self::assertSame(['x'], ApiActionCapability::$written);
        self::assertSame(200, $this->call('wipe', [], ['actions.zzapi:write'], ['admin.zzapi'], 'key-1')['status']);
        self::assertSame([], ApiActionCapability::$written);

        self::assertSame(404, $this->call('nope', [], ['actions.zzapi:write'], ['admin.zzapi'])['status']);
        self::assertSame(422, $this->call('echo', [], ['actions.zzapi:read'], ['admin.zzapi.view'])['status']);

        $wrong = $this->call('echo', ['text' => ['x']], ['actions.zzapi:read'], ['admin.zzapi.view']);
        self::assertSame(422, $wrong['status']);
        self::assertSame(['text' => ['Invalid type.']], $wrong['body']['errors'][0]['details']['errors'] ?? null);
        self::assertStringNotContainsString('ApiActionCapability', (string) json_encode($wrong['body']));
    }

    /**
     * @param list<string> $scopes
     * @param list<string> $permissions
     * @return array{status: int, body: array<string, mixed>}
     */
    private function call(string $method, array $args, array $scopes, array $permissions, ?string $key = null): array
    {
        $request = FluteRequest::create(
            "/api/v1/actions/zzapi/{$method}",
            'POST',
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json'],
            (string) json_encode(['args' => $args]),
        );
        if ($key !== null) {
            $request->headers->set('Idempotency-Key', $key);
        }
        $request->attributes->set(
            ApiActor::REQUEST_ATTRIBUTE,
            new ApiActor(keyId: 1, permissions: $permissions, name: 'test', scopes: $scopes),
        );
        $response = ( new ActionApiController() )->call($request, 'zzapi', $method);

        return [
            'status' => $response->getStatusCode(),
            'body' => (array) json_decode((string) $response->getContent(), true),
        ];
    }
}
