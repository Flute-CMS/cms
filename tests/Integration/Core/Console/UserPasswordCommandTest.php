<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Console;

use Flute\Admin\Packages\User\Services\AdminUsersService;
use Flute\Core\Console\Command\UserPasswordCommand;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\User;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class UserPasswordCommandTest extends IntegrationTestCase
{
    private const OLD = 'OldPassword123!';

    private ?User $user = null;

    protected function tearDown(): void
    {
        if ($this->user?->id !== null) {
            foreach (['password_reset_tokens', 'verification_tokens', 'user_devices'] as $table) {
                db()->delete($table, ['user_id' => $this->user->id])->run();
            }
            db()->delete('users', ['id' => $this->user->id])->run();
        }

        parent::tearDown();
    }

    public function test_a_new_password_by_login_email_or_id_replaces_the_old_one(): void
    {
        $user = $this->boot();

        foreach ([(string) $user->login, (string) $user->email, (string) $user->id] as $i => $who) {
            $password = 'NewPassword' . $i . '!';
            $tester = $this->tester();
            $tester->setInputs([$password, $password]);

            self::assertSame(Command::SUCCESS, $tester->execute(['user' => $who]), $who);
            self::assertTrue(password_verify($password, $this->storedHash()), $who);
        }
    }

    public function test_nothing_changes_for_an_unknown_user_a_short_or_a_mismatched_password(): void
    {
        $user = $this->boot();
        $cases = [
            'unknown user' => [['user' => 'no-such-user-' . bin2hex(random_bytes(3))], []],
            'short' => [['user' => (string) $user->login], ['short', 'short']],
            'mismatch' => [['user' => (string) $user->login], ['NewPassword1!', 'NewPassword2!']],
        ];

        foreach ($cases as $case => [$args, $inputs]) {
            $tester = $this->tester();
            $tester->setInputs($inputs);

            self::assertSame(Command::FAILURE, $tester->execute($args), $case);
            self::assertTrue(password_verify(self::OLD, $this->storedHash()), $case);
        }
    }

    public function test_no_2fa_turns_off_two_factor_sign_in(): void
    {
        $user = $this->boot();
        $user->two_factor_secret = 'phpunit-secret';
        $user->two_factor_confirmed_at = new \DateTimeImmutable();
        $user->save();
        $tester = $this->tester();
        $tester->setInputs(['NewPassword9!', 'NewPassword9!']);

        self::assertSame(Command::SUCCESS, $tester->execute(['user' => (string) $user->login, '--no-2fa' => true]));
        $row = db()
            ->select('two_factor_confirmed_at', 'two_factor_secret')
            ->from('users')
            ->where('id', $user->id)
            ->fetchAll()[0];
        self::assertSame([null, null], [$row['two_factor_confirmed_at'], $row['two_factor_secret']]);
    }

    public function test_a_temporary_account_gets_no_password(): void
    {
        $user = $this->boot();
        $user->isTemporary = true;
        $user->save();
        $tester = $this->tester();
        $tester->setInputs(['NewPassword9!', 'NewPassword9!']);

        self::assertSame(Command::FAILURE, $tester->execute(['user' => (string) $user->login]));
        self::assertTrue(password_verify(self::OLD, $this->storedHash()));
    }

    private function boot(): User
    {
        $this->bootApp()->get(DatabaseConnection::class)->getOrm();
        $user = new User();
        $user->name = 'PHPUnit CLI password';
        $user->login = 'clipw' . bin2hex(random_bytes(4));
        $user->email = 'phpunit_clipw_' . bin2hex(random_bytes(4)) . '@example.test';
        $user->verified = true;
        $user->approved = true;
        $user->setPassword(self::OLD);
        $user->save();

        return $this->user = $user;
    }

    private function tester(): CommandTester
    {
        return new CommandTester(new UserPasswordCommand(app(AdminUsersService::class)));
    }

    private function storedHash(): string
    {
        $rows = db()->select('password')->from('users')->where('id', $this->user?->id)->fetchAll();

        return (string) ( $rows[0]['password'] ?? '' );
    }
}
