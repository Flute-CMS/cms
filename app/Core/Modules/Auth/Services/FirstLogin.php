<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Auth\Services;

use Cycle\Database\Exception\StatementException\ConstrainException;
use DateTimeImmutable;
use Flute\Core\Database\Entities\User;
use Throwable;

/** Tells the first session of an account from every later one (`UserLoggedInEvent::isFirst()`). */
final class FirstLogin
{
    /** True once per account; of two simultaneous logins the unique index lets one win. */
    public static function mark(User $user): bool
    {
        try {
            db()
                ->insert('user_first_logins')
                ->values(['user_id' => $user->id, 'logged_at' => new DateTimeImmutable()])
                ->run();

            return true;
        } catch (ConstrainException) {
            return false;
        } catch (Throwable $e) {
            // A login must not depend on the mark, nor on the log that says so.
            try {
                logs()->warning('auth.first_login.unmarked', ['user_id' => $user->id, 'error' => $e->getMessage()]);
            } catch (Throwable) { // @mago-expect lint:no-empty-catch-clause
            }

            return false;
        }
    }
}
