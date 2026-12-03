<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Permissions;

use Flute\Core\Authorization\CorePermissions;
use Flute\Core\Authorization\PermissionRegistry;
use Flute\Tests\Support\FluteTestCase;

/**
 * CorePermissions is the source of truth for existing permissions: the seeder upserts DB rows from it.
 */
final class CorePermissionCatalogTest extends FluteTestCase
{
    public function test_core_declarations_are_unique(): void
    {
        $coreNames = array_map(static fn(array $d): string => $d['name'], CorePermissions::declarations());

        self::assertSame(
            array_values(array_unique($coreNames)),
            $coreNames,
            'Core permission catalog must not contain duplicate names.',
        );
    }

    public function test_core_descriptions_match_legacy_translation_keys(): void
    {
        // Legacy keys are "permissions.{name}"; the registry must keep them.
        foreach (CorePermissions::declarations() as $decl) {
            self::assertSame(
                'permissions.' . $decl['name'],
                $decl['desc'],
                "Description key for {$decl['name']} must stay permissions.{$decl['name']}",
            );
        }
    }

    public function test_only_tiered_read_write_permissions_declare_implies(): void
    {
        // Write permissions of read/write tiers imply their '.view' sibling; untiered ones imply nothing.
        foreach (CorePermissions::declarations() as $decl) {
            if (str_ends_with($decl['name'], '.view')) {
                self::assertSame([], $decl['implies'], "Read-tier permission {$decl['name']} must not declare implies");

                continue;
            }

            self::assertContains(
                $decl['implies'],
                [[], [$decl['name'] . '.view']],
                "Core permission {$decl['name']} must declare either no implies or only its own .view sibling",
            );
        }
    }

    public function test_seeded_registry_has_every_declared_permission(): void
    {
        $registry = new PermissionRegistry();
        $registry->registerMany(CorePermissions::declarations());

        foreach (CorePermissions::declarations() as $decl) {
            self::assertTrue($registry->has($decl['name']), "Registry missing core permission: {$decl['name']}");
        }
    }
}
