<?php

use Cycle\ORM\EntityManager;
use Cycle\ORM\ORM;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\DatabaseManager;

if (!function_exists('dbal')) {
    function dbal(): \Cycle\Database\DatabaseManager
    {
        static $instance = null;

        if ($instance === null) {
            $instance = app(DatabaseManager::class)->getDbal();
        }

        return $instance;
    }
}

if (!function_exists('db')) {
    /**
     * Cycle's DBAL always hands out the concrete Database (variadic `select()`, `Table` with `select()`).
     *
     * @return \Cycle\Database\Database
     */
    function db(string $connection = 'default'): \Cycle\Database\DatabaseInterface
    {
        static $database = null;

        if ($database === null) {
            $database = app(DatabaseManager::class);
        }

        return $database->database($connection);
    }
}

if (!function_exists('orm')) {
    /**
     * Early bootstrap (installer) may not have ORM ready yet — resolve lazily.
     */
    function orm(): ORM
    {
        static $orm = null;

        if ($orm === null) {
            $dbConn = app(DatabaseConnection::class);

            $orm = $dbConn->getOrm();
        }

        return $orm;
    }
}

if (!function_exists('orm_release')) {
    /**
     * Between units of work in one long process (a scheduled task, a batch, a worker request): the identity map and
     * the prepared statements a driver keeps per distinct SQL text would otherwise grow without bound.
     */
    function orm_release(): void
    {
        orm()->getHeap()->clean();

        foreach (dbal()->getDrivers() as $driver) {
            if ($driver instanceof \Cycle\Database\Driver\Driver) {
                $driver->clearCache();
            }
        }
    }
}

if (!function_exists('ormdb')) {
    function ormdb(string $entity): \Cycle\Database\DatabaseInterface
    {
        return orm()->getSource($entity)->getDatabase();
    }
}

if (!function_exists('rep')) {
    /**
     * @template T of object
     * @param class-string<T>|T $entity
     * @return \Cycle\ORM\Select\Repository<T>
     */
    function rep(string|object $entity): \Cycle\ORM\Select\Repository
    {
        $repository = orm()->getRepository($entity);

        if (!$repository instanceof \Cycle\ORM\Select\Repository) {
            throw new LogicException($repository::class . ' does not extend ' . \Cycle\ORM\Select\Repository::class);
        }

        return $repository;
    }
}

if (!function_exists('transaction')) {
    /**
     * Run entity in transaction
     *
     * @param object|array $entity
     * @param string $operation The operation to be performed (persist, delete).
     * @param bool $cascade
     *
     * @return EntityManager
     * @throws InvalidArgumentException If an unsupported operation is specified.
     */
    function transaction($entity, string $operation = 'persist', bool $cascade = true): EntityManager
    {
        /** @var ORM $orm */
        $orm = orm();

        $transaction = new EntityManager($orm);

        if (!is_array($entity)) {
            $entity = [$entity];
        }

        foreach ($entity as $key => $value) {
            switch ($operation) {
                case 'persist':
                    $transaction->persist($value, $cascade);
                    break;
                case 'persistState':
                    $transaction->persistState($value, $cascade);
                    break;
                case 'delete':
                    $transaction->delete($value, $cascade);
                    break;
                case 'run':
                    $transaction->run();
                    break;
                case 'clean':
                    $transaction->clean();
                    break;
                default:
                    throw new InvalidArgumentException('Unsupported operation: ' . $operation);
            }
        }

        return $transaction;
    }
}
