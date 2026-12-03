<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\ApiKey;
use Flute\Core\Database\Entities\Permission;
use Flute\Core\Http\ApiActor;
use Flute\Core\Router\Middlewares\TokenMiddleware;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Response;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class TokenMiddlewareApiActorIntegrationTest extends IntegrationTestCase
{
    public function test_default_flag_uses_api_actor_and_skips_synthetic_user(): void
    {
        $app = $this->bootApp();
        $app->get(DatabaseConnection::class)->getOrm();

        // No config()->set() here: assert the shipped default (api_synthetic_user => false
        // in config/app.php). ApiActor must be the identity; no synthetic User installed.
        [$plainToken, $apiKey, $permission] = $this->createApiKeyWithPermission();

        try {
            $request = $this->makeBearerRequest($plainToken);
            $response = ( new TokenMiddleware() )->handle($request, static fn(): Response => new Response('ok'));

            self::assertSame('ok', $response->getContent());

            $actor = $request->attributes->get(ApiActor::REQUEST_ATTRIBUTE);

            self::assertInstanceOf(ApiActor::class, $actor);
            self::assertSame($apiKey->id, $actor->keyId);
            self::assertSame($apiKey->name, $actor->name);
            self::assertSame([$permission->name], $actor->permissions);
            self::assertTrue($actor->hasPermission($permission->name));
            self::assertSame(424_242, $actor->ownerId);

            $currentUser = user()->getCurrentUser();

            self::assertTrue(
                $currentUser === null || $currentUser->id !== PHP_INT_MIN,
                'Synthetic API user must NOT be installed by default (api_synthetic_user defaults to false).',
            );
        } finally {
            $this->cleanup($apiKey, $permission);
        }
    }

    public function test_a_config_saved_before_the_switch_existed_installs_no_synthetic_user(): void
    {
        $app = $this->bootApp();
        $app->get(DatabaseConnection::class)->getOrm();
        $settings = (array) config('app');
        unset($settings['api_synthetic_user']);
        config()->set('app', $settings);
        [$plainToken, $apiKey, $permission] = $this->createApiKeyWithPermission();

        try {
            ( new TokenMiddleware() )->handle(
                $this->makeBearerRequest($plainToken),
                static fn(): Response => new Response('ok'),
            );

            self::assertNotSame(PHP_INT_MIN, user()->getCurrentUser()?->id);
        } finally {
            $this->cleanup($apiKey, $permission);
        }
    }

    public function test_legacy_escape_hatch_reinstalls_synthetic_user_when_flag_enabled(): void
    {
        $app = $this->bootApp();
        $app->get(DatabaseConnection::class)->getOrm();

        // Back-compat: ops can re-enable the deprecated synthetic User(id=PHP_INT_MIN)
        // by flipping the config flag, in case a third-party route still relies on user().
        config()->set('app.api_synthetic_user', true);

        [$plainToken, $apiKey, $permission] = $this->createApiKeyWithPermission();

        try {
            $request = $this->makeBearerRequest($plainToken);
            $response = ( new TokenMiddleware() )->handle($request, static fn(): Response => new Response('ok'));

            self::assertSame('ok', $response->getContent());

            $actor = $request->attributes->get(ApiActor::REQUEST_ATTRIBUTE);
            self::assertInstanceOf(ApiActor::class, $actor);

            $currentUser = user()->getCurrentUser();

            self::assertNotNull($currentUser);
            self::assertSame(PHP_INT_MIN, $currentUser->id);
            self::assertTrue($currentUser->hasPermission($permission->name));
        } finally {
            $this->cleanup($apiKey, $permission);
        }
    }

    public function test_disabled_flag_skips_synthetic_user_but_keeps_api_actor(): void
    {
        $app = $this->bootApp();
        $app->get(DatabaseConnection::class)->getOrm();

        config()->set('app.api_synthetic_user', false);

        [$plainToken, $apiKey, $permission] = $this->createApiKeyWithPermission();

        try {
            $request = $this->makeBearerRequest($plainToken);
            $response = ( new TokenMiddleware() )->handle($request, static fn(): Response => new Response('ok'));

            self::assertSame('ok', $response->getContent());

            $actor = $request->attributes->get(ApiActor::REQUEST_ATTRIBUTE);

            self::assertInstanceOf(ApiActor::class, $actor);
            self::assertSame($apiKey->id, $actor->keyId);
            self::assertSame([$permission->name], $actor->permissions);

            $currentUser = user()->getCurrentUser();

            self::assertTrue(
                $currentUser === null || $currentUser->id !== PHP_INT_MIN,
                'Synthetic API user must not be installed when app.api_synthetic_user=false.',
            );
        } finally {
            $this->cleanup($apiKey, $permission);
        }
    }

    /**
     * @return array{0: string, 1: ApiKey, 2: Permission}
     */
    private function createApiKeyWithPermission(): array
    {
        $suffix = bin2hex(random_bytes(6));

        $permission = new Permission();
        $permission->name = 'phpunit.api.actor.' . $suffix;
        $permission->desc = 'PHPUnit ApiActor permission';
        $permission->saveOrFail();

        $plainToken = 'phpunit-actor-token-' . bin2hex(random_bytes(16));

        $apiKey = new ApiKey();
        $apiKey->key = ApiKey::hashPlainKey($plainToken);
        $apiKey->name = 'PHPUnit ApiActor Key ' . $suffix;
        $apiKey->addPermission($permission);
        $apiKey->ownerId = 424_242;
        $apiKey->saveOrFail();

        return [$plainToken, $apiKey, $permission];
    }

    private function makeBearerRequest(string $plainToken): \Flute\Core\Support\FluteRequest
    {
        return new \Flute\Core\Support\FluteRequest(
            [],
            [],
            [],
            [],
            [],
            [
                'HTTP_AUTHORIZATION' => 'Bearer ' . $plainToken,
            ],
        );
    }

    private function cleanup(ApiKey $apiKey, Permission $permission): void
    {
        $storedKey = ApiKey::query()->where(['name' => $apiKey->name])->fetchOne();
        if ($storedKey instanceof ApiKey) {
            $storedKey->permissions = [];
            $storedKey->saveOrFail();
            $storedKey->deleteOrFail();
        }

        $storedPermission = Permission::query()->where(['name' => $permission->name])->fetchOne();
        if ($storedPermission instanceof Permission) {
            $storedPermission->deleteOrFail();
        }
    }
}
