<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Admin;

use Flute\Admin\Packages\User\Handlers\CancelPendingEmailAction;
use Flute\Admin\Packages\User\Handlers\SendVerificationEmailAction;
use Flute\Admin\Packages\User\Handlers\UpdateUserAction;
use Flute\Admin\Packages\User\Services\AdminUsersService;
use Flute\Admin\UI\PageContext;
use Flute\Core\Api\Auth\PersonalAccessTokenService;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\PersonalAccessToken;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\VerificationToken;
use Flute\Core\Services\ConfigurationService;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class AdminEmailChangeTokenTest extends IntegrationTestCase
{
    private ?User $user = null;

    protected function tearDown(): void
    {
        if ($this->user !== null) {
            foreach ([VerificationToken::class, PersonalAccessToken::class] as $class) {
                foreach ($class::query()->where('user_id', $this->user->id)->fetchAll() as $row) {
                    $row->delete();
                }
            }
            User::findByPK($this->user->id)?->delete();
        }

        parent::tearDown();
    }

    public function test_an_admin_email_change_revokes_the_link_sent_to_the_old_address(): void
    {
        $user = $this->boot();
        $old = hash('sha256', (string) auth()->createVerificationToken($user)->rawToken);

        ( new UpdateUserAction() )(PageContext::permissive([
            'id' => $user->id,
            'name' => $user->name,
            'login' => $user->login,
            'email' => 'phpunit_new_' . bin2hex(random_bytes(4)) . '@example.test',
        ]));

        self::assertNotEmpty(User::findByPK($user->id)?->pendingEmail);
        self::assertNull(VerificationToken::findOne(['token' => $old]));
    }

    public function test_cancelling_a_pending_change_revokes_its_link(): void
    {
        $user = $this->boot();
        $user->pendingEmail = 'phpunit_new_' . bin2hex(random_bytes(4)) . '@example.test';
        $user->save();
        auth()->createVerificationToken($user, $user->pendingEmail);

        ( new CancelPendingEmailAction() )(PageContext::permissive(['id' => $user->id]));

        self::assertSame([], VerificationToken::findAll(['user_id' => $user->id]));
    }

    public function test_no_confirmation_is_mailed_to_the_old_address_while_a_change_is_pending(): void
    {
        $user = $this->boot();
        $user->verified = false;
        $user->pendingEmail = 'phpunit_new_' . bin2hex(random_bytes(4)) . '@example.test';
        $user->save();

        ( new SendVerificationEmailAction() )(PageContext::permissive(['id' => $user->id]));

        self::assertSame([], VerificationToken::findAll(['user_id' => $user->id]));
    }

    public function test_an_admin_password_reset_revokes_api_tokens_and_mailed_links(): void
    {
        $user = $this->boot();
        $tokens = app(PersonalAccessTokenService::class);
        $plain = $tokens->issue($user, 'stolen')->plainTextToken;
        auth()->createVerificationToken($user);

        ( new AdminUsersService() )->resetPassword($user, 'NewPassword456!');

        self::assertNull($tokens->resolve($plain));
        self::assertSame([], VerificationToken::findAll(['user_id' => $user->id]));
    }

    public function test_an_address_kept_by_a_deleted_account_is_refused_as_taken(): void
    {
        $user = $this->boot();
        $gone = new User();
        $gone->name = 'PHPUnit Deleted';
        $gone->email = 'phpunit_gone_' . bin2hex(random_bytes(4)) . '@example.test';
        $gone->save();
        $gone->delete();

        try {
            $result = ( new UpdateUserAction() )(PageContext::permissive([
                'id' => $user->id,
                'name' => $user->name,
                'login' => $user->login,
                'email' => $gone->email,
            ]));

            self::assertFalse($result->isOk());
            self::assertNull(User::findByPK($user->id)?->pendingEmail);
        } finally {
            db()->delete('users', ['id' => $gone->id])->run();
        }
    }

    private function boot(): User
    {
        $this->bootApp('/admin/players')->get(DatabaseConnection::class)->getOrm();
        app(ConfigurationService::class)->set('auth.registration.confirm_email', true);

        $user = new User();
        $user->name = 'PHPUnit Email Change';
        $user->login = 'ect' . bin2hex(random_bytes(4));
        $user->email = 'phpunit_ect_' . bin2hex(random_bytes(4)) . '@example.test';
        $user->verified = true;
        $user->approved = true;
        $user->save();

        return $this->user = $user;
    }
}
