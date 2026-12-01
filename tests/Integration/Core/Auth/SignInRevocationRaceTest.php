<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Auth;

use DateTimeImmutable;
use Flute\Core\Api\Auth\PersonalAccessTokenService;
use Flute\Core\Api\OAuth\OAuthException;
use Flute\Core\Api\OAuth\OAuthServer;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\OAuthClient;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\UserDevice;
use Flute\Core\Exceptions\AccessChangedException;
use Flute\Core\Modules\Auth\Services\AccessVersion;
use Flute\Tests\Support\IntegrationTestCase;
use PDO;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Psr\Log\AbstractLogger;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerInterface;
use ReflectionProperty;
use Stringable;

/**
 * An exchange that already spent its refresh token or code, overtaken by a complete revocation of the account,
 * must not store the new pair afterwards.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class SignInRevocationRaceTest extends IntegrationTestCase
{
    private const REDIRECT = 'https://app.example.test/cb';

    private const VERIFIER = 'verifier-verifier-verifier-verifier-verifier-x';

    private ?User $user = null;

    private ?OAuthClient $client = null;

    public function test_a_refresh_overtaken_by_a_revocation_after_spending_its_token_stores_nothing(): void
    {
        $server = $this->server();

        try {
            $issued = $server->exchangeAuthorizationCode($this->codeParams($server));
            self::assertSame(1, $this->credentials()['refresh']);

            $refused = $this->runAfter('oauth_refresh_tokens', fn() => $server->refreshAccessToken([
                'refresh_token' => $issued['refresh_token'],
                'client_id' => $this->client?->clientId,
            ]));

            self::assertTrue($refused);
            self::assertSame(['access' => 0, 'refresh' => 0], $this->credentials());
        } finally {
            $this->cleanup();
        }
    }

    public function test_a_code_exchange_overtaken_by_a_revocation_after_spending_its_code_stores_nothing(): void
    {
        $server = $this->server();

        try {
            $params = $this->codeParams($server);
            $refused = $this->runAfter('oauth_auth_codes', static fn() => $server->exchangeAuthorizationCode($params));

            self::assertTrue($refused);
            self::assertSame(['access' => 0, 'refresh' => 0], $this->credentials());
        } finally {
            $this->cleanup();
        }
    }

    public function test_a_token_for_an_account_loaded_before_a_revocation_is_refused(): void
    {
        $this->server();
        $tokens = app(PersonalAccessTokenService::class);

        try {
            // Another request's revocation: the entity here keeps the version it was loaded with.
            AccessVersion::bump($this->user()->id);

            $refused = false;
            try {
                $tokens->issue($this->user(), 'phpunit');
            } catch (AccessChangedException) {
                $refused = true;
            }
            self::assertTrue($refused);
            self::assertSame(0, $this->credentials()['access']);

            // The request that revoked goes on with the new version.
            auth()->revokeSignIns($this->user());
            self::assertSame(2, $this->user()->accessVersion);
            $tokens->issue($this->user(), 'phpunit');
            self::assertSame(1, $this->credentials()['access']);

            // Saving the account never sends the column back, even after another request moved it again.
            AccessVersion::bump($this->user()->id);
            $this->user()->name = 'PHPUnit Revocation Race 2';
            $this->user()->saveOrFail();
            self::assertSame(3, $this->storedVersion());

            // A fresh load reads the column.
            orm()->getHeap()->clean();
            $fresh = User::findByPK($this->user()->id);
            self::assertInstanceOf(User::class, $fresh);
            self::assertSame(3, $fresh->accessVersion);
            $tokens->issue($fresh, 'phpunit');
            self::assertSame(2, $this->credentials()['access']);
        } finally {
            $this->cleanup();
        }
    }

    public function test_the_second_of_two_password_changes_that_checked_the_same_state_is_refused(): void
    {
        $this->server();

        try {
            $first = clone $this->user();
            $second = clone $this->user();

            AccessVersion::claim($first, static fn() => null);

            $this->expectException(AccessChangedException::class);
            AccessVersion::claim($second, static fn() => self::fail('the second change writes nothing'));
        } finally {
            $this->cleanup();
        }
    }

    public function test_a_revocation_ends_a_session_another_request_touched_while_it_ran(): void
    {
        $this->server();
        $device = new UserDevice();
        $device->user = $this->user();
        $device->deviceDetails = 'phpunit';
        $device->ip = '203.0.113.9';
        $device->saveOrFail();

        $driver = db()->getDriver();
        self::assertInstanceOf(LoggerAwareInterface::class, $driver);
        $property = new ReflectionProperty($driver, 'logger');
        /** @var LoggerInterface|null $previous */
        $previous = $property->getValue($driver);
        $other = new PDO(
            sprintf(
                'mysql:host=%s;port=%d;dbname=%s',
                (string) getenv('DB_HOST'),
                (int) getenv('DB_PORT'),
                (string) db()->query('SELECT DATABASE()')->fetchColumn(),
            ),
            (string) getenv('DB_USERNAME'),
            (string) getenv('DB_PASSWORD'),
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );
        $table = '`' . db()->getPrefix() . 'user_devices`';
        $touch = static fn() => self::assertSame(
            1,
            $other->exec("UPDATE {$table} SET last_used_at = NOW() - INTERVAL 1 MINUTE WHERE id = " . $device->id),
        );

        $driver->setLogger(new class($touch) extends AbstractLogger {
            private bool $fired = false;

            public function __construct(
                private readonly \Closure $touch,
            ) {
            }

            public function log($level, string|Stringable $message, array $context = []): void
            {
                if (
                    !$this->fired
                    && str_starts_with((string) $message, 'SELECT')
                    && str_contains((string) $message, 'user_devices')
                ) {
                    $this->fired = true;
                    ( $this->touch )();
                }
            }
        });

        try {
            auth()->revokeSignIns($this->user());
            self::assertSame(1, $this->storedVersion());
            self::assertSame(
                0,
                (int) db()->select()->from('user_devices')->where('user_id', $this->user()->id)->count(),
            );
        } finally {
            $property->setValue($driver, $previous);
            db()->delete('user_devices', ['user_id' => $this->user()->id])->run();
            $this->cleanup();
        }
    }

    /**
     * Runs $exchange; the first DELETE on $table it sends is followed, before the exchange goes on, by a complete
     * revocation of the account. True when the exchange was refused.
     */
    private function runAfter(string $table, callable $exchange): bool
    {
        $driver = db()->getDriver();
        self::assertInstanceOf(LoggerAwareInterface::class, $driver);
        $property = new ReflectionProperty($driver, 'logger');
        /** @var LoggerInterface|null $previous */
        $previous = $property->getValue($driver);
        $user = $this->user();

        // A copy stands for the other request's own load of the account: the exchange keeps the one it checked.
        $other = clone $user;
        $hook = new class($table, static fn() => auth()->revokeSignIns($other)) extends AbstractLogger {
            private bool $fired = false;

            /** @param \Closure(): mixed $revoke */
            public function __construct(
                private readonly string $table,
                private readonly \Closure $revoke,
            ) {
            }

            public function log($level, string|Stringable $message, array $context = []): void
            {
                $sql = (string) $message;
                if ($this->fired || !str_starts_with($sql, 'DELETE FROM') || !str_contains($sql, $this->table)) {
                    return;
                }
                $this->fired = true;
                ( $this->revoke )();
            }
        };

        $driver->setLogger($hook);

        try {
            $exchange();
        } catch (OAuthException) {
            return true;
        } finally {
            $property->setValue($driver, $previous);
        }

        return false;
    }

    private function storedVersion(): int
    {
        return (int) db()
            ->select('access_version')
            ->from('users')
            ->where('id', $this->user()->id)
            ->run()
            ->fetchColumn();
    }

    /** @return array{access: int, refresh: int} */
    private function credentials(): array
    {
        $count = fn(string $table): int => (int) db()
            ->select()
            ->from($table)
            ->where('user_id', $this->user()->id)
            ->count();

        return ['access' => $count('personal_access_tokens'), 'refresh' => $count('oauth_refresh_tokens')];
    }

    /** @return array<string, mixed> */
    private function codeParams(OAuthServer $server): array
    {
        $client = $this->client;
        self::assertInstanceOf(OAuthClient::class, $client);

        return [
            'code' => $server->issueCode(
                $client,
                $this->user(),
                self::REDIRECT,
                ['openid'],
                rtrim(strtr(base64_encode(hash('sha256', self::VERIFIER, true)), '+/', '-_'), '='),
                'S256',
            ),
            'client_id' => $client->clientId,
            'code_verifier' => self::VERIFIER,
            'redirect_uri' => self::REDIRECT,
        ];
    }

    private function server(): OAuthServer
    {
        $this->bootApp('/api/v1/auth/me')->get(DatabaseConnection::class)->getOrm();

        $user = new User();
        $user->name = 'PHPUnit Revocation Race';
        $user->email = 'phpunit_revoke_race_' . bin2hex(random_bytes(6)) . '@example.test';
        $user->verified = true;
        $user->approved = true;
        $user->setPassword('Str0ng-pass-phrase');
        $user->saveOrFail();
        $this->user = $user;

        $client = new OAuthClient();
        $client->clientId = 'phpunit-' . bin2hex(random_bytes(4));
        $client->name = 'PHPUnit';
        $client->redirectUris = [self::REDIRECT];
        $client->scopes = ['openid'];
        $client->grants = ['authorization_code', 'refresh_token'];
        $client->confidential = false;
        $client->createdAt = new DateTimeImmutable();
        $client->saveOrFail();
        $this->client = $client;

        return app(OAuthServer::class);
    }

    private function user(): User
    {
        self::assertInstanceOf(User::class, $this->user);

        return $this->user;
    }

    private function cleanup(): void
    {
        if ($this->client !== null) {
            db()->delete('oauth_auth_codes', ['client_id' => $this->client->clientId])->run();
            db()->delete('oauth_refresh_tokens', ['client_id' => $this->client->clientId])->run();
            db()->delete('oauth_clients', ['client_id' => $this->client->clientId])->run();
        }
        if ($this->user !== null) {
            db()->delete('personal_access_tokens', ['user_id' => $this->user->id])->run();
            db()->delete('users', ['id' => $this->user->id])->run();
        }
    }
}
