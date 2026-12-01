<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Auth;

use Flute\Core\Api\Http\Controllers\AuthApiController;
use Flute\Core\App;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\VerificationToken;
use Flute\Core\Exceptions\AccountNotVerifiedException;
use Flute\Core\Modules\Auth\Services\AuthenticationService;
use Flute\Core\Services\ConfigurationService;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class VerificationTokenBindingTest extends IntegrationTestCase
{
    private ?User $user = null;

    protected function tearDown(): void
    {
        if ($this->user !== null) {
            foreach (VerificationToken::findAll(['user_id' => $this->user->id]) as $token) {
                $token->delete();
            }
            User::findByPK($this->user->id)?->delete();
        }

        parent::tearDown();
    }

    public function test_the_api_resend_mails_no_sign_up_link_while_an_address_change_waits(): void
    {
        $app = $this->boot();
        $user = $this->user();

        self::assertTrue($this->resend($app, $user));
        self::assertCount(1, VerificationToken::findAll(['user_id' => $user->id]));

        foreach (VerificationToken::findAll(['user_id' => $user->id]) as $token) {
            $token->delete();
        }
        $user->pendingEmail = $this->address();
        $user->save();

        self::assertTrue($this->resend($app, $user));
        self::assertSame([], VerificationToken::findAll(['user_id' => $user->id]));
    }

    public function test_a_link_confirms_only_its_own_purpose_and_address(): void
    {
        $this->boot();
        $user = $this->user();
        $auth = app(AuthenticationService::class);

        $signUp = (string) $auth->createVerificationToken($user)->rawToken;
        $user->pendingEmail = $this->address();
        $user->save();
        $this->refused(static fn() => $auth->confirmEmailChange($signUp));

        $change = (string) $auth->createVerificationToken($user, $user->pendingEmail)->rawToken;
        $user->pendingEmail = $this->address();
        $user->save();
        $this->refused(static fn() => $auth->confirmEmailChange($change));

        $pending = $user->pendingEmail;
        $current = (string) $auth->createVerificationToken($user, $pending)->rawToken;
        $this->refused(static fn() => $auth->verifyUser($current));

        self::assertSame($pending, $auth->confirmEmailChange($current)->email);
        self::assertTrue(User::findByPK($user->id)?->verified);
    }

    private function boot(): App
    {
        $app = $this->bootApp('/api/v1/auth/verify/resend', 'POST');
        $app->get(DatabaseConnection::class)->getOrm();
        app(ConfigurationService::class)->set('auth.registration.confirm_email', true);

        return $app;
    }

    private function user(): User
    {
        $user = new User();
        $user->name = 'PHPUnit Binding';
        $user->login = 'vtb' . bin2hex(random_bytes(4));
        $user->email = $this->address();
        $user->verified = false;
        $user->approved = true;
        $user->setPassword('Str0ng-pass-phrase');
        $user->save();

        return $this->user = $user;
    }

    private function address(): string
    {
        return 'phpunit_vtb_' . bin2hex(random_bytes(4)) . '@example.test';
    }

    private function resend(App $app, User $user): bool
    {
        $request = FluteRequest::create(
            '/api/v1/auth/verify/resend',
            'POST',
            [],
            [],
            [],
            ['REMOTE_ADDR' => '10.' . random_int(0, 255) . '.' . random_int(0, 255) . '.' . random_int(1, 254)],
            (string) json_encode(['login' => $user->login]),
        );
        $app->bind(FluteRequest::class, $request);
        $body = (array) json_decode(
            (string) $app->get(AuthApiController::class)->resendVerification($request)->getContent(),
            true,
        );

        return ( $body['success'] ?? false ) === true || isset($body['data']);
    }

    private function refused(callable $attempt): void
    {
        try {
            $attempt();
            self::fail('expected the link to be refused');
        } catch (AccountNotVerifiedException) {
            $this->addToAssertionCount(1);
        }
    }
}
