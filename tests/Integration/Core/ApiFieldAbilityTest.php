<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Api\Http\Controllers\ConfigApiController;
use Flute\Core\Api\Http\Controllers\ResourceApiController;
use Flute\Core\Api\Scope\ScopeRegistry;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\User;
use Flute\Core\Http\ApiActor;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\JsonResponse;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ApiFieldAbilityTest extends IntegrationTestCase
{
    public function test_the_default_role_and_approval_are_written_over_the_api_only_by_a_boss_key(): void
    {
        $this->bootApp('/api/v1/config/auth', 'PATCH')->get(DatabaseConnection::class)->getOrm();
        $config = new ConfigApiController();
        $resources = new ResourceApiController();
        $user = new User();
        $user->name = 'PHPUnit Field';
        $user->email = 'phpunit_field_' . bin2hex(random_bytes(4)) . '@example.test';
        $user->verified = true;
        $user->approved = false;
        $user->saveOrFail();

        try {
            $admin = ['admin.system', 'admin.users'];
            $scopes = ['config.auth:write', 'users:write'];

            self::assertSame(403, $config->update($this->as($admin, $scopes, [
                'default_role' => '',
            ]), 'auth')->getStatusCode());
            $unguarded = $config->update($this->as($admin, $scopes, ['check_ip' => false]), 'auth');
            self::assertSame('insufficient_scope', $this->code($unguarded), 'a key cannot confirm a login');
            self::assertSame(
                200,
                $config
                    ->update(
                        $this->as(
                            $admin,
                            [...$scopes, ScopeRegistry::SENSITIVE_CONFIG],
                            [
                                'check_ip' => false,
                            ],
                        ),
                        'auth',
                    )
                    ->getStatusCode(),
            );
            self::assertSame(
                'validation_failed',
                $this->code($config->update(
                    $this->as($admin, [...$scopes, ScopeRegistry::SENSITIVE_CONFIG], ['two_factor.window' => 10000]),
                    'auth',
                )),
            );
            $refused = $resources->update($this->as($admin, $scopes, [
                'approved' => true,
            ]), 'users', (string) $user->id);
            self::assertSame('forbidden', $this->code($refused));
            self::assertFalse(User::findByPK($user->id)->approved);
            self::assertSame('forbidden', $this->code($resources->update($this->as($admin, $scopes, [
                'verified' => false,
            ]), 'users', (string) $user->id)));

            $rank = new Role();
            $rank->name = 'phpunit_field_' . bin2hex(random_bytes(4));
            $rank->priority = 900_001;
            $rank->saveOrFail();
            $owner = new User();
            $owner->name = 'PHPUnit Field Owner';
            $owner->email = $rank->name . '@example.test';
            $owner->addRole($rank);
            $owner->saveOrFail();
            $taken = new User();
            $taken->name = 'PHPUnit Taken';
            $taken->login = 'phpunit_taken_' . bin2hex(random_bytes(4));
            $taken->email = $taken->login . '@example.test';
            $taken->saveOrFail();
            try {
                $duplicate = $resources->update(
                    $this->as(
                        $admin,
                        $scopes,
                        [
                            'login' => $taken->login,
                        ],
                        $owner->id,
                    ),
                    'users',
                    (string) $user->id,
                );
                self::assertSame('validation_failed', $this->code($duplicate), (string) $duplicate->getContent());
            } finally {
                $taken->delete();
                $owner->delete();
                $rank->delete();
            }

            $unset = $config->update($this->as($admin, $scopes, ['validation.login.min_length' => null]), 'auth');
            self::assertSame('validation_failed', $this->code($unset), 'null must not slip past min as 0');

            $boss = $config->update(
                $this->as(['admin.boss'], [...$scopes, ScopeRegistry::SENSITIVE_CONFIG], ['default_role' => '']),
                'auth',
            );
            self::assertSame(200, $boss->getStatusCode(), (string) $boss->getContent());
        } finally {
            $user->delete();
        }
    }

    public function test_a_batch_with_one_unknown_key_writes_nothing(): void
    {
        $this->bootApp('/api/v1/config/auth', 'PATCH');
        $before = (bool) config('auth.check_ip');

        $answer = ( new ConfigApiController() )->update(
            $this->as(
                ['admin.boss'],
                ['config.auth:write', ScopeRegistry::SENSITIVE_CONFIG],
                [
                    'check_ip' => !$before,
                    'no_such_key' => 1,
                ],
            ),
            'auth',
        );

        self::assertGreaterThanOrEqual(400, $answer->getStatusCode());
        self::assertSame($before, (bool) config('auth.check_ip'));
    }

    public function test_the_steam_key_needs_the_sensitive_scope(): void
    {
        $this->bootApp('/api/v1/config/app', 'PATCH');
        $before = config('app.steam_api');

        $answer = ( new ConfigApiController() )->update(
            $this->as(['admin.system'], ['config.app:write'], ['steam_api' => 'phpunit-steam-key']),
            'app',
        );

        self::assertSame('insufficient_scope', $this->code($answer));
        self::assertSame($before, config('app.steam_api'));

        $plain = ( new ConfigApiController() )->update(
            $this->as(['admin.system'], ['config.app:write'], ['timezone' => 'Not/A_Zone']),
            'app',
        );
        self::assertSame('validation_failed', $this->code($plain), 'the same key may write a plain field');
    }

    /**
     * @param list<string> $permissions
     * @param list<string> $scopes
     * @param array<string, mixed> $body
     */
    private function as(array $permissions, array $scopes, array $body, ?int $ownerId = null): FluteRequest
    {
        $request = FluteRequest::create(
            '/api/v1',
            'PATCH',
            server: ['CONTENT_TYPE' => 'application/json'],
            content: (string) json_encode($body),
        );
        $request->attributes->set(
            ApiActor::REQUEST_ATTRIBUTE,
            new ApiActor(1, $permissions, 'PHPUnit', $scopes, $ownerId),
        );

        return $request;
    }

    private function code(JsonResponse $response): ?string
    {
        return json_decode((string) $response->getContent(), true)['errors'][0]['code'] ?? null;
    }
}
