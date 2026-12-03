<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Database;

use Cycle\ORM\SchemaInterface;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\User;
use Flute\Tests\Support\FluteTestCase;
use ReflectionClass;

/**
 * Edited entities always reach the stored schema; roles that a recompile lost are kept.
 */
final class SchemaOverlayTest extends FluteTestCase
{
    public function test_an_edited_entity_lands_while_lost_roles_are_kept(): void
    {
        $edited = (int) filemtime((string) ( new ReflectionClass(User::class) )->getFileName());
        $entry = static fn(string $class, string $mark): array => [SchemaInterface::ENTITY => $class, 'mark' => $mark];

        $trusted = [
            'user' => $entry(User::class, 'old'),
            'role' => $entry(Role::class, 'old'),
            'foreign' => $entry('Vendor\\Gone\\Entity', 'old'),
        ];
        $fresh = [
            'user' => $entry(User::class, 'new'),
            'role' => $entry(Role::class, 'new'),
            'added' => $entry(Role::class, 'new'),
        ];

        $merged = DatabaseConnection::overlayEditedEntities($trusted, $fresh, $edited - 1);
        self::assertSame('new', $merged['user']['mark'], 'the entity file is newer than the stored schema');
        self::assertSame('old', $merged['foreign']['mark'], 'a role the build lost is kept');
        self::assertSame('new', $merged['added']['mark']);

        $later = max($edited, (int) filemtime((string) ( new ReflectionClass(Role::class) )->getFileName())) + 1;
        $stale = DatabaseConnection::overlayEditedEntities($trusted, $fresh, $later);
        self::assertSame('old', $stale['user']['mark'], 'files older than the stored schema do not overwrite it');
        self::assertSame('old', $stale['role']['mark']);
    }
}
