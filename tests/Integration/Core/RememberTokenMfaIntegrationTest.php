<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\RememberToken;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\UserDevice;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class RememberTokenMfaIntegrationTest extends IntegrationTestCase
{
    public function test_remember_token_mfa_flag_is_real_database_state(): void
    {
        $app = $this->bootApp();
        $app->get(DatabaseConnection::class)->getOrm();
        $app->get(DatabaseConnection::class)->runMigrations();

        $plainTokenWithoutMfa = 'phpunit_without_mfa_' . bin2hex(random_bytes(8));
        $plainTokenWithMfa = 'phpunit_with_mfa_' . bin2hex(random_bytes(8));
        $tokenWithoutMfa = hash('sha256', $plainTokenWithoutMfa);
        $tokenWithMfa = hash('sha256', $plainTokenWithMfa);
        $email = 'phpunit_mfa_' . bin2hex(random_bytes(8)) . '@example.test';
        $ip = '127.0.0.42';

        $this->deleteRememberToken($tokenWithoutMfa);
        $this->deleteRememberToken($tokenWithMfa);
        $this->deleteUserByEmail($email);

        try {
            $user = new User();
            $user->name = 'PHPUnit MFA';
            $user->email = $email;
            $user->verified = true;
            $user->approved = true;
            $user->save();

            $device = new UserDevice();
            $device->user = $user;
            $device->deviceDetails = 'phpunit-device';
            $device->ip = $ip;
            $device->save();

            $withoutMfa = new RememberToken();
            $withoutMfa->user = $user;
            $withoutMfa->userDevice = $device;
            $withoutMfa->token = $tokenWithoutMfa;
            $withoutMfa->lastUsedAt = new \DateTimeImmutable();
            $withoutMfa->save();

            $withMfa = new RememberToken();
            $withMfa->user = $user;
            $withMfa->userDevice = $device;
            $withMfa->token = $tokenWithMfa;
            $withMfa->mfa_passed = true;
            $withMfa->lastUsedAt = new \DateTimeImmutable();
            $withMfa->save();

            $storedWithoutMfa = RememberToken::query()->where('token', $tokenWithoutMfa)->fetchOne();
            $storedWithMfa = RememberToken::query()->where('token', $tokenWithMfa)->fetchOne();

            self::assertInstanceOf(RememberToken::class, $storedWithoutMfa);
            self::assertInstanceOf(RememberToken::class, $storedWithMfa);
            self::assertFalse($storedWithoutMfa->mfa_passed);
            self::assertTrue($storedWithMfa->mfa_passed);
        } finally {
            $this->deleteRememberToken($tokenWithoutMfa);
            $this->deleteRememberToken($tokenWithMfa);
            $this->deleteUserByEmail($email);
        }
    }

    private function deleteRememberToken(string $token): void
    {
        $rememberToken = RememberToken::query()->where('token', $token)->fetchOne();
        if ($rememberToken instanceof RememberToken) {
            $rememberToken->delete();
        }
    }

    private function deleteUserByEmail(string $email): void
    {
        $user = User::query()->where('email', $email)->fetchOne();
        if ($user instanceof User) {
            $user->delete();
        }
    }
}
