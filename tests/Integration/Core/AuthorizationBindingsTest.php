<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Authorization\AdminAuthorization;
use Flute\Core\Authorization\Policies\RolePolicy;
use Flute\Core\Authorization\Policies\UserPolicy;
use Flute\Core\Authorization\PolicyRegistry;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\User;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class AuthorizationBindingsTest extends IntegrationTestCase
{
    public function test_policy_registry_is_a_container_singleton(): void
    {
        $app = $this->bootApp();

        self::assertTrue($app->has(PolicyRegistry::class));
        self::assertSame($app->get(PolicyRegistry::class), $app->get(PolicyRegistry::class));
    }

    public function test_user_policy_is_registered_for_user_entities(): void
    {
        $app = $this->bootApp();

        /** @var PolicyRegistry $registry */
        $registry = $app->get(PolicyRegistry::class);

        self::assertTrue($registry->has(User::class));
        self::assertInstanceOf(UserPolicy::class, $registry->policyFor(new User()));
    }

    public function test_role_policy_is_registered_for_role_entities(): void
    {
        $app = $this->bootApp();

        /** @var PolicyRegistry $registry */
        $registry = $app->get(PolicyRegistry::class);

        self::assertTrue($registry->has(Role::class));
        self::assertInstanceOf(RolePolicy::class, $registry->policyFor(new Role()));
    }

    public function test_admin_authorization_gate_is_resolvable(): void
    {
        $app = $this->bootApp();

        self::assertTrue($app->has(AdminAuthorization::class));
        self::assertInstanceOf(AdminAuthorization::class, $app->get(AdminAuthorization::class));
    }
}
