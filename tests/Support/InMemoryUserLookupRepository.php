<?php

declare(strict_types = 1);

namespace Flute\Tests\Support;

use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Repositories\UserRepository;

/**
 * Re-implements the isTemporary filter the ORM select applies, so temporary-user rules run without a database.
 */
final class InMemoryUserLookupRepository extends UserRepository
{
    /**
     * @param list<User> $users
     */
    public function __construct(
        private array $users = [],
    ) {
        // Intentionally does not call the Cycle repository constructor: these
        // tests never touch a Select.
    }

    public static function user(string $login, string $email, bool $temporary = false): User
    {
        $user = new User();
        $user->login = $login;
        $user->email = $email;
        $user->isTemporary = $temporary;

        return $user;
    }

    protected function fetchOneBy(string $field, string $value, bool $includeTemporary): ?User
    {
        foreach ($this->users as $user) {
            if (!$includeTemporary && $user->isTemporary) {
                continue;
            }

            if ($user->{$field} === $value) {
                return $user;
            }
        }

        return null;
    }
}
