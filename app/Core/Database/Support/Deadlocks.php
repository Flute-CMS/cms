<?php

declare(strict_types = 1);

namespace Flute\Core\Database\Support;

use Cycle\Database\DatabaseInterface;
use PDOException;
use Throwable;

/**
 * A transaction the database may turn away because two writers met — run again.
 * Nothing of a turned-away transaction is written, so the work simply starts over.
 */
final class Deadlocks
{
    /**
     * 1213 deadlock, 1205 lock wait ran out, 1020 a row read earlier was changed before it
     * was locked, 1305 the savepoint of a nested transaction gone with the one a deadlock ended.
     */
    private const CODES = [1213, 1205, 1020, 1305];

    /**
     * Inside an outer transaction the work runs once: only the outermost one can start over.
     *
     * @template T
     * @param callable(): T $work everything it writes, and nothing it cannot repeat (mail, HTTP)
     * @return T
     */
    public static function retried(callable $work, int $attempts = 4, ?DatabaseInterface $db = null): mixed
    {
        $db ??= db();

        return self::again(static fn(): mixed => $db->transaction($work), $attempts, $db);
    }

    /**
     * Work that is a transaction by itself — one statement in autocommit, or work that opens its own — run again.
     * A statement turned away in autocommit took nothing else with it, so no transaction is opened around it.
     *
     * @template T
     * @param callable(): T $work
     * @return T
     */
    public static function again(callable $work, int $attempts = 4, ?DatabaseInterface $db = null): mixed
    {
        $db ??= db();
        if ($db->getDriver()->getTransactionLevel() > 0) {
            $attempts = 1;
        }

        for ($attempt = 1;; $attempt++) {
            try {
                return $work();
            } catch (Throwable $e) {
                if ($attempt >= $attempts || !self::met($e)) {
                    throw $e;
                }
                usleep(random_int(20_000, 80_000) * $attempt);
            }
        }
    }

    /** By the driver's code, never by the wording of the message. */
    public static function met(Throwable $e): bool
    {
        for ($cause = $e; $cause !== null; $cause = $cause->getPrevious()) {
            if ($cause instanceof PDOException && in_array((int) ( $cause->errorInfo[1] ?? 0 ), self::CODES, true)) {
                return true;
            }
        }

        return false;
    }
}
