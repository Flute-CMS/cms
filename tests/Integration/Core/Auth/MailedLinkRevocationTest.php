<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Auth;

use Flute\Admin\Packages\User\Handlers\ApplyPendingEmailAction;
use Flute\Admin\Packages\User\Handlers\UpdateUserAction;
use Flute\Admin\Packages\User\Services\AdminUsersService;
use Flute\Admin\UI\PageContext;
use Flute\Core\Api\Auth\PersonalAccessTokenService;
use Flute\Core\Api\Http\Controllers\TokenApiController;
use Flute\Core\Api\Http\Middleware\AuthTokenMiddleware;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\UserBlock;
use Flute\Core\Database\Entities\VerificationToken;
use Flute\Core\Events\SignInsRevokedEvent;
use Flute\Core\Events\UserBlockChangedEvent;
use Flute\Core\Modules\Auth\Controllers\PasswordResetController;
use Flute\Core\Modules\Auth\Services\AuthenticationService;
use Flute\Core\Modules\Profile\Wire\ProfileEditSurface;
use Flute\Core\Services\ConfigurationService;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class MailedLinkRevocationTest extends IntegrationTestCase
{
    private const PASSWORD = 'OldPassword123!';

    /** @var list<User> */
    private array $users = [];

    protected function tearDown(): void
    {
        foreach ($this->users as $user) {
            foreach ([
                'password_reset_tokens',
                'verification_tokens',
                'oauth_refresh_tokens',
                'personal_access_tokens',
                'user_devices',
                'user_blocks',
            ] as $table) {
                db()->delete($table, ['user_id' => $user->id])->run();
            }
            db()->delete('users', ['id' => $user->id])->run();
        }
        user()->clearCurrentUser();

        parent::tearDown();
    }

    public function test_a_profile_password_change_ends_the_reset_link(): void
    {
        $user = $this->boot();
        $link = $this->resetLink($user);
        user()->setCurrentUser($user, announce: false);

        app(ProfileEditSurface::class)->savePassword(PageContext::permissive([
            'current_password' => self::PASSWORD,
            'new_password' => 'NewPassword456!',
            'new_password_confirmation' => 'NewPassword456!',
        ]));

        self::assertFalse(PasswordResetController::usable($link));
    }

    public function test_an_api_password_change_ends_the_links_and_other_refresh_tokens_but_not_its_own(): void
    {
        $user = $this->boot();
        $link = $this->resetLink($user);
        $user->pendingEmail = 'phpunit_next_' . bin2hex(random_bytes(4)) . '@example.test';
        $user->save();
        auth()->createVerificationToken($user, $user->pendingEmail);
        $tokens = app(PersonalAccessTokenService::class);
        $caller = $tokens->issue($user, 'OAuth: PHPUnit', ['tokens:manage'], 3600, 'phpunit-client')->token;
        $other = $tokens->issue($user, 'OAuth: Other', ['openid'], 3600, 'phpunit-client')->token;
        $own = $this->refreshToken($user, $caller->id);
        $theirs = $this->refreshToken($user, $other->id);
        $loose = $this->refreshToken($user, null);

        $request = FluteRequest::create(
            '/api/v1/auth/password',
            'POST',
            server: [
                'CONTENT_TYPE' => 'application/json',
            ],
            content: (string) json_encode([
                'current_password' => self::PASSWORD,
                'new_password' => 'NewPassword456!',
            ]),
        );
        $request->attributes->set(AuthTokenMiddleware::REQUEST_ATTRIBUTE, $caller);
        $response = ( new TokenApiController() )->changePassword($request);

        self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        self::assertFalse(PasswordResetController::usable($link));
        self::assertSame([], VerificationToken::findAll(['user_id' => $user->id]), 'the address-change link ends');
        $left = array_map('strval', array_column(
            db()->select('token')->from('oauth_refresh_tokens')->where('user_id', $user->id)->fetchAll(),
            'token',
        ));
        self::assertSame([$own], $left);
        self::assertNotContains($theirs, $left);
        self::assertNotContains($loose, $left);
    }

    public function test_an_admin_password_reset_ends_the_reset_link(): void
    {
        $user = $this->boot();
        $link = $this->resetLink($user);

        ( new AdminUsersService() )->resetPassword($user, 'NewPassword456!');

        self::assertFalse(PasswordResetController::usable($link));
    }

    public function test_a_profile_address_change_ends_the_reset_link(): void
    {
        $user = $this->boot();
        app(ConfigurationService::class)->set('auth.registration.confirm_email', false);
        $link = $this->resetLink($user);
        user()->setCurrentUser($user, announce: false);

        $result = app(ProfileEditSurface::class)->saveAccount(PageContext::permissive([
            'login' => $user->login,
            'email' => 'phpunit_moved_' . bin2hex(random_bytes(4)) . '@example.test',
            'current_password' => self::PASSWORD,
        ]));

        self::assertTrue($result->isOk());
        self::assertFalse(PasswordResetController::usable($link));
    }

    public function test_confirming_a_new_address_ends_the_reset_link(): void
    {
        $user = $this->boot();
        app(ConfigurationService::class)->set('auth.registration.confirm_email', true);
        $link = $this->resetLink($user);
        $user->pendingEmail = 'phpunit_moved_' . bin2hex(random_bytes(4)) . '@example.test';
        $user->save();
        $confirm = (string) auth()->createVerificationToken($user, $user->pendingEmail)->rawToken;
        self::assertTrue(PasswordResetController::usable($link), 'a pending address changes nothing yet');

        app(AuthenticationService::class)->confirmEmailChange($confirm);

        self::assertFalse(PasswordResetController::usable($link));
    }

    public function test_an_admin_address_change_ends_the_reset_link(): void
    {
        $user = $this->boot();
        app(ConfigurationService::class)->set('auth.registration.confirm_email', false);
        $link = $this->resetLink($user);

        ( new UpdateUserAction() )(PageContext::permissive([
            'id' => $user->id,
            'name' => $user->name,
            'login' => $user->login,
            'email' => 'phpunit_moved_' . bin2hex(random_bytes(4)) . '@example.test',
        ]));

        self::assertFalse(PasswordResetController::usable($link));
    }

    public function test_an_address_changed_and_changed_back_does_not_revive_the_reset_link(): void
    {
        $user = $this->boot();
        app(ConfigurationService::class)->set('auth.registration.confirm_email', false);
        $original = (string) $user->email;
        $link = $this->resetLink($user);

        foreach (['phpunit_moved_' . bin2hex(random_bytes(4)) . '@example.test', $original] as $email) {
            ( new UpdateUserAction() )(PageContext::permissive([
                'id' => $user->id,
                'name' => $user->name,
                'login' => $user->login,
                'email' => $email,
            ]));
        }

        self::assertSame($original, User::findByPK($user->id)?->email);
        self::assertFalse(PasswordResetController::usable($link));
    }

    public function test_a_save_that_keeps_the_address_keeps_the_reset_link(): void
    {
        $user = $this->boot();
        $link = $this->resetLink($user);

        ( new UpdateUserAction() )(PageContext::permissive([
            'id' => $user->id,
            'name' => 'PHPUnit Links Renamed',
            'login' => $user->login,
            'email' => (string) $user->email,
        ]));

        self::assertSame('PHPUnit Links Renamed', User::findByPK($user->id)?->name);
        self::assertTrue(PasswordResetController::usable($link));
    }

    public function test_an_admin_applying_the_pending_address_ends_the_reset_link(): void
    {
        $user = $this->boot();
        $link = $this->resetLink($user);
        $user->pendingEmail = 'phpunit_moved_' . bin2hex(random_bytes(4)) . '@example.test';
        $user->save();

        ( new ApplyPendingEmailAction() )(PageContext::permissive(['id' => $user->id]));

        self::assertFalse(PasswordResetController::usable($link));
    }

    public function test_a_listener_hears_the_revocation_once_for_a_password_change_and_for_a_block(): void
    {
        $user = $this->boot();
        $heard = [];
        events()->addListener(SignInsRevokedEvent::NAME, static function (SignInsRevokedEvent $event) use (
            &$heard,
        ): void {
            $heard[] = [
                $event->user->id,
                (int) db()->select()->from('password_reset_tokens')->where('user_id', $event->user->id)->count(),
            ];
        });
        $this->resetLink($user);

        ( new AdminUsersService() )->resetPassword($user, 'NewPassword456!');
        self::assertSame([[$user->id, 0]], $heard, 'once, after the rows are gone');

        $block = new UserBlock();
        $block->user = $user;
        $block->blockedBy = $user;
        $block->reason = 'phpunit';
        $block->saveOrFail();
        UserBlockChangedEvent::announce($user, true);
        self::assertCount(2, $heard);
    }

    public function test_a_revocation_inside_a_transaction_is_refused(): void
    {
        $user = $this->boot();

        $this->expectException(\LogicException::class);
        db()->transaction(static fn() => auth()->revokeSignIns($user));
    }

    private function boot(): User
    {
        $this->bootApp()->get(DatabaseConnection::class)->getOrm();
        $user = new User();
        $user->name = 'PHPUnit Links';
        $user->login = 'lnk' . bin2hex(random_bytes(4));
        $user->email = 'phpunit_lnk_' . bin2hex(random_bytes(4)) . '@example.test';
        $user->verified = true;
        $user->approved = true;
        $user->setPassword(self::PASSWORD);
        $user->save();

        return $this->users[] = $user;
    }

    private function resetLink(User $user): string
    {
        $link = (string) app(AuthenticationService::class)->issuePasswordResetToken($user)->rawToken;
        self::assertTrue(PasswordResetController::usable($link), 'the link works before the change');

        return $link;
    }

    private function refreshToken(User $user, ?int $accessTokenId): string
    {
        $token = hash('sha256', 'phpunit-refresh-' . bin2hex(random_bytes(6)));
        db()
            ->insert('oauth_refresh_tokens')
            ->values([
                'token' => $token,
                'client_id' => 'phpunit-client',
                'user_id' => $user->id,
                'access_token_id' => $accessTokenId,
                'scopes' => '[]',
                'expires_at' => date('Y-m-d H:i:s', time() + 3600),
                'created_at' => date('Y-m-d H:i:s'),
            ])
            ->run();

        return $token;
    }
}
