<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Auth;

use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\UserDevice;
use Flute\Core\Exceptions\IncorrectPasswordException;
use Flute\Core\Exceptions\TooManyRequestsException;
use Flute\Core\Exceptions\UserNotFoundException;
use Flute\Core\Modules\Auth\Services\AuthenticationService;
use Flute\Core\Modules\Auth\Services\Support\PasswordGuessBudget;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class PasswordGuessAccountLimitTest extends IntegrationTestCase
{
    private const PASSWORD = 'Str0ng-pass-phrase';

    public function test_reset_requests_for_one_account_from_many_addresses_stop_at_its_budget(): void
    {
        $app = $this->bootApp('/', 'POST');
        $app->get(DatabaseConnection::class)->getOrm();
        $auth = app(AuthenticationService::class);
        $server = $app->get(FluteRequest::class)->server;
        $prefix = '10.' . random_int(0, 255) . '.' . random_int(0, 255) . '.';
        $target = 'nobody_' . bin2hex(random_bytes(4));
        $answered = 0;

        for ($i = 1; $i <= 3; $i++) {
            $server->set('REMOTE_ADDR', $prefix . $i);

            try {
                $auth->createPasswordResetToken($target);
            } catch (UserNotFoundException) {
                $answered++;
            }
        }

        self::assertSame(3, $answered);

        $server->set('REMOTE_ADDR', $prefix . '200');
        $this->expectException(TooManyRequestsException::class);
        $auth->createPasswordResetToken($target);
    }

    public function test_guesses_from_many_networks_stop_while_the_owner_still_signs_in_from_a_network_of_theirs(): void
    {
        $app = $this->bootApp('/', 'POST');
        $app->get(DatabaseConnection::class)->getOrm();
        $user = $this->user();
        $auth = app(AuthenticationService::class);
        $server = $app->get(FluteRequest::class)->server;
        $base = '10.' . random_int(0, 255) . '.';
        $home = '172.16.' . random_int(0, 255) . '.';
        $device = new UserDevice();
        $device->user = $user;
        $device->deviceDetails = 'PHPUnit';
        $device->ip = $home . '7';
        $device->save();

        try {
            for ($i = 1; $i <= 20; $i++) {
                $server->set('REMOTE_ADDR', $base . $i . '.1');
                $this->refusedAs(IncorrectPasswordException::class, fn() => $auth->verifyCredentials($this->credentials(
                    $user,
                    'wrong-guess-' . $i,
                )));
            }

            $server->set('REMOTE_ADDR', $base . '200.1');
            $this->refusedAs(TooManyRequestsException::class, fn() => $auth->verifyCredentials($this->credentials(
                $user,
                self::PASSWORD,
            )));

            $server->set('REMOTE_ADDR', $home . '42');
            self::assertSame($user->id, $auth->verifyCredentials($this->credentials($user, self::PASSWORD))->id);
        } finally {
            $device->delete();
            $user->delete();
        }
    }

    public function test_one_network_spends_only_its_own_budget(): void
    {
        $app = $this->bootApp('/', 'POST');
        $app->get(DatabaseConnection::class)->getOrm();
        $user = $this->user();
        $auth = app(AuthenticationService::class);
        $server = $app->get(FluteRequest::class)->server;
        $network = '10.' . random_int(0, 255) . '.' . random_int(0, 255) . '.';

        try {
            for ($i = 1; $i <= 10; $i++) {
                $server->set('REMOTE_ADDR', $network . $i);
                $this->refusedAs(IncorrectPasswordException::class, fn() => $auth->verifyCredentials($this->credentials(
                    $user,
                    'wrong-guess-' . $i,
                )));
            }

            $server->set('REMOTE_ADDR', $network . '200');
            $this->refusedAs(TooManyRequestsException::class, fn() => $auth->verifyCredentials($this->credentials(
                $user,
                self::PASSWORD,
            )));

            $server->set('REMOTE_ADDR', '192.168.' . random_int(0, 255) . '.9');
            self::assertSame($user->id, $auth->verifyCredentials($this->credentials($user, self::PASSWORD))->id);
        } finally {
            $user->delete();
        }
    }

    public function test_past_a_spray_on_a_shared_network_only_the_right_password_of_an_account_known_there_gets_in(): void
    {
        $app = $this->bootApp('/', 'POST');
        $app->get(DatabaseConnection::class)->getOrm();
        $user = $this->user();
        $stranger = $this->user();
        $auth = app(AuthenticationService::class);
        $server = $app->get(FluteRequest::class)->server;
        $network = '10.' . random_int(0, 255) . '.' . random_int(0, 255) . '.';
        $device = new UserDevice();
        $device->user = $user;
        $device->deviceDetails = 'PHPUnit';
        $device->ip = $network . '7';
        $device->save();

        try {
            for ($i = 1; $i <= 60; $i++) {
                $server->set('REMOTE_ADDR', $network . ( 100 + ( $i % 100 ) ));
                $this->refusedAs(UserNotFoundException::class, static fn() => $auth->verifyCredentials([
                    'login' => 'spray_' . $i . '_' . bin2hex(random_bytes(3)),
                    'password' => 'guess',
                    'remember_me' => false,
                ]));
            }

            $server->set('REMOTE_ADDR', $network . '50');
            $this->refusedAs(TooManyRequestsException::class, static fn() => $auth->verifyCredentials([
                'login' => 'spray_late_' . bin2hex(random_bytes(3)),
                'password' => 'guess',
                'remember_me' => false,
            ]));

            $server->set('REMOTE_ADDR', $network . '8');
            $this->refusedAs(TooManyRequestsException::class, fn() => $auth->verifyCredentials($this->credentials(
                $stranger,
                self::PASSWORD,
            )));
            $this->refusedAs(TooManyRequestsException::class, fn() => $auth->verifyCredentials($this->credentials(
                $user,
                'wrong-guess',
            )));
            self::assertSame($user->id, $auth->verifyCredentials($this->credentials($user, self::PASSWORD))->id);
        } finally {
            $device->delete();
            $user->delete();
            $stranger->delete();
        }
    }

    public function test_a_mapped_ipv4_address_is_its_own_network(): void
    {
        self::assertSame(PasswordGuessBudget::network('10.1.2.3'), PasswordGuessBudget::network('::ffff:10.1.2.3'));
        self::assertNotSame(
            PasswordGuessBudget::network('::ffff:10.1.2.3'),
            PasswordGuessBudget::network('::ffff:10.1.3.3'),
        );
    }

    private function user(): User
    {
        $user = new User();
        $user->name = 'PHPUnit Guess';
        $user->login = 'guess' . bin2hex(random_bytes(4));
        $user->email = $user->login . '@example.test';
        $user->verified = true;
        $user->approved = true;
        $user->setPassword(self::PASSWORD);
        $user->save();

        return $user;
    }

    /** @return array<string, mixed> */
    private function credentials(User $user, string $password): array
    {
        return ['login' => $user->login, 'password' => $password, 'remember_me' => false];
    }

    /** @param class-string<\Throwable> $expected */
    private function refusedAs(string $expected, callable $attempt): void
    {
        try {
            $attempt();
            self::fail('expected ' . $expected);
        } catch (\Throwable $e) {
            self::assertInstanceOf($expected, $e);
        }
    }
}
