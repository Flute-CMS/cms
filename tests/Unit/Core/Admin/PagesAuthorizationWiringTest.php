<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use Flute\Core\Authorization\AdminAuthorization;
use Flute\Core\Authorization\Contracts\GateSession;
use Flute\Core\Authorization\PolicyRegistry;
use Flute\Tests\Support\FluteTestCase;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Record-level gate for page mutations: denied actors are refused once a Page policy exists; with no policy the admin.pages permission decides.
 */
final class PagesAuthorizationWiringTest extends FluteTestCase
{
    public function test_delete_is_blocked_for_lower_privileged_actor_at_record_level(): void
    {
        $registry = new PolicyRegistry();
        $registry->register(FakePageRecord::class, FakePagePolicy::class);

        // Policy owns the record/ability; canOn() denies (lower-privileged actor).
        $gate = new AdminAuthorization($this->users(loggedIn: true, can: true, canOn: false), $registry);

        $this->expectException(AccessDeniedHttpException::class);
        $gate->authorizeRecord(new FakePageRecord(), 'pages.delete', 'admin.pages');
    }

    public function test_update_succeeds_for_permitted_actor_at_record_level(): void
    {
        $registry = new PolicyRegistry();
        $registry->register(FakePageRecord::class, FakePagePolicy::class);

        $gate = new AdminAuthorization($this->users(loggedIn: true, can: false, canOn: true), $registry);

        $gate->authorizeRecord(new FakePageRecord(), 'pages.update', 'admin.pages');

        self::assertTrue($gate->allowsRecord(new FakePageRecord(), 'pages.update', 'admin.pages'));
    }

    public function test_bulk_loop_skips_denied_records_without_throwing(): void
    {
        $registry = new PolicyRegistry();
        $registry->register(FakePageRecord::class, FakePagePolicy::class);

        $gate = new AdminAuthorization($this->users(loggedIn: true, can: true, canOn: false), $registry);

        // canMutateRecord() in the screen uses the non-throwing variant.
        self::assertFalse($gate->allowsRecord(new FakePageRecord(), 'pages.delete', 'admin.pages'));
    }

    public function test_no_policy_falls_back_to_admin_pages_permission(): void
    {
        // No Page policy registered → must preserve current behaviour: the
        // 'admin.pages' string permission decides, never default-deny.
        $granted = new AdminAuthorization($this->users(loggedIn: true, can: true), new PolicyRegistry());
        $denied = new AdminAuthorization($this->users(loggedIn: true, can: false), new PolicyRegistry());

        self::assertTrue($granted->allowsRecord(new FakePageRecord(), 'pages.update', 'admin.pages'));
        self::assertFalse($denied->allowsRecord(new FakePageRecord(), 'pages.delete', 'admin.pages'));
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

class FakePageRecord
{
    public int $id = 1;
}

class FakePagePolicy
{
    public function update($actor, object $record): bool
    {
        return false;
    }

    public function delete($actor, object $record): bool
    {
        return false;
    }
}
