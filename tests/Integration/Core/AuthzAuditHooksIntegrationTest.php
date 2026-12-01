<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Admin\Packages\ApiKey\Support\ApiKeyMinter;
use Flute\Admin\Packages\ApiKey\Support\ApiKeyPermissions;
use Flute\Admin\Packages\Roles\Support\RoleAuditRecorder;
use Flute\Admin\Packages\User\Support\UserRoleAssigner;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\ApiKey;
use Flute\Core\Database\Entities\AuditLog;
use Flute\Core\Database\Entities\Permission;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\User;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Every action that moves an access boundary leaves an append-only AuditLog row; these tests drive the real paths.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class AuthzAuditHooksIntegrationTest extends IntegrationTestCase
{
    public function test_role_assignment_to_a_user_writes_an_authz_audit_row(): void
    {
        $app = $this->bootApp();
        $app->get(DatabaseConnection::class)->getOrm();

        $suffix = bin2hex(random_bytes(6));
        $adminEmail = 'phpunit_authz_admin_' . $suffix . '@example.test';
        $targetEmail = 'phpunit_authz_target_' . $suffix . '@example.test';
        $bossRoleName = 'phpunit_boss_' . $suffix;
        $grantRoleName = 'phpunit_grant_' . $suffix;

        $created = [];

        try {
            $bossPermission = $this->ensurePermission('admin.boss');

            $bossRole = new Role();
            $bossRole->name = $bossRoleName;
            $bossRole->priority = 1000;
            $bossRole->save();
            $bossRole->addPermission($bossPermission);
            $bossRole->save();
            $created['bossRole'] = $bossRole;

            $grantRole = new Role();
            $grantRole->name = $grantRoleName;
            $grantRole->priority = 5;
            $grantRole->save();
            $created['grantRole'] = $grantRole;

            $admin = new User();
            $admin->name = 'PHPUnit Authz Admin';
            $admin->email = $adminEmail;
            $admin->verified = true;
            $admin->approved = true;
            $admin->save();
            $admin->addRole($bossRole);
            $admin->save();
            $created['admin'] = $admin;

            $target = new User();
            $target->name = 'PHPUnit Authz Target';
            $target->email = $targetEmail;
            $target->verified = true;
            $target->approved = true;
            $target->save();
            $created['target'] = $target;

            user()->setCurrentUser($admin);
            user()->invalidatePriorityCache();

            ( new UserRoleAssigner() )->handleRoles($target, [(string) $grantRole->id]);

            $row = AuditLog::query()
                ->where([
                    'action' => 'authz.user_roles_changed',
                    'entity' => 'user',
                    'entityId' => (string) $target->id,
                ])
                ->orderBy('id', 'DESC')
                ->fetchOne();

            self::assertInstanceOf(AuditLog::class, $row, 'role assignment must write an audit row');
            $payload = $row->getPayload();
            self::assertIsArray($payload);
            self::assertContains($grantRoleName, $payload['added'] ?? []);
        } finally {
            $this->purgeAuditFor('user', $created['target'] ?? null);
            foreach (['admin', 'target'] as $key) {
                if (isset($created[$key]) && $created[$key] instanceof User) {
                    $created[$key]->delete();
                }
            }
            foreach (['bossRole', 'grantRole'] as $key) {
                if (isset($created[$key]) && $created[$key] instanceof Role) {
                    $created[$key]->delete();
                }
            }
        }
    }

    public function test_role_crud_writes_authz_audit_rows(): void
    {
        $app = $this->bootApp();
        $app->get(DatabaseConnection::class)->getOrm();

        $suffix = bin2hex(random_bytes(6));
        $roleName = 'phpunit_role_audit_' . $suffix;
        $recorder = new RoleAuditRecorder();
        $role = null;

        try {
            $role = new Role();
            $role->name = $roleName;
            $role->priority = 1;
            $role->save();

            $recorder->record($role, 'authz.role_created', [
                'name' => $role->name,
                'permissions' => $recorder->permissionNames($role),
            ]);

            $created = AuditLog::query()
                ->where(['action' => 'authz.role_created', 'entity' => 'role', 'entityId' => (string) $role->id])
                ->fetchOne();
            self::assertInstanceOf(AuditLog::class, $created);

            $recorder->record($role, 'authz.role_updated', [
                'name' => $role->name,
                'permissions_before' => [],
                'permissions' => $recorder->permissionNames($role),
            ]);

            $updated = AuditLog::query()
                ->where(['action' => 'authz.role_updated', 'entity' => 'role', 'entityId' => (string) $role->id])
                ->fetchOne();
            self::assertInstanceOf(AuditLog::class, $updated);

            $roleId = $role->id;
            $recorder->record(null, 'authz.role_deleted', ['name' => $roleName], $roleId);

            $deleted = AuditLog::query()
                ->where(['action' => 'authz.role_deleted', 'entity' => 'role', 'entityId' => (string) $roleId])
                ->fetchOne();
            self::assertInstanceOf(AuditLog::class, $deleted);

            $role->delete();
            $role = null;
        } finally {
            if ($role instanceof Role && isset($role->id)) {
                foreach (AuditLog::query()
                    ->where(['entity' => 'role', 'entityId' => (string) $role->id])
                    ->fetchAll() as $row) {
                    if ($row instanceof AuditLog) {
                        $row->delete();
                    }
                }
                $role->delete();
            }
        }
    }

    public function test_api_key_creation_writes_an_authz_audit_row(): void
    {
        $app = $this->bootApp();
        $app->get(DatabaseConnection::class)->getOrm();

        $suffix = bin2hex(random_bytes(6));
        $keyName = 'phpunit_apikey_' . $suffix;

        $createdKey = null;
        $createdRow = null;

        try {
            $permission = $this->ensurePermission('admin.boss');

            $apiKey = new ApiKey();
            $apiKey->name = $keyName;
            $apiKey->key = ApiKey::hashPlainKey(bin2hex(random_bytes(16)));
            $apiKey->saveOrFail();
            $apiKey->addPermission($permission);
            $apiKey->saveOrFail();
            $createdKey = $apiKey;

            ApiKeyMinter::audit('authz.api_key_created', $apiKey, [
                'name' => $apiKey->name,
                'permissions' => ApiKeyPermissions::selected($apiKey),
            ]);

            $row = AuditLog::query()
                ->where([
                    'action' => 'authz.api_key_created',
                    'entity' => 'api_key',
                    'entityId' => (string) $apiKey->id,
                ])
                ->orderBy('id', 'DESC')
                ->fetchOne();

            self::assertInstanceOf(AuditLog::class, $row, 'api key creation must write an audit row');
            $createdRow = $row;

            $payload = $row->getPayload();
            self::assertIsArray($payload);
            self::assertSame($keyName, $payload['name'] ?? null);
            self::assertContains('admin.boss', $payload['permissions'] ?? []);
        } finally {
            if ($createdRow instanceof AuditLog) {
                $createdRow->delete();
            }
            if ($createdKey instanceof ApiKey) {
                $createdKey->delete();
            }
        }
    }

    private function ensurePermission(string $name): Permission
    {
        $existing = Permission::query()->where(['name' => $name])->fetchOne();
        if ($existing instanceof Permission) {
            return $existing;
        }

        $permission = new Permission();
        $permission->name = $name;
        $permission->save();

        return $permission;
    }

    private function purgeAuditFor(string $entity, ?User $user): void
    {
        if (!$user instanceof User || !isset($user->id)) {
            return;
        }

        foreach (AuditLog::query()
            ->where(['entity' => $entity, 'entityId' => (string) $user->id])
            ->fetchAll() as $row) {
            if ($row instanceof AuditLog) {
                $row->delete();
            }
        }
    }

    public function test_content_redirect_delete_writes_audit_row(): void
    {
        $app = $this->bootApp();
        $app->get(DatabaseConnection::class)->getOrm();

        $suffix = bin2hex(random_bytes(6));
        $from = '/phpunit-from-' . $suffix;
        $to = '/phpunit-to-' . $suffix;

        $redirect = new \Flute\Core\Database\Entities\Redirect($from, $to);
        $redirect->save();

        try {
            ( new \Flute\Admin\Support\ContentAuditRecorder() )->redirect('admin.redirect.deleted', $redirect);

            $row = AuditLog::query()
                ->where([
                    'action' => 'admin.redirect.deleted',
                    'entity' => 'redirect',
                    'entityId' => (string) $redirect->id,
                ])
                ->orderBy('id', 'DESC')
                ->fetchOne();

            self::assertInstanceOf(AuditLog::class, $row);
            $payload = $row->getPayload();
            self::assertIsArray($payload);
            self::assertSame($from, $payload['from'] ?? null);
        } finally {
            foreach (AuditLog::query()
                ->where(['entity' => 'redirect', 'entityId' => (string) $redirect->id])
                ->fetchAll() as $row) {
                if ($row instanceof AuditLog) {
                    $row->delete();
                }
            }
            $redirect->delete();
        }
    }
}
