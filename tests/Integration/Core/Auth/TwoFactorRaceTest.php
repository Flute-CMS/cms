<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Auth;

use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\User;
use Flute\Core\Resilience\Locks;
use Flute\Core\Services\TwoFactorService;
use Flute\Tests\Support\IntegrationTestCase;
use OTPHP\TOTP;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class TwoFactorRaceTest extends IntegrationTestCase
{
    public function test_a_recovery_code_spent_by_one_request_is_refused_to_another_that_read_it_before(): void
    {
        $this->bootApp()->get(DatabaseConnection::class)->getOrm();
        $twoFactor = app(TwoFactorService::class);
        $user = $this->user();

        try {
            $twoFactor->enableForUser($user, TOTP::generate()->getSecret(), ['AAAA1111-BBBB2222', 'CCCC3333-DDDD4444']);
            $first = clone $user;
            $second = clone $user;

            self::assertTrue($twoFactor->verifyRecoveryCode($first, 'AAAA1111-BBBB2222'));
            self::assertFalse($twoFactor->verifyRecoveryCode($second, 'AAAA1111-BBBB2222'));
            $stored = db()->select('two_factor_recovery_codes')->from('users')->where('id', $user->id)->fetchAll();
            self::assertCount(1, json_decode((string) $stored[0]['two_factor_recovery_codes'], true));
        } finally {
            $user->delete();
        }
    }

    public function test_an_accepted_code_is_held_in_the_atomic_lock_store(): void
    {
        $this->bootApp()->get(DatabaseConnection::class)->getOrm();
        $twoFactor = app(TwoFactorService::class);
        $user = $this->user();

        try {
            $secret = TOTP::generate()->getSecret();
            $twoFactor->enableForUser($user, $secret, ['EEEE5555-FFFF6666']);
            $code = TOTP::createFromSecret($secret)->now();

            self::assertTrue($twoFactor->verifyCode($user, $code));
            self::assertNull(Locks::acquire('auth.2fa.used.' . $user->id . '.' . hash('sha256', $code), 1));
            self::assertFalse($twoFactor->verifyCode($user, $code));
        } finally {
            $user->delete();
        }
    }

    private function user(): User
    {
        $user = new User();
        $user->name = 'PHPUnit Race';
        $user->email = 'phpunit_race_' . bin2hex(random_bytes(4)) . '@example.test';
        $user->verified = true;
        $user->approved = true;
        $user->saveOrFail();

        return $user;
    }
}
