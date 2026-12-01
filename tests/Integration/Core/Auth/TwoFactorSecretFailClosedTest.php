<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Auth;

use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\User;
use Flute\Core\Exceptions\TwoFactorRequiredException;
use Flute\Core\Modules\Auth\Services\AuthenticationService;
use Flute\Core\Services\ConfigurationService;
use Flute\Core\Services\TwoFactorService;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class TwoFactorSecretFailClosedTest extends IntegrationTestCase
{
    private const PASSWORD = 'Str0ng-pass-phrase';

    /** @return iterable<string, array{0: ?string}> */
    public static function unreadableSecrets(): iterable
    {
        yield 'missing' => [null];
        yield 'not decryptable' => ['eyJpdiI6ImJyb2tlbiIsInZhbHVlIjoiYnJva2VuIn0='];
    }

    #[DataProvider('unreadableSecrets')]
    public function test_a_confirmed_factor_whose_secret_cannot_be_read_is_asked_for_and_never_passes(?string $secret): void
    {
        $app = $this->bootApp('/', 'POST');
        $app->get(DatabaseConnection::class)->getOrm();
        $app->get(FluteRequest::class)->server->set(
            'REMOTE_ADDR',
            '10.' . random_int(0, 255) . '.0.' . random_int(1, 254),
        );
        app(ConfigurationService::class)->set('auth.two_factor.enabled', true);

        $user = new User();
        $user->name = 'PHPUnit 2FA';
        $user->login = 'tfa' . bin2hex(random_bytes(4));
        $user->email = $user->login . '@example.test';
        $user->verified = true;
        $user->approved = true;
        $user->setPassword(self::PASSWORD);
        $user->two_factor_secret = $secret;
        $user->two_factor_confirmed_at = new \DateTimeImmutable();
        $user->save();

        try {
            try {
                app(AuthenticationService::class)->verifyCredentials([
                    'login' => $user->login,
                    'password' => self::PASSWORD,
                    'remember_me' => false,
                ]);
                self::fail('the second factor was skipped');
            } catch (TwoFactorRequiredException) {
                $this->addToAssertionCount(1);
            }

            self::assertFalse(app(TwoFactorService::class)->verifyCode($user, '123456'));
        } finally {
            $user->delete();
        }
    }
}
