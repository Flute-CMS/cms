<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Auth;

use Flute\Admin\Packages\User\Services\AdminUsersService;
use Flute\Admin\UI\PageContext;
use Flute\Core\Api\Auth\PersonalAccessTokenService;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\PersonalAccessToken;
use Flute\Core\Database\Entities\RememberToken;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\UserDevice;
use Flute\Core\Database\Entities\VerificationToken;
use Flute\Core\Events\SignInsRevokedEvent;
use Flute\Core\Exceptions\AccountNotVerifiedException;
use Flute\Core\Modules\Auth\Services\AuthenticationService;
use Flute\Core\Modules\Auth\Services\SessionDeviceService;
use Flute\Core\Modules\Profile\Wire\ProfileEditSurface;
use Flute\Core\Services\ConfigurationService;
use Flute\Core\Services\TwoFactorService;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class AccountCredentialRevocationTest extends IntegrationTestCase
{
    /** @var list<User> */
    private array $users = [];

    protected function tearDown(): void
    {
        foreach ($this->users as $user) {
            foreach ([
                PersonalAccessToken::class,
                VerificationToken::class,
                RememberToken::class,
                UserDevice::class,
            ] as $class) {
                foreach ($class::query()->where('user_id', $user->id)->fetchAll() as $row) {
                    $row->delete();
                }
            }
            User::findByPK($user->id)?->delete();
        }

        parent::tearDown();
    }

    public function test_a_profile_password_change_revokes_api_tokens_and_mailed_links(): void
    {
        $this->bootApp()->get(DatabaseConnection::class)->getOrm();
        $user = $this->makeUser('OldPassword123!');
        $plain = app(PersonalAccessTokenService::class)->issue($user, 'stolen')->plainTextToken;
        auth()->createVerificationToken($user);

        user()->setCurrentUser($user, announce: false);
        $result = app(ProfileEditSurface::class)->savePassword(PageContext::permissive([
            'current_password' => 'OldPassword123!',
            'new_password' => 'NewPassword456!',
            'new_password_confirmation' => 'NewPassword456!',
        ]));

        self::assertTrue($result->isOk());
        self::assertNull(app(PersonalAccessTokenService::class)->resolve($plain));
        self::assertSame([], VerificationToken::findAll(['user_id' => $user->id]));
    }

    public function test_ending_other_sessions_revokes_api_tokens(): void
    {
        $this->bootApp()->get(DatabaseConnection::class)->getOrm();
        $user = $this->makeUser('Password123456!');
        $plain = app(PersonalAccessTokenService::class)->issue($user, 'stolen')->plainTextToken;

        app(SessionDeviceService::class)->revokeOthers($user);

        self::assertNull(app(PersonalAccessTokenService::class)->resolve($plain));
    }

    public function test_turning_two_factor_on_or_off_revokes_api_tokens(): void
    {
        $this->bootApp()->get(DatabaseConnection::class)->getOrm();
        $user = $this->makeUser('Password123456!');
        $tokens = app(PersonalAccessTokenService::class);
        $twoFactor = app(TwoFactorService::class);

        $before = $tokens->issue($user, 'stolen')->plainTextToken;
        $twoFactor->enableForUser($user, $twoFactor->generateSecretKey(), ['AAAA-BBBB']);
        self::assertNull($tokens->resolve($before));

        $between = $tokens->issue($user, 'stolen')->plainTextToken;
        $twoFactor->disableForUser($user);
        self::assertNull($tokens->resolve($between));
    }

    public function test_an_admin_two_factor_reset_ends_the_sign_ins_once_and_records_both_actions(): void
    {
        $this->bootApp()->get(DatabaseConnection::class)->getOrm();
        $user = $this->makeUser('Password123456!');
        $twoFactor = app(TwoFactorService::class);
        $twoFactor->enableForUser($user, $twoFactor->generateSecretKey(), ['AAAA-BBBB']);
        $plain = app(PersonalAccessTokenService::class)->issue($user, 'stolen')->plainTextToken;
        $heard = 0;
        events()->addListener(SignInsRevokedEvent::NAME, static function (SignInsRevokedEvent $event) use (
            &$heard,
            $user,
        ): void {
            $heard += (int) ( $event->user->id === $user->id );
        });

        try {
            app(AdminUsersService::class)->resetTwoFactor($user);

            self::assertSame(1, $heard);
            self::assertNull(app(PersonalAccessTokenService::class)->resolve($plain));
            self::assertFalse(User::findByPK($user->id)->hasTwoFactorEnabled());
            $actions = array_column(
                db()
                    ->select('action')
                    ->from('audit_logs')
                    ->where('entity', 'user')
                    ->where('entity_id', (string) $user->id)
                    ->fetchAll(),
                'action',
            );
            self::assertContains('admin.user_two_factor_reset', $actions);
            self::assertContains('admin.user_sessions_cleared', $actions);
        } finally {
            db()->delete('audit_logs', ['entity' => 'user', 'entity_id' => (string) $user->id])->run();
        }
    }

    public function test_an_email_change_link_never_signs_in_at_the_registration_confirmation(): void
    {
        $this->bootApp()->get(DatabaseConnection::class)->getOrm();
        app(ConfigurationService::class)->set('auth.registration.confirm_email', true);
        $user = $this->makeUser('OwnerPassword123!');
        $user->pendingEmail = 'new_' . bin2hex(random_bytes(4)) . '@example.test';
        $user->save();
        $raw = (string) auth()->createVerificationToken($user, $user->pendingEmail)->rawToken;

        try {
            auth()->verify($raw);
            self::fail('The email-change token opened the registration confirmation.');
        } catch (AccountNotVerifiedException) {
            self::assertFalse(user()->isLoggedIn());
            self::assertNull(session()->get('user_id'));
            self::assertCount(1, VerificationToken::findAll(['user_id' => $user->id]));
        }
    }

    public function test_a_confirmed_account_is_not_signed_in_by_a_leftover_token(): void
    {
        $this->bootApp()->get(DatabaseConnection::class)->getOrm();
        app(ConfigurationService::class)->set('auth.registration.confirm_email', true);
        $user = $this->makeUser('OwnerPassword123!');
        $raw = (string) auth()->createVerificationToken($user)->rawToken;

        $this->expectException(AccountNotVerifiedException::class);
        auth()->verify($raw);
    }

    public function test_signing_out_revokes_the_remember_cookie_after_remember_me_is_switched_off(): void
    {
        $app = $this->bootApp('/', 'POST');
        $app->get(DatabaseConnection::class)->getOrm();
        $config = app(ConfigurationService::class);
        $config->set('auth.remember_me', true);
        $user = $this->makeUser('Password123456!');
        user()->setCurrentUser($user, announce: false);
        $raw = (string) app(AuthenticationService::class)->createRememberToken($user);
        self::assertCount(1, RememberToken::findAll(['user_id' => $user->id]));

        $config->set('auth.remember_me', false);
        $app->get(FluteRequest::class)->cookies->set('remember_token', $raw);
        app(AuthenticationService::class)->logout();

        self::assertSame([], RememberToken::findAll(['user_id' => $user->id]));
    }

    public function test_a_credential_change_keeps_this_session_but_not_its_remember_me_nor_the_others(): void
    {
        $this->bootApp()->get(DatabaseConnection::class)->getOrm();
        $user = $this->makeUser('Password123456!');
        $device = static function () use ($user): UserDevice {
            $row = new UserDevice();
            $row->user = $user;
            $row->deviceDetails = 'PHPUnit';
            $row->ip = '198.51.100.9';
            $row->save();
            $token = new RememberToken();
            $token->user = $user;
            $token->userDevice = $row;
            $token->token = hash('sha256', bin2hex(random_bytes(16)));
            $token->lastUsedAt = new \DateTimeImmutable();
            $token->saveOrFail();

            return $row;
        };
        $twoFactor = app(TwoFactorService::class);

        foreach ([
            'password' => static fn() => app(ProfileEditSurface::class)->savePassword(PageContext::permissive([
                'current_password' => 'Password123456!',
                'new_password' => 'NewPassword456!',
                'new_password_confirmation' => 'NewPassword456!',
            ])),
            'two-factor' => static fn() => $twoFactor->enableForUser(
                $user,
                $twoFactor->generateSecretKey(),
                ['AAAA-BBBB'],
            ),
        ] as $change => $run) {
            $current = $device();
            $other = $device();
            session()->set(SessionDeviceService::SESSION_KEY, $current->id);
            user()->setCurrentUser($user, announce: false);
            self::assertCount(1, RememberToken::query()->where('userDevice_id', $current->id));

            $run();

            self::assertNotNull(UserDevice::findByPK($current->id), $change . ': this session goes on');
            self::assertCount(0, RememberToken::query()->where('userDevice_id', $current->id), $change);
            self::assertNull(UserDevice::findByPK($other->id), $change . ': the others end');
        }
    }

    private function makeUser(string $password): User
    {
        $user = new User();
        $user->name = 'PHPUnit Revocation';
        $user->login = 'rvk' . bin2hex(random_bytes(4));
        $user->email = 'phpunit_rvk_' . bin2hex(random_bytes(4)) . '@example.test';
        $user->verified = true;
        $user->approved = true;
        $user->setPassword($password);
        $user->save();

        return $this->users[] = $user;
    }
}
