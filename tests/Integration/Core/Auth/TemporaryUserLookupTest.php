<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Auth;

use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Repositories\UserRepository;
use Flute\Core\Exceptions\DuplicateEmailException;
use Flute\Core\Exceptions\DuplicateLoginException;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class TemporaryUserLookupTest extends IntegrationTestCase
{
    public function test_a_temporary_account_is_invisible_to_login_lookups_and_still_owns_its_names(): void
    {
        $this->bootApp()->get(DatabaseConnection::class)->getOrm();
        $temporary = $this->user(true);
        $regular = $this->user(false);
        $users = UserRepository::instance();

        try {
            self::assertNull($users->findByLogin($temporary->login));
            self::assertNull($users->findByEmail($temporary->email));
            self::assertNull($users->getByEmailOrLogin($temporary->login));
            self::assertNull($users->getByEmailOrLogin($temporary->email));
            self::assertSame($regular->id, $users->findByLogin($regular->login)?->id);
            self::assertSame($regular->id, $users->getByEmailOrLogin($regular->email)?->id);

            self::assertTrue($users->isTaken('login', $temporary->login));
            self::assertTrue($users->isTaken('email', $temporary->email));
            self::assertFalse($users->isTaken('login', 'free' . bin2hex(random_bytes(4))));

            $this->assertRefusedAs(DuplicateLoginException::class, static fn() => $users->checkDuplicity($temporary->login));
            $this->assertRefusedAs(DuplicateEmailException::class, static fn() => $users->checkDuplicity($temporary->email));
        } finally {
            User::findByPK($temporary->id)?->delete();
            User::findByPK($regular->id)?->delete();
        }
    }

    /** @param class-string<\Throwable> $expected */
    private function assertRefusedAs(string $expected, callable $call): void
    {
        try {
            $call();
        } catch (\Throwable $e) {
            self::assertInstanceOf($expected, $e);

            return;
        }

        self::fail($expected . ' was not thrown.');
    }

    private function user(bool $temporary): User
    {
        $user = new User();
        $user->name = 'PHPUnit Temporary';
        $user->login = 'tmp' . bin2hex(random_bytes(5));
        $user->email = $user->login . '@example.test';
        $user->verified = true;
        $user->approved = true;
        $user->isTemporary = $temporary;
        $user->saveOrFail();

        return $user;
    }
}
