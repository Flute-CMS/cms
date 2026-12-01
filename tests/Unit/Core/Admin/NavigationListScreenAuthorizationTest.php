<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use Flute\Core\Authorization\AdminAuthorization;
use Flute\Core\Authorization\Contracts\GateSession;
use Flute\Core\Authorization\PolicyRegistry;
use Flute\Tests\Support\FluteTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Record-level gate for navigation handlers: NavbarItem has no policy, so the gate falls back to admin.navigation.
 */
final class NavigationListScreenAuthorizationTest extends FluteTestCase
{
    /**
     * @return array<string, array{0: string}>
     */
    public static function throwingNavigationAbilities(): array
    {
        return [
            'create' => ['navigation.create'],
            'update' => ['navigation.update'],
            'delete' => ['navigation.delete'],
        ];
    }

    #[DataProvider('throwingNavigationAbilities')]
    public function test_lower_privileged_actor_is_blocked_at_record_level(string $ability): void
    {
        // No policy registered for NavbarItem → falls back to 'admin.navigation'.
        // Actor lacks the page permission → must be denied (403), not silently allowed.
        $gate = new AdminAuthorization($this->users(loggedIn: true, can: false), new PolicyRegistry());

        $this->expectException(AccessDeniedHttpException::class);
        $gate->authorizeRecord(new FakeNavbarItem(), $ability, 'admin.navigation');
    }

    #[DataProvider('throwingNavigationAbilities')]
    public function test_permitted_actor_still_succeeds(string $ability): void
    {
        $gate = new AdminAuthorization($this->users(loggedIn: true, can: true), new PolicyRegistry());

        $gate->authorizeRecord(new FakeNavbarItem(), $ability, 'admin.navigation');

        self::assertTrue(true);
    }

    public function test_delete_blocks_unauthenticated_actor(): void
    {
        $gate = new AdminAuthorization($this->users(loggedIn: false, can: true), new PolicyRegistry());

        $this->expectException(AccessDeniedHttpException::class);
        $gate->authorizeRecord(new FakeNavbarItem(), 'navigation.delete', 'admin.navigation');
    }

    public function test_reorder_uses_non_throwing_skip_and_continue(): void
    {
        // updateNavbarItemPositions guards each item with the non-throwing variant
        // (canMutateRecord) so one denied item skips instead of aborting the batch.
        $denied = new AdminAuthorization($this->users(loggedIn: true, can: false), new PolicyRegistry());
        $allowed = new AdminAuthorization($this->users(loggedIn: true, can: true), new PolicyRegistry());

        self::assertFalse($denied->allowsRecord(new FakeNavbarItem(), 'navigation.reorder', 'admin.navigation'));
        self::assertTrue($allowed->allowsRecord(new FakeNavbarItem(), 'navigation.reorder', 'admin.navigation'));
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

/**
 * Stand-in for NavbarItem: the gate keys off the class, and no policy exists, so a plain class hits the fallback.
 */
final class FakeNavbarItem
{
    public int $id = 1;
}
