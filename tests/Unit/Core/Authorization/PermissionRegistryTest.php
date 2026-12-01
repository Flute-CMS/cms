<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Authorization;

use Flute\Core\Authorization\CorePermissions;
use Flute\Core\Authorization\PermissionRegistry;
use Flute\Tests\Support\FluteTestCase;

final class PermissionRegistryTest extends FluteTestCase
{
    public function test_register_stores_declaration_with_derived_defaults(): void
    {
        $registry = new PermissionRegistry();
        $registry->register(['name' => 'admin.users.view']);

        self::assertTrue($registry->has('admin.users.view'));

        $decl = $registry->get('admin.users.view');
        self::assertSame('admin.users.view', $decl['name']);
        self::assertSame('permissions.admin.users.view', $decl['desc']);
        self::assertSame('admin', $decl['group']);
        self::assertSame([], $decl['implies']);
        self::assertSame('core', $decl['source']);
        self::assertFalse($decl['orphaned']);
    }

    public function test_register_keeps_explicit_desc_group_and_source(): void
    {
        $registry = new PermissionRegistry();
        $registry->register([
            'name' => 'shop.orders.view',
            'desc' => 'shop.perm.orders',
            'group' => 'commerce',
            'source' => 'Shop',
        ]);

        $decl = $registry->get('shop.orders.view');
        self::assertSame('shop.perm.orders', $decl['desc']);
        self::assertSame('commerce', $decl['group']);
        self::assertSame('Shop', $decl['source']);
    }

    public function test_register_ignores_empty_name(): void
    {
        $registry = new PermissionRegistry();
        $registry->register(['name' => '   ']);
        $registry->register(['desc' => 'no.name']);

        self::assertSame([], $registry->all());
    }

    public function test_last_writer_wins_on_duplicate_name(): void
    {
        $registry = new PermissionRegistry();
        $registry->register(['name' => 'admin', 'group' => 'a']);
        $registry->register(['name' => 'admin', 'group' => 'b']);

        self::assertSame('b', $registry->get('admin')['group']);
    }

    public function test_resolve_implies_defaults_to_identity(): void
    {
        $registry = new PermissionRegistry();
        $registry->register(['name' => 'admin.users']);
        $registry->register(['name' => 'admin.roles']);

        self::assertEqualsCanonicalizing(
            ['admin.users', 'admin.roles'],
            $registry->resolveImplies(['admin.users', 'admin.roles']),
        );
    }

    public function test_resolve_implies_for_unregistered_name_is_identity(): void
    {
        $registry = new PermissionRegistry();

        self::assertSame(['totally.unknown'], $registry->resolveImplies(['totally.unknown']));
    }

    public function test_resolve_implies_expands_transitively(): void
    {
        $registry = new PermissionRegistry();
        $registry->register(['name' => 'admin.users', 'implies' => ['admin.users.view']]);
        $registry->register(['name' => 'admin.users.view', 'implies' => ['admin.users.read']]);
        $registry->register(['name' => 'admin.users.read']);

        $resolved = $registry->resolveImplies(['admin.users']);

        self::assertEqualsCanonicalizing(['admin.users', 'admin.users.view', 'admin.users.read'], $resolved);
    }

    public function test_resolve_implies_is_cycle_safe(): void
    {
        $registry = new PermissionRegistry();
        $registry->register(['name' => 'a', 'implies' => ['b']]);
        $registry->register(['name' => 'b', 'implies' => ['c']]);
        $registry->register(['name' => 'c', 'implies' => ['a']]);

        self::assertEqualsCanonicalizing(['a', 'b', 'c'], $registry->resolveImplies(['a']));
    }

    public function test_self_implication_is_dropped(): void
    {
        $registry = new PermissionRegistry();
        $registry->register(['name' => 'a', 'implies' => ['a', 'b']]);
        $registry->register(['name' => 'b']);

        self::assertSame(['b'], $registry->get('a')['implies']);
        self::assertEqualsCanonicalizing(['a', 'b'], $registry->resolveImplies(['a']));
    }

