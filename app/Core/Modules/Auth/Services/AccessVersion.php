<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Auth\Services;

use Cycle\Database\Driver\DriverInterface;
use Cycle\Database\Injection\Expression;
use Flute\Core\Database\Entities\User;
use Flute\Core\Exceptions\AccessChangedException;

/**
 * A counter on the account that every revocation moves before it deletes anything. A credential is stored only
 * while the counter still holds the value the account had when the request checked its input, read again under
 * the account row's lock; a revocation holds that lock until its deletes commit.
 */
final class AccessVersion
{
    public static function bump(int $userId): void
    {
        db()->update('users', ['access_version' => new Expression('access_version + 1')], ['id' => $userId])->run();
    }

    /**
     * Runs $write in a transaction holding the account row; `$user` must have been loaded while the input was checked.
     *
     * @template T
     * @param callable(): T $write
     * @throws AccessChangedException when the version moved since `$user` was loaded
     * @return T
     */
    public static function guard(User $user, callable $write): mixed
    {
        return db()->transaction(static function () use ($user, $write): mixed {
            self::assertUnchanged($user);

            return $write();
        }, DriverInterface::ISOLATION_READ_COMMITTED);
    }

    /**
     * Writes a change of the account's credentials under the row lock and moves the version in the same transaction:
     * a second writer that checked the same state is refused.
     *
     * @param callable(): void $write
     * @throws AccessChangedException
     */
    public static function claim(User $user, callable $write): void
    {
        db()->transaction(static function () use ($user, $write): void {
            self::assertUnchanged($user);
            $write();
            self::bump($user->id);
        }, DriverInterface::ISOLATION_READ_COMMITTED);
        self::reload($user);
    }

    /**
     * The request that moved the version goes on with the new one. Written into the ORM's loaded state as well,
     * so a later save of the entity never sends the column back and turns the counter back.
     */
    public static function reload(User $user): void
    {
        $version = (int) db()->select('access_version')->from('users')->where('id', $user->id)->run()->fetchColumn();
        $user->accessVersion = $version;

        $node = orm()->getHeap()->get($user);
        if ($node !== null) {
            ( function () use ($version): void {
                $this->data['accessVersion'] = $version;
                $this->updateRawData();
            } )->call($node);
        }
    }

    private static function assertUnchanged(User $user): void
    {
        $current = db()
            ->select('access_version')
            ->from('users')
            ->where('id', $user->id)
            ->forUpdate()
            ->run()
            ->fetchColumn();

        if ($current === false || (int) $current !== $user->accessVersion) {
            throw new AccessChangedException();
        }
    }
}
