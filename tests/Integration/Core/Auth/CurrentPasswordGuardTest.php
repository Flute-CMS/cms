<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Auth;

use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\UserDevice;
use Flute\Core\Exceptions\TooManyRequestsException;
use Flute\Core\Modules\Auth\Services\Support\CurrentPasswordGuard;
use Flute\Core\Services\ThrottlerService;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class CurrentPasswordGuardTest extends IntegrationTestCase
{
    private const PASSWORD = 'Str0ng-pass-phrase';

    private int $now = 1_000_000;

    public function test_a_stolen_session_gets_ten_guesses_per_quarter_hour_and_the_owner_keeps_theirs(): void
    {
        $user = $this->user();
        $home = '172.16.' . random_int(0, 255) . '.';
        $device = $this->device($user, $home . '7');
        $guard = $this->guard();
        $thief = CurrentPasswordGuard::sessionSource('thief-' . bin2hex(random_bytes(4)));
        $owner = CurrentPasswordGuard::sessionSource('owner-' . bin2hex(random_bytes(4)));

        try {
            for ($i = 1; $i <= 10; $i++) {
                self::assertFalse($guard->verify($user->id, $user->password, 'guess-' . $i, $thief, $home . '9'));
            }

            $this->refused(static fn() => $guard->verify(
                $user->id,
                $user->password,
                self::PASSWORD,
                $thief,
                $home . '9',
            ));
            self::assertTrue($guard->verify($user->id, $user->password, self::PASSWORD, $owner, $home . '42'));

            for ($i = 0; $i < 8; $i++) {
                $this->now += 10;
                $this->refused(static fn() => $guard->verify($user->id, $user->password, 'again', $thief, $home . '9'));
            }

            $this->now += 10;
            self::assertTrue($guard->verify($user->id, $user->password, self::PASSWORD, $thief, $home . '9'));
        } finally {
            $device->delete();
            $user->delete();
        }
    }

    public function test_guesses_from_networks_the_account_never_used_share_one_budget(): void
    {
        $user = $this->user();
        $home = '172.17.' . random_int(0, 255) . '.';
        $device = $this->device($user, $home . '7');
        $guard = $this->guard();
        $base = '10.' . random_int(0, 255) . '.';

        try {
            for ($i = 1; $i <= 20; $i++) {
                $source = CurrentPasswordGuard::sessionSource(bin2hex(random_bytes(6)));
                self::assertFalse($guard->verify($user->id, $user->password, 'guess', $source, $base . $i . '.1'));
            }

            $fresh = CurrentPasswordGuard::sessionSource(bin2hex(random_bytes(6)));
            $this->refused(static fn() => $guard->verify(
                $user->id,
                $user->password,
                self::PASSWORD,
                $fresh,
                $base . '200.1',
            ));
            self::assertTrue($guard->verify($user->id, $user->password, self::PASSWORD, $fresh, $home . '42'));
        } finally {
            $device->delete();
            $user->delete();
        }
    }

    private function guard(): CurrentPasswordGuard
    {
        return new CurrentPasswordGuard(new ThrottlerService(true, null, null, fn(): int => $this->now));
    }

    private function user(): User
    {
        $this->bootApp('/', 'POST')->get(DatabaseConnection::class)->getOrm();

        $user = new User();
        $user->name = 'PHPUnit Current Password';
        $user->login = 'cpg' . bin2hex(random_bytes(4));
        $user->email = $user->login . '@example.test';
        $user->verified = true;
        $user->approved = true;
        $user->setPassword(self::PASSWORD);
        $user->save();

        return $user;
    }

    private function device(User $user, string $ip): UserDevice
    {
        $device = new UserDevice();
        $device->user = $user;
        $device->deviceDetails = 'PHPUnit';
        $device->ip = $ip;
        $device->save();

        return $device;
    }

    private function refused(callable $attempt): void
    {
        try {
            $attempt();
            self::fail('expected the budget to be spent');
        } catch (TooManyRequestsException) {
            $this->addToAssertionCount(1);
        }
    }
}
