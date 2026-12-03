<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Authorization;

use Flute\Core\Authorization\AdminAuthorization;
use Flute\Core\Authorization\PolicyRegistry;
use Flute\Tests\Support\AdminAuthzProbePolicy;
use Flute\Tests\Support\AdminAuthzProbeRecord;
use Flute\Tests\Support\AdminAuthzProbeUsers;
use Flute\Tests\Support\FluteTestCase;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * AdminAuthorization is default deny.
 *
 * A record-level check must be able to name what authorizes it: a policy for the
 * entity, or an explicit string permission. When it names neither, the gate
 * refuses — an admin mutation is never permitted implicitly. These tests fail if
 * that default ever flips back to allow.
 */
final class AdminAuthorizationDefaultDenyTest extends FluteTestCase
{
    public function test_no_policy_and_no_fallback_permission_is_denied(): void
    {
        // Superuser-shaped actor: `can()` grants everything it is asked about.
        // Nothing is asked, because no fallback permission was named.
        $gate = $this->gate(new PolicyRegistry(), can: true, canOn: true);

        self::assertFalse($gate->allowsRecord(new AdminAuthzProbeRecord(), 'widget.delete', null));
    }

    public function test_no_policy_and_no_fallback_permission_throws_403(): void
    {
        $gate = $this->gate(new PolicyRegistry(), can: true, canOn: true);

        $this->expectException(AccessDeniedHttpException::class);

        $gate->authorizeRecord(new AdminAuthzProbeRecord(), 'widget.delete', null);
    }

    public function test_registered_policy_missing_the_ability_and_no_fallback_is_denied(): void
    {
        // The policy covers `update` only; `delete` falls through to the string
        // permission branch, which has nothing to check.
        $registry = new PolicyRegistry();
        $registry->register(AdminAuthzProbeRecord::class, AdminAuthzProbePolicy::class);

        $gate = $this->gate($registry, can: true, canOn: true);

        self::assertFalse($gate->allowsRecord(new AdminAuthzProbeRecord(), 'widget.delete', null));
    }

    public function test_explicit_fallback_permission_still_authorizes(): void
    {
        // The deny default must not lock out a screen that names its permission.
        $granted = $this->gate(new PolicyRegistry(), can: true);
        $missing = $this->gate(new PolicyRegistry(), can: false);

        $granted->authorizeRecord(new AdminAuthzProbeRecord(), 'widget.delete', 'admin.widget');

        self::assertTrue($granted->allowsRecord(new AdminAuthzProbeRecord(), 'widget.delete', 'admin.widget'));
        self::assertFalse($missing->allowsRecord(new AdminAuthzProbeRecord(), 'widget.delete', 'admin.widget'));
    }

    public function test_registered_policy_still_decides_without_a_fallback_permission(): void
    {
        $registry = new PolicyRegistry();
        $registry->register(AdminAuthzProbeRecord::class, AdminAuthzProbePolicy::class);

        $allowed = $this->gate($registry, canOn: true);
        $denied = $this->gate($registry, canOn: false);

        self::assertTrue($allowed->allowsRecord(new AdminAuthzProbeRecord(), 'widget.update', null));
        self::assertFalse($denied->allowsRecord(new AdminAuthzProbeRecord(), 'widget.update', null));
    }

    public function test_unresolvable_policy_is_denied_not_handed_to_the_fallback_permission(): void
    {
        $registry = new class extends PolicyRegistry {
            public function policyFor(object $record): ?object
            {
                throw new \RuntimeException('container broken');
            }
        };

        $gate = $this->gate($registry, can: true, canOn: true);

        self::assertFalse($gate->allowsRecord(new AdminAuthzProbeRecord(), 'widget.update', 'admin.widget'));
    }

    private function gate(PolicyRegistry $policies, bool $can = false, bool $canOn = false): AdminAuthorization
    {
        return new AdminAuthorization(new AdminAuthzProbeUsers(loggedIn: true, can: $can, canOn: $canOn), $policies);
    }
}
