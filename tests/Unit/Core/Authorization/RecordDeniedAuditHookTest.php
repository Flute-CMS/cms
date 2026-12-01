<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Authorization;

use Flute\Core\Authorization\PolicyRegistry;
use Flute\Core\Database\Entities\Permission;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\User;
use Flute\Core\Services\Concerns\UserService\HandlesUserPermissions;
use Flute\Tests\Support\FluteTestCase;
use Flute\Tests\Unit\Core\Authorization\Fixtures\DispatchStubPolicy;
use Flute\Tests\Unit\Core\Authorization\Fixtures\DispatchStubRecord;

require_once __DIR__ . '/../../../../app/Core/Services/UserService.php';

/**
 * Deny path writes one audit row per (actor, ability, entity) window, so an IDOR probe cannot flood the table.
 */
final class RecordDeniedAuditHookTest extends FluteTestCase
{
    public function test_per_record_deny_triggers_a_single_audit_write(): void
    {
        $service = $this->service($this->user(1, 5, ['records.edit']));

        // A registered policy that denies -> deny path must record once.
        self::assertFalse($service->can('records.edit', new DispatchStubRecord()));

        self::assertCount(1, $service->writes);
        self::assertSame('records.edit', $service->writes[0]['ability']);
        self::assertSame(DispatchStubRecord::class, $service->writes[0]['entity']);
    }

    public function test_burst_of_denies_is_deduped_to_one_audit_row_within_window(): void
    {
        $service = $this->service($this->user(1, 5, ['records.edit']));

        $record = new DispatchStubRecord();
        $record->id = 42;

        // Simulate an IDOR probe loop hammering the same record.
        for ($i = 0; $i < 25; $i++) {
            self::assertFalse($service->can('records.edit', $record));
        }

        self::assertCount(1, $service->writes, 'burst on same actor+ability+entity must collapse to one row');
    }

    public function test_id_iterating_probe_collapses_to_one_audit_row(): void
    {
        $service = $this->service($this->user(1, 5, ['records.edit']));

        // Dedupe key omits the id: keying on it would mint a row per probed id.
        for ($id = 1; $id <= 50; $id++) {
            $record = new DispatchStubRecord();
            $record->id = $id;

            self::assertFalse($service->can('records.edit', $record));
        }

        self::assertCount(1, $service->writes, 'an id-iterating probe must collapse to a single audit row');
    }

    public function test_distinct_ability_or_class_audited_separately(): void
    {
        $service = $this->service($this->user(1, 5, ['records.edit', 'records.publish']));

        $record = new DispatchStubRecord();
        $record->id = 1;

        self::assertFalse($service->can('records.edit', $record));
        self::assertFalse($service->can('records.publish', $record));
        self::assertFalse($service->can('records.edit', $record), 'repeat ability is deduped');

        self::assertCount(2, $service->writes, 'each distinct ability gets its own audit row');
    }

    public function test_allowed_record_does_not_emit_a_deny_audit(): void
    {
        $service = $this->service($this->user(1, 5, ['records.edit']));

        $record = new DispatchStubRecord();
        $record->allowed = true;

        self::assertTrue($service->can('records.edit', $record));
        self::assertCount(0, $service->writes, 'a granted record check must not write a deny audit');
    }

    private function service(?User $user): object
    {
        $registry = new PolicyRegistry();
        $registry->register(DispatchStubRecord::class, DispatchStubPolicy::class);

        return new class($user, $registry) {
            use HandlesUserPermissions;

            /** @var array<int,array{ability:string,entity:string,entityId:string|int|null}> */
            public array $writes = [];

            /** @var array<string,bool> in-memory stand-in for the 60s dedupe cache */
            private array $seen = [];

            protected ?User $currentUser;
            protected ?PolicyRegistry $registry;
            protected ?array $permissionsCache = null;
            protected ?array $rolesCache = null;
            protected ?int $highestPriority = null;
            protected bool $permissionFailureLogged = false;
            protected bool $authFailureLogged = false;
            protected bool $triedToLogin = false;

            public function __construct(?User $currentUser, ?PolicyRegistry $registry)
            {
                $this->currentUser = $currentUser;
                $this->registry = $registry;
            }

            public function isLoggedIn(): bool
            {
                return $this->currentUser !== null;
            }

            public function getCurrentUser(): ?User
            {
                return $this->currentUser;
            }

            public function get(int $id, bool $fresh = false, array $with = []): ?User
            {
                return $this->currentUser;
            }

            protected function policyRegistry(): ?PolicyRegistry
            {
                return $this->registry;
            }

            protected function recordDeniedAlreadySeen(string $dedupeKey): bool
            {
                if (isset($this->seen[$dedupeKey])) {
                    return true;
                }

                $this->seen[$dedupeKey] = true;

                return false;
            }

            protected function writeRecordDeniedAudit(
                string $ability,
                string $entityClass,
                string|int|null $entityId,
            ): void {
                $this->writes[] = [
                    'ability' => $ability,
                    'entity' => $entityClass,
                    'entityId' => $entityId,
                ];
            }
        };
    }

    private function user(int $id, int $priority, array $permissions = []): User
    {
        $role = new Role();
        $role->priority = $priority;
        $role->permissions = array_map(static function (string $name): Permission {
            static $pid = 1;

            $permission = new Permission();
            $permission->id = $pid++;
            $permission->name = $name;

            return $permission;
        }, $permissions);

        $user = new User();
        $user->id = $id;
        $user->roles = [$role];

        return $user;
    }
}
