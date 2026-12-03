<?php

declare(strict_types = 1);

namespace Flute\Core\Database\Support;

use Cycle\Database\Database;
use Cycle\Database\DatabaseInterface;
use Cycle\Database\DatabaseProviderInterface;
use Cycle\Database\Driver\Driver;

/**
 * Compiles the ORM schema from entity attributes only: reading the live structure first changes nothing and costs about two thousand queries.
 */
final class DeclaredSchemaDatabases implements DatabaseProviderInterface
{
    /** @var array<string, DatabaseInterface> */
    private array $databases = [];

    public function __construct(
        private readonly DatabaseProviderInterface $databaseProvider,
    ) {
    }

    public function database(?string $database = null): DatabaseInterface
    {
        $live = $this->databaseProvider->database($database);
        $driver = $live->getDriver(DatabaseInterface::WRITE);

        return $this->databases[$live->getName()] ??= new Database(
            $live->getName(),
            $live->getPrefix(),
            $driver instanceof Driver ? $driver->withoutSchemaIntrospection() : $driver,
        );
    }
}
