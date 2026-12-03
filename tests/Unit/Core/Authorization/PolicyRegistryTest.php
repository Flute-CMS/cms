<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Authorization;

use Flute\Core\Authorization\PolicyRegistry;
use Flute\Tests\Support\FluteTestCase;
use Flute\Tests\Unit\Core\Authorization\Fixtures\RegistryStubChildPolicy;
use Flute\Tests\Unit\Core\Authorization\Fixtures\RegistryStubChildRecord;
use Flute\Tests\Unit\Core\Authorization\Fixtures\RegistryStubPolicy;
use Flute\Tests\Unit\Core\Authorization\Fixtures\RegistryStubRecord;

final class PolicyRegistryTest extends FluteTestCase
{
    public function test_resolves_policy_registered_for_exact_class(): void
    {
        $registry = new PolicyRegistry();
        $registry->register(RegistryStubRecord::class, RegistryStubPolicy::class);

        self::assertTrue($registry->has(RegistryStubRecord::class));
        self::assertInstanceOf(RegistryStubPolicy::class, $registry->policyFor(new RegistryStubRecord()));
    }

    public function test_falls_back_to_parent_class_policy(): void
    {
        $registry = new PolicyRegistry();
        $registry->register(RegistryStubRecord::class, RegistryStubPolicy::class);

        self::assertInstanceOf(RegistryStubPolicy::class, $registry->policyFor(new RegistryStubChildRecord()));
    }

    public function test_get_returns_exact_mapping_without_parent_walk(): void
    {
        $registry = new PolicyRegistry();
        $registry->register('\\' . RegistryStubRecord::class, RegistryStubPolicy::class);

        self::assertSame(RegistryStubPolicy::class, $registry->get(RegistryStubRecord::class));
        self::assertNull($registry->get(RegistryStubChildRecord::class));
        self::assertSame([RegistryStubRecord::class => RegistryStubPolicy::class], $registry->all());
    }

    public function test_exact_class_policy_wins_over_parent_class_policy(): void
    {
        $registry = new PolicyRegistry();
        $registry->register(RegistryStubRecord::class, RegistryStubPolicy::class);
        $registry->register(RegistryStubChildRecord::class, RegistryStubChildPolicy::class);

        self::assertInstanceOf(RegistryStubChildPolicy::class, $registry->policyFor(new RegistryStubChildRecord()));
        self::assertInstanceOf(RegistryStubPolicy::class, $registry->policyFor(new RegistryStubRecord()));
    }

    public function test_returns_null_when_no_policy_registered(): void
    {
        $registry = new PolicyRegistry();

        self::assertNull($registry->policyFor(new RegistryStubRecord()));
        self::assertFalse($registry->has(RegistryStubRecord::class));
    }

    public function test_policy_instance_is_cached_and_register_resets_the_cache(): void
    {
        $registry = new PolicyRegistry();
        $registry->register(RegistryStubRecord::class, RegistryStubPolicy::class);

        $record = new RegistryStubRecord();

        self::assertSame($registry->policyFor($record), $registry->policyFor($record));

        $registry->register(RegistryStubRecord::class, RegistryStubChildPolicy::class);

        self::assertInstanceOf(RegistryStubChildPolicy::class, $registry->policyFor($record));
    }

    public function test_leading_backslashes_are_normalized(): void
    {
        $registry = new PolicyRegistry();
        $registry->register('\\' . RegistryStubRecord::class, '\\' . RegistryStubPolicy::class);

        self::assertTrue($registry->has(RegistryStubRecord::class));
        self::assertInstanceOf(RegistryStubPolicy::class, $registry->policyFor(new RegistryStubRecord()));
    }

    public function test_ability_method_takes_last_segment_and_camelizes(): void
    {
        self::assertSame('edit', PolicyRegistry::abilityMethod('users.edit'));
        self::assertSame('delete', PolicyRegistry::abilityMethod('admin.users.delete'));
        self::assertSame('assignRoles', PolicyRegistry::abilityMethod('users.assign-roles'));
        self::assertSame('assignRoles', PolicyRegistry::abilityMethod('users.assign_roles'));
        self::assertSame('view', PolicyRegistry::abilityMethod('view'));
    }
}
