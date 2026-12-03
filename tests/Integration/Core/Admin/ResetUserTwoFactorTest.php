<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Admin;

use DateTimeImmutable;
use Flute\Admin\Packages\User\Support\UserPageActions;
use Flute\Admin\UI\Action\ActionExecutor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Api\Auth\PersonalAccessTokenService;
use Flute\Core\Api\OAuth\OAuthException;
use Flute\Core\Api\OAuth\OAuthServer;
use Flute\Core\Authorization\AdminAuthorization;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\OAuthClient;
use Flute\Core\Database\Entities\Permission;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\UserDevice;
use Flute\Core\Services\TwoFactorService;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ResetUserTwoFactorTest extends IntegrationTestCase
{
    /** @var list<int> */
    private array $users = [];

    private const REDIRECT = 'https://client.example.test/cb';

    private const VERIFIER = 'phpunit-reset-two-factor-verifier-0123456789-abcdefghij';

    /** @var list<int> */
    private array $roles = [];

    private ?string $clientId = null;

    protected function tearDown(): void
    {
        user()->clearCurrentUser();
        if ($this->clientId !== null) {
            foreach (['oauth_auth_codes', 'oauth_refresh_tokens', 'oauth_clients'] as $table) {
                db()->delete($table, ['client_id' => $this->clientId])->run();
            }
        }
        foreach (['personal_access_tokens', 'remember_tokens', 'user_devices', 'user_roles', 'audit_logs'] as $table) {
            if ($this->users !== []) {
                db()->delete($table, [
                    $table === 'audit_logs' ? 'entity_id' : 'user_id' => ['IN' => $this->users],
                ])->run();
            }
        }
        foreach ($this->users as $id) {
            db()->delete('users', ['id' => $id])->run();
        }
        foreach ($this->roles as $id) {
            db()->delete('role_permissions', ['role_id' => $id])->run();
            db()->delete('roles', ['id' => $id])->run();
        }

        parent::tearDown();
    }

    public function test_a_senior_admin_turns_off_a_lost_second_factor_and_ends_every_session(): void
    {
        $this->bootApp('/admin')->get(DatabaseConnection::class)->getOrm();
        $admin = $this->user($this->role(900_001, 'admin.users'));
        $peer = $this->user($this->role(900_001, 'admin.users'));
        $target = $this->user($this->role(900_000));
        $twoFactor = app(TwoFactorService::class);
        $twoFactor->enableForUser($target, $twoFactor->generateSecretKey(), ['AAAA-BBBB']);
        $twoFactor->enableForUser($admin, $twoFactor->generateSecretKey(), ['CCCC-DDDD']);
        $token = app(PersonalAccessTokenService::class)->issue($target, 'phone')->plainTextToken;
        $device = new UserDevice();
        $device->user = $target;
        $device->deviceDetails = 'PHPUnit';
        $device->ip = '198.51.100.7';
        $device->saveOrFail();
        [$oauth, $refresh, $pending] = $this->oauthGrants($target);

        user()->setCurrentUser($admin);
        self::assertFalse($this->reset($admin)->isOk(), 'not on oneself');
        self::assertTrue(User::findByPK($admin->id)->hasTwoFactorEnabled());
        $refused = false;
        try {
            $this->reset($peer);
        } catch (AccessDeniedHttpException) {
            $refused = true;
        }
        self::assertTrue($refused, 'a peer of the same rank is not reset');

        $result = $this->reset($target);

        self::assertTrue($result->isOk());
        $fresh = User::findByPK($target->id);
        self::assertFalse($fresh->hasTwoFactorEnabled());
        self::assertNull($fresh->two_factor_secret);
        self::assertNull($fresh->two_factor_recovery_codes);
        self::assertSame([], UserDevice::findAll(['user_id' => $target->id]), 'the signed-in device sessions end');
        self::assertNull(app(PersonalAccessTokenService::class)->resolve($token));
        self::assertTrue($this->refused(static fn() => $oauth->refreshAccessToken($refresh)), 'no refresh outlives it');
        self::assertTrue(
            $this->refused(static fn() => $oauth->exchangeAuthorizationCode($pending)),
            'nor an unspent code',
        );
        self::assertCount(1, db()
            ->select()
            ->from('audit_logs')
            ->where(['action' => 'admin.user_two_factor_reset', 'entity_id' => $target->id]));
        self::assertTrue(
            UserPageActions::register(new ActionRegistry())->get('resetUserTwoFactor')?->needsElevation(
                PageContext::permissive(),
            ),
        );
    }

    /**
     * A refresh token from an exchanged code, and a second code not exchanged yet.
     *
     * @return array{0: OAuthServer, 1: array<string, string>, 2: array<string, string>}
     */
    private function oauthGrants(User $user): array
    {
        $client = new OAuthClient();
        $client->clientId = $this->clientId = 'phpunit-' . bin2hex(random_bytes(4));
        $client->name = 'PHPUnit';
        $client->redirectUris = [self::REDIRECT];
        $client->scopes = ['openid'];
        $client->grants = ['authorization_code', 'refresh_token'];
        $client->confidential = false;
        $client->createdAt = new DateTimeImmutable();
        $client->saveOrFail();

        $server = app(OAuthServer::class);
        $challenge = rtrim(strtr(base64_encode(hash('sha256', self::VERIFIER, true)), '+/', '-_'), '=');
        $exchange = static fn(): array => [
            'code' => $server->issueCode($client, $user, self::REDIRECT, ['openid'], $challenge, 'S256'),
            'client_id' => $client->clientId,
            'code_verifier' => self::VERIFIER,
            'redirect_uri' => self::REDIRECT,
        ];
        $issued = $server->exchangeAuthorizationCode($exchange());

        return [
            $server,
            ['refresh_token' => (string) $issued['refresh_token'], 'client_id' => $client->clientId],
            $exchange(),
        ];
    }

    private function refused(callable $call): bool
    {
        try {
            $call();
        } catch (OAuthException) {
            return true;
        }

        return false;
    }

    private function reset(User $user): ActionResult
    {
        $executor = new ActionExecutor(static fn(string $class): object => new $class(), null, static fn(
            object $record,
            string $ability,
            ?string $fallback,
        ) => app(AdminAuthorization::class)->authorizeRecord($record, $ability, $fallback));

        return $executor->execute(
            UserPageActions::register(new ActionRegistry()),
            'resetUserTwoFactor',
            new PageContext(['id' => $user->id], [], static fn(): bool => true),
        );
    }

    private function role(int $priority, ?string $permission = null): Role
    {
        $role = new Role();
        $role->name = 'phpunit_2fa_' . bin2hex(random_bytes(3));
        $role->priority = $priority;
        $role->saveOrFail();
        $this->roles[] = $role->id;
        if ($permission !== null) {
            $existing = Permission::query()->where(['name' => $permission])->fetchOne();
            self::assertInstanceOf(Permission::class, $existing);
            $role->addPermission($existing);
            $role->saveOrFail();
        }

        return $role;
    }

    private function user(Role $role): User
    {
        $user = new User();
        $user->name = 'PHPUnit 2FA';
        $user->login = 'tfa' . bin2hex(random_bytes(4));
        $user->email = 'phpunit_tfa_' . bin2hex(random_bytes(4)) . '@example.test';
        $user->verified = true;
        $user->approved = true;
        $user->setPassword('Password123456!');
        $user->addRole($role);
        $user->saveOrFail();
        $this->users[] = $user->id;

        return $user;
    }
}
