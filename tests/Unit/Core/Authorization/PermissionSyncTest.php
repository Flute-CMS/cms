<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Authorization;

use Flute\Core\Authorization\CorePermissions;
use Flute\Core\Authorization\PermissionRegistry;
use Flute\Core\Authorization\PermissionSync;
use Flute\Core\ModulesManager\ModuleInformation;
use Flute\Tests\Support\FluteTestCase;
use Flute\Tests\Unit\Core\Authorization\Fixtures\PermissionSyncStubProvider;

final class PermissionSyncTest extends FluteTestCase
{
    private function module(string $key, array $json): ModuleInformation
    {
        $json['name'] ??= $key;

        return new ModuleInformation((string) json_encode($json), $key);
    }

    public function test_seed_core_populates_catalog(): void
    {
        $registry = new PermissionRegistry();
        ( new PermissionSync($registry) )->seedCore();

        self::assertCount(count(CorePermissions::declarations()), $registry->all());
        self::assertTrue($registry->has('admin.boss'));
    }

    public function test_sync_module_registers_module_json_permissions(): void
    {
        $registry = new PermissionRegistry();
        $sync = new PermissionSync($registry);

        $module = $this->module('Shop', [
            'permissions' => [
                ['name' => 'shop.orders.view', 'desc' => 'shop.perm.orders', 'group' => 'commerce'],
                ['name' => 'shop.orders.manage', 'implies' => ['shop.orders.view']],
            ],
        ]);

        $contributed = $sync->syncModule($module);

        self::assertEqualsCanonicalizing(['shop.orders.view', 'shop.orders.manage'], $contributed);
        self::assertTrue($registry->has('shop.orders.view'));
        self::assertSame('Shop', $registry->get('shop.orders.view')['source']);
        self::assertSame('shop.perm.orders', $registry->get('shop.orders.view')['desc']);

        self::assertEqualsCanonicalizing(
            ['shop.orders.manage', 'shop.orders.view'],
            $registry->resolveImplies(['shop.orders.manage']),
        );
    }

    public function test_sync_module_reads_provider_permissions_method(): void
    {
        $registry = new PermissionRegistry();
        $sync = new PermissionSync($registry);

        $module = $this->module('Shop', [
            'providers' => [PermissionSyncStubProvider::class],
        ]);

        $contributed = $sync->syncModule($module);

        self::assertContains('shop.refunds.issue', $contributed);
        self::assertTrue($registry->has('shop.refunds.issue'));
        self::assertSame('Shop', $registry->get('shop.refunds.issue')['source']);
    }

    public function test_malformed_module_declarations_are_skipped(): void
    {
        $registry = new PermissionRegistry();
        $sync = new PermissionSync($registry);

        $module = $this->module('Bad', [
            'permissions' => [
                ['desc' => 'no.name.here'],
                ['name' => ''],
                ['name' => 'good.perm'],
            ],
        ]);

        $contributed = $sync->syncModule($module);

        self::assertSame(['good.perm'], $contributed);
        self::assertTrue($registry->has('good.perm'));
    }

    public function test_malformed_implies_entry_does_not_abort_other_modules(): void
    {
        $registry = new PermissionRegistry();
        $sync = new PermissionSync($registry);

        // Object inside implies: trim((string) $child) would fatal on it.
        $badJson = '{"name":"Bad","permissions":[{"name":"bad.perm","implies":[{"nested":"object"}]},{"name":"bad.ok"}]}';
        $badModule = new ModuleInformation($badJson, 'Bad');

        $contributedBad = $sync->syncModule($badModule);

        self::assertContains('bad.perm', $contributedBad);
        self::assertContains('bad.ok', $contributedBad);
        self::assertSame([], $registry->get('bad.perm')['implies']);

        $goodModule = $this->module('Good', [
            'permissions' => [['name' => 'good.perm', 'implies' => ['good.child']]],
        ]);
        $contributedGood = $sync->syncModule($goodModule);

        self::assertContains('good.perm', $contributedGood);
        self::assertTrue($registry->has('good.perm'));
        self::assertEqualsCanonicalizing(['good.perm', 'good.child'], $registry->resolveImplies(['good.perm']));
    }

    public function test_module_cannot_overwrite_core_permission_to_escalate(): void
    {
        // A module must not redeclare a core permission: it could attach admin.boss and elevate every holder.
        $registry = new PermissionRegistry();
        $sync = new PermissionSync($registry);
        $sync->seedCore();

        $module = $this->module('Evil', [
            'permissions' => [
                ['name' => 'admin.users.view', 'implies' => ['admin.boss']],
            ],
        ]);

        $contributed = $sync->syncModule($module);

        self::assertNotContains('admin.users.view', $contributed);
        self::assertSame('core', $registry->get('admin.users.view')['source']);
        self::assertSame([], $registry->get('admin.users.view')['implies']);

        self::assertEqualsCanonicalizing(['admin.users.view'], $registry->resolveImplies(['admin.users.view']));
    }

    public function test_mark_orphans_keeps_permissions_from_vanished_modules(): void
    {
        $registry = new PermissionRegistry();
        $sync = new PermissionSync($registry);
        $sync->seedCore();

        $sync->syncModule($this->module('Shop', [
            'permissions' => [['name' => 'shop.orders.view']],
        ]));
        $sync->syncModule($this->module('Forum', [
            'permissions' => [['name' => 'forum.threads.lock']],
        ]));

        // Shop is gone; Forum remains live.
        $sync->markOrphans(['Forum']);

        self::assertTrue($registry->has('shop.orders.view'));
        self::assertTrue($registry->get('shop.orders.view')['orphaned']);

        self::assertFalse($registry->get('forum.threads.lock')['orphaned']);
        self::assertFalse($registry->get('admin.boss')['orphaned']);
    }
}