    public function test_groups_buckets_names_by_group(): void
    {
        $registry = new PermissionRegistry();
        $registry->register(['name' => 'admin.users', 'group' => 'admin']);
        $registry->register(['name' => 'admin.roles', 'group' => 'admin']);
        $registry->register(['name' => 'builder.pages.edit', 'group' => 'builder']);

        $groups = $registry->groups();

        self::assertEqualsCanonicalizing(['admin.users', 'admin.roles'], $groups['admin']);
        self::assertSame(['builder.pages.edit'], $groups['builder']);
    }

    public function test_mark_orphaned_keeps_permission(): void
    {
        $registry = new PermissionRegistry();
        $registry->register(['name' => 'shop.orders.view', 'source' => 'Shop']);

        $registry->markOrphaned('shop.orders.view');

        self::assertTrue($registry->has('shop.orders.view'));
        self::assertTrue($registry->get('shop.orders.view')['orphaned']);
    }

    public function test_register_again_clears_orphaned_flag(): void
    {
        $registry = new PermissionRegistry();
        $registry->register(['name' => 'shop.orders.view', 'source' => 'Shop']);
        $registry->markOrphaned('shop.orders.view');

        $registry->register(['name' => 'shop.orders.view', 'source' => 'Shop']);

        self::assertFalse($registry->get('shop.orders.view')['orphaned']);
    }

    public function test_non_core_source_cannot_imply_core_permission(): void
    {
        $registry = new PermissionRegistry();
        // Core catalog is seeded first in the real wiring; mirror that here.
        $registry->registerMany(CorePermissions::declarations());

        // A module must not escalate into core rights through implies.
        $registry->register([
            'name' => 'mymod.view',
            'source' => 'MyMod',
            'implies' => ['admin.boss', 'admin.users', 'mymod.read'],
        ]);

        self::assertSame(['mymod.read'], $registry->get('mymod.view')['implies']);

        self::assertEqualsCanonicalizing(['mymod.view', 'mymod.read'], $registry->resolveImplies(['mymod.view']));
    }

    public function test_privileged_core_names_rejected_even_before_core_seeded(): void
    {
        $registry = new PermissionRegistry();

        // Guard holds before the core catalog is seeded.
        $registry->register([
            'name' => 'mymod.view',
            'source' => 'MyMod',
            'implies' => ['admin.boss', 'admin'],
        ]);

        self::assertSame([], $registry->get('mymod.view')['implies']);
    }

    public function test_core_source_may_still_imply_core_permission(): void
    {
        $registry = new PermissionRegistry();
        $registry->registerMany(CorePermissions::declarations());

        $registry->register([
            'name' => 'admin.users',
            'source' => 'core',
            'implies' => ['admin.users.view'],
        ]);

        self::assertSame(['admin.users.view'], $registry->get('admin.users')['implies']);
        self::assertEqualsCanonicalizing(
            ['admin.users', 'admin.users.view'],
            $registry->resolveImplies(['admin.users']),
        );
    }

    public function test_register_many_with_core_catalog(): void
    {
        $registry = new PermissionRegistry();
        $registry->registerMany(CorePermissions::declarations());

        self::assertTrue($registry->has('admin.boss'));
        self::assertSame('admin', $registry->get('admin.boss')['group']);
        self::assertTrue($registry->has('sections.edit'));
        self::assertSame('sections', $registry->get('sections.edit')['group']);

        // admin.users is a tiered domain: its write permission implies .view.
        self::assertSame(['admin.users', 'admin.users.view'], $registry->resolveImplies(['admin.users']));
    }

    public function test_a_permission_is_sensitive_on_its_own_or_through_what_it_implies(): void
    {
        $registry = new PermissionRegistry();
        $registry->registerMany([
            ['name' => 'admin.example', 'source' => 'Example', 'implies' => ['admin.example.orders']],
            ['name' => 'admin.example.orders', 'source' => 'Example', 'implies' => ['admin.example.refund']],
            ['name' => 'admin.example.refund', 'source' => 'Example', 'sensitive' => true],
            ['name' => 'admin.example.view', 'source' => 'Example'],
        ]);

        self::assertTrue($registry->isSensitive('admin.example.refund'));
        self::assertTrue($registry->isSensitive('admin.example'));
        self::assertFalse($registry->isSensitive('admin.example.view'));
        self::assertFalse($registry->isSensitive('admin.unknown'));
    }
}
