<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Cycle\Database\DatabaseProviderInterface;
use Cycle\Database\Driver\Driver;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Support\DeclaredSchemaDatabases;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Psr\Log\AbstractLogger;

/**
 * The schema compiles from entity attributes without reading the table; migration diffs do read it.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class DeclaredSchemaCompileTest extends IntegrationTestCase
{
    public function test_compile_reads_no_structure_and_matches_live_compile(): void
    {
        $app = $this->bootApp();
        /** @var DatabaseConnection $connection */
        $connection = $app->get(DatabaseConnection::class);
        $locator = ( new \ReflectionMethod($connection, 'getClassLocator') )->invoke($connection);

        $driver = dbal()->database()->getDriver();
        $log = new class extends AbstractLogger {
            /** @var list<string> */
            public array $queries = [];

            public function log($level, \Stringable|string $message, array $context = []): void
            {
                $this->queries[] = (string) $message;
            }
        };
        self::assertInstanceOf(Driver::class, $driver);
        $driver->setLogger($log);

        $declared = $connection->compileSchema($locator);
        $structureReads = array_filter(
            $log->queries,
            static fn(string $sql): bool => (
                preg_match('/information_schema|SHOW (FULL )?(COLUMNS|INDEXES|TABLES)/i', $sql) === 1
            ),
        );
        self::assertSame([], array_values($structureReads));

        $dbal = new \ReflectionProperty($connection, 'dbal');
        /** @var DatabaseProviderInterface $live */
        $live = $dbal->getValue($connection);
        self::assertNotInstanceOf(DeclaredSchemaDatabases::class, $live, 'only the compile wraps the databases');

        $fromLive = ( new \Cycle\Schema\Compiler() )->compile(
            new \Cycle\Schema\Registry($live),
            $this->generators($locator),
        );
        $fromDeclared = ( new \Cycle\Schema\Compiler() )->compile(
            new \Cycle\Schema\Registry(new DeclaredSchemaDatabases($live)),
            $this->generators($locator),
        );
        self::assertSame(serialize($fromLive), serialize($fromDeclared));
        self::assertSame(array_keys($fromLive), array_keys($declared));
    }

    /** @return list<\Cycle\Schema\GeneratorInterface> */
    private function generators(\Spiral\Tokenizer\ClassLocator $locator): array
    {
        return [
            new \Cycle\Schema\Generator\ResetTables(),
            new \Cycle\Annotated\Embeddings(new \Cycle\Annotated\Locator\TokenizerEmbeddingLocator($locator)),
            new \Cycle\Annotated\Entities(new \Cycle\Annotated\Locator\TokenizerEntityLocator($locator)),
            new \Cycle\Annotated\TableInheritance(),
            new \Cycle\Annotated\MergeColumns(),
            new \Cycle\Schema\Generator\GenerateRelations(),
            new \Cycle\Schema\Generator\GenerateModifiers(),
            new \Cycle\Schema\Generator\ValidateEntities(),
            new \Cycle\Schema\Generator\RenderTables(),
            new \Cycle\Schema\Generator\RenderRelations(),
            new \Cycle\Schema\Generator\RenderModifiers(),
            new \Cycle\Schema\Generator\ForeignKeys(),
            new \Cycle\Annotated\MergeIndexes(),
            new \Flute\Core\Database\Support\StripOrphanRelationColumns(),
            new \Cycle\Schema\Generator\GenerateTypecast(),
        ];
    }
}
