<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Authorization;

use Flute\Core\Authorization\AdminAuthorization;
use Flute\Core\Authorization\Contracts\GateSession;
use Flute\Core\Authorization\PolicyRegistry;
use Flute\Tests\Support\FluteTestCase;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

final class AdminAuthorizationTest extends FluteTestCase
{
    public function test_unauthenticated_is_denied(): void
    {
        $gate = new AdminAuthorization($this->users(loggedIn: false), new PolicyRegistry());

        $this->expectException(AccessDeniedHttpException::class);
        $gate->authorizeRecord(new FakeRecord(), 'widget.update', 'admin.widget');
    }

    public function test_policy_deny_throws_403(): void
    {
        $registry = new PolicyRegistry();
        $registry->register(FakeRecord::class, AlwaysDenyPolicy::class);

        $gate = new AdminAuthorization($this->users(loggedIn: true, canOn: false), $registry);

        $this->expectException(AccessDeniedHttpException::class);
        $gate->authorizeRecord(new FakeRecord(), 'widget.update', 'admin.widget');
    }

    public function test_policy_allow_passes(): void
    {
        $registry = new PolicyRegistry();
        $registry->register(FakeRecord::class, AlwaysDenyPolicy::class);

        $gate = new AdminAuthorization($this->users(loggedIn: true, canOn: true), $registry);

        $gate->authorizeRecord(new FakeRecord(), 'widget.update', 'admin.widget');

        self::assertTrue(true);
    }

    public function test_falls_back_to_string_permission_when_no_policy(): void
    {
        // No policy registered for FakeRecord — must NOT default-deny.
        // The fallback string permission decides; here it is granted.
        $gate = new AdminAuthorization($this->users(loggedIn: true, can: true), new PolicyRegistry());

        $gate->authorizeRecord(new FakeRecord(), 'widget.update', 'admin.widget');

        self::assertTrue($gate->allowsRecord(new FakeRecord(), 'widget.update', 'admin.widget'));
    }

    public function test_fallback_denies_when_string_permission_missing(): void
    {
        $gate = new AdminAuthorization($this->users(loggedIn: true, can: false), new PolicyRegistry());

        self::assertFalse($gate->allowsRecord(new FakeRecord(), 'widget.update', 'admin.widget'));
    }

    public function test_denies_when_there_is_neither_a_policy_nor_a_fallback_permission(): void
    {
        // No policy, no fallback permission = nothing authorizes this record action.
        $gate = new AdminAuthorization($this->users(loggedIn: true, can: true), new PolicyRegistry());

        self::assertFalse($gate->allowsRecord(new FakeRecord(), 'widget.update', null));
    }

    public function test_policy_without_ability_method_falls_back_to_string_permission(): void
    {
        // A registered policy that lacks the ability method must NOT default-deny;
        // it falls through to the string permission (conservative contract).
        $registry = new PolicyRegistry();
        $registry->register(FakeRecord::class, AlwaysDenyPolicy::class);

        $gate = new AdminAuthorization($this->users(loggedIn: true, can: true, canOn: false), $registry);

        // "widget.unknownAbility" -> method unknownAbility() not on AlwaysDenyPolicy.
        self::assertTrue($gate->allowsRecord(new FakeRecord(), 'widget.unknownAbility', 'admin.widget'));
    }

    private function users(bool $loggedIn, bool $can = false, bool $canOn = false): object
    {
        return new class($loggedIn, $can, $canOn) implements GateSession {
            public function __construct(
                private bool $loggedIn,
                private bool $can,
                private bool $canOn,
            ) {
            }

            public function isLoggedIn(): bool
            {
                return $this->loggedIn;
            }

            public function can(string $permission): bool
            {
                return $this->can;
            }

            public function canOn(string $ability, object $record): bool
            {
                return $this->canOn;
            }
        };
    }
}

class FakeRecord
{
    public int $id = 1;
}

class AlwaysDenyPolicy
{
    public function update($actor, object $record): bool
    {
        return false;
    }
}
