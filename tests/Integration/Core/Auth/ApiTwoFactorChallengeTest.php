<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Auth;

use DateTimeImmutable;
use Flute\Core\Api\Auth\AuthChallenge;
use Flute\Core\Api\Http\Controllers\AuthApiController;
use Flute\Core\App;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\User;
use Flute\Core\Services\ConfigurationService;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\IntegrationTestCase;
use Flute\Tests\Support\Moderation\ModerationHarness;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ApiTwoFactorChallengeTest extends IntegrationTestCase
{
    use ModerationHarness;

    public function test_a_pending_second_factor_dies_with_the_password_it_was_made_with(): void
    {
        $app = $this->boot();
        [$user, $login] = $this->protectedAccount();

        $challenge = $this->challenge($app, $login);
        self::assertSame(
            'invalid_two_factor_code',
            $this->secondStep($app, $challenge),
            'an untouched account still reaches the code check',
        );

        $fresh = User::findByPK($user->id);
        $fresh->setPassword('Another-Str0ng-phrase');
        $fresh->save();

        self::assertSame('invalid_challenge', $this->secondStep($app, $challenge));
    }

    public function test_a_ticket_without_the_password_stamp_is_refused(): void
    {
        $app = $this->boot();
        [$user] = $this->protectedAccount();

        $legacy = encrypt()->encrypt(['p' => '2fa', 'uid' => $user->id, 'exp' => time() + 300], true);

        self::assertSame('invalid_challenge', $this->secondStep($app, $legacy));
        self::assertFalse(AuthChallenge::boundTo($legacy, $user));
    }

    protected function tearDown(): void
    {
        try {
            if (function_exists('db')) {
                $this->dropCreated();
            }
        } finally {
            parent::tearDown();
        }
    }

    private function boot(): App
    {
        $app = $this->bootApp('/api/v1/auth/login', 'POST');
        $app->get(DatabaseConnection::class)->getOrm();
        $app->get(FluteRequest::class)->server->set(
            'REMOTE_ADDR',
            '10.'
                . implode('.', [
                    random_int(0, 255),
                    random_int(0, 255),
                    random_int(1, 254),
                ]),
        );
        app(ConfigurationService::class)->set('auth.two_factor.enabled', true);
        app(ConfigurationService::class)->set('legal.consent.required', false);

        return $app;
    }

    /** @return array{User, string} */
    private function protectedAccount(): array
    {
        $user = $this->account(0);
        $login = 'phpunit_' . bin2hex(random_bytes(4));
        $user->login = $login;
        $user->setPassword('Str0ng-pass-phrase');
        $user->two_factor_secret = 'SECRET';
        $user->two_factor_confirmed_at = new DateTimeImmutable();
        $user->save();

        return [$user, $login];
    }

    private function challenge(App $app, string $login): string
    {
        $body = $this->call($app, 'login', ['login' => $login, 'password' => 'Str0ng-pass-phrase']);
        self::assertTrue($body['data']['two_factor_required'] ?? false, json_encode($body));

        return (string) $body['data']['challenge'];
    }

    private function secondStep(App $app, string $challenge): string
    {
        $body = $this->call($app, 'twoFactor', ['challenge' => $challenge, 'code' => '000000']);

        return (string) ( $body['errors'][0]['code'] ?? 'accepted' );
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function call(App $app, string $action, array $payload): array
    {
        $request = FluteRequest::create(
            '/api/v1/auth/' . $action,
            'POST',
            [],
            [],
            [],
            [
                'REMOTE_ADDR' => $app->get(FluteRequest::class)->server->get('REMOTE_ADDR'),
            ],
            json_encode($payload),
        );
        $app->bind(FluteRequest::class, $request);

        return (array) json_decode(
            (string) $app->get(AuthApiController::class)->{$action}($request)->getContent(),
            true,
        );
    }
}
