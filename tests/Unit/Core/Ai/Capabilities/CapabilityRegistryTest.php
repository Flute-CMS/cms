<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Ai\Capabilities;

use Flute\Core\Ai\Capabilities\CapabilityRegistry;
use Flute\Core\Ai\Capabilities\Exceptions\CapabilityDenied;
use Flute\Tests\Support\FluteTestCase;
use Flute\Tests\Unit\Core\Ai\Capabilities\Fixtures\FakeBansCapability;
use Flute\Tests\Unit\Core\Ai\Capabilities\Fixtures\FakeI18nCapability;
use Flute\Tests\Unit\Core\Ai\Capabilities\Fixtures\NotACapability;

/**
 * The registry is the only door into the scriptable surface, so the gates it
 * enforces per call — run scope, read-only mode, user permission — are what
 * these tests pin down. Discovery (outline/describe/search) is covered too:
 * a method the caller may not run must be absent from the catalogue, not just
 * refused on call, or the model plans work it cannot do.
 */
final class CapabilityRegistryTest extends FluteTestCase
{
    private function registry(): CapabilityRegistry
    {
        $registry = new CapabilityRegistry();
        $registry->register(new FakeBansCapability());
        $registry->register(new FakeI18nCapability());

        return $registry;
    }

    /** @param list<string> $held */
    private function can(array $held): callable
    {
        return static fn(string $permission): bool => in_array($permission, $held, true);
    }

    public function test_registration_requires_the_attribute(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        ( new CapabilityRegistry() )->register(new NotACapability());
    }

    public function test_duplicate_id_is_rejected(): void
    {
        $registry = $this->registry();

        $this->expectException(\InvalidArgumentException::class);

        $registry->register(new FakeBansCapability());
    }

    public function test_only_attributed_methods_are_exposed(): void
    {
        $methods = array_keys($this->registry()->get('bans')->methods);

        self::assertSame(['isBanned', 'ban'], $methods);
    }

    public function test_call_runs_the_method_and_binds_named_arguments(): void
    {
        $registry = $this->registry();

        $result = $registry->call(
            'bans',
            'ban',
            ['reason' => 'chargeback', 'user' => 7],
            'write',
            $this->can(['admin.bans']),
        );

        self::assertSame('chargeback', $result);
        self::assertSame([[7, 30]], $registry->get('bans')->instance->banned);
    }

    public function test_call_binds_positional_arguments(): void
    {
        $registry = $this->registry();

        $registry->call('bans', 'ban', [42, 'cheating', 7], 'write', $this->can(['admin.bans']));

        self::assertSame([[42, 7]], $registry->get('bans')->instance->banned);
    }

    public function test_missing_permission_denies_the_call(): void
    {
        $this->expectException(CapabilityDenied::class);
        $this->expectExceptionMessage("Permission 'admin.bans' is required");

        $this->registry()->call('bans', 'ban', [1, 'x'], 'write', $this->can(['admin.bans.view']));
    }

    public function test_readonly_run_cannot_write(): void
    {
        $this->expectException(CapabilityDenied::class);
        $this->expectExceptionMessage('read-only');

        $this->registry()->call('bans', 'ban', [1, 'x'], 'readonly', $this->can(['admin.bans']));
    }

    public function test_scope_shuts_out_capabilities_outside_the_run(): void
    {
        $this->expectException(CapabilityDenied::class);
        $this->expectExceptionMessage('outside the scope');

        $this->registry()->call('bans', 'isBanned', [1], 'write', $this->can(['admin.bans.view']), ['i18n']);
    }

    public function test_unknown_capability_and_method_are_reported_apart(): void
    {
        $registry = $this->registry();
        $can = $this->can(['admin.bans']);

        try {
            $registry->call('nope', 'x', [], 'write', $can);
            self::fail('Expected CapabilityDenied');
        } catch (CapabilityDenied $e) {
            self::assertStringContainsString("Unknown capability 'nope'", $e->getMessage());
        }

        try {
            $registry->call('bans', 'internalHelper', [], 'write', $can);
            self::fail('Expected CapabilityDenied');
        } catch (CapabilityDenied $e) {
            self::assertStringContainsString("no method 'internalHelper'; it has: isBanned, ban", $e->getMessage());
        }
    }

    public function test_outline_hides_what_the_user_cannot_reach(): void
    {
        $registry = $this->registry();

        $full = $registry->outline('write', $this->can(['admin.bans', 'admin.bans.view']));
        self::assertStringContainsString('bans', $full);
        self::assertStringContainsString('isBanned, ban', $full);

        $reader = $registry->outline('write', $this->can(['admin.bans.view']));
        self::assertStringContainsString('[isBanned]', $reader);
        self::assertStringNotContainsString('ban]', $reader);

        $stranger = $registry->outline('write', $this->can([]));
        self::assertStringNotContainsString('bans', $stranger);
        self::assertStringContainsString('i18n', $stranger);
    }

    public function test_describe_lists_signatures_and_marks_writes(): void
    {
        $text = $this->registry()->describe('bans', 'write', $this->can(['admin.bans', 'admin.bans.view']));

        self::assertStringContainsString('ban(int $user, string $reason, int $days = 30): string', $text);
        self::assertStringContainsString('[write]', $text);
    }

    public function test_describe_returns_nothing_outside_scope(): void
    {
        self::assertSame('', $this->registry()->describe('bans', 'write', $this->can(['admin.bans']), ['i18n']));
    }

    public function test_search_ranks_an_exact_id_above_a_word_match(): void
    {
        $registry = $this->registry();
        $hits = $registry->search('bans', 'write', $this->can(['admin.bans.view']));

        self::assertNotSame([], $hits);
        self::assertSame('bans', $hits[0]->id());
    }

    public function test_search_finds_by_russian_summary(): void
    {
        $hits = $this->registry()->search('переводы', 'write', $this->can([]));

        self::assertCount(1, $hits);
        self::assertSame('i18n', $hits[0]->id());
    }

    public function test_search_without_a_query_returns_what_is_available(): void
    {
        $hits = $this->registry()->search('   ', 'write', $this->can([]));

        self::assertSame(['i18n'], array_map(static fn($d): string => $d->id(), $hits));
    }

    /** A class name is enough to register from boot(); the object is built on first use. */
    public function testAClassNameRegistersLazily(): void
    {
        $registry = new CapabilityRegistry();
        $registry->register(FakeBansCapability::class);

        $this->assertTrue($registry->has('bans'));
        $this->assertSame(['isBanned', 'ban'], array_keys($registry->get('bans')?->methods ?? []));
        $this->assertSame($registry->get('bans'), $registry->get('bans'));

        $this->expectException(\InvalidArgumentException::class);
        $registry->register(new FakeBansCapability());
    }

    /** A module's own kind of change is undone by the closure it registered for that entity. */
    public function testAModuleRegistersTheUndoOfItsOwnChange(): void
    {
        $registry = new CapabilityRegistry();
        $registry->reverts(
            '@shop-refund',
            static fn(\Flute\Core\Ai\Capabilities\Change $c): ?string => 'kept ' . $c->recordId,
        );

        $this->assertNull($registry->reverter('@other'));
        $this->assertSame(
            'kept 7',
            $registry->reverter('@shop-refund')(new \Flute\Core\Ai\Capabilities\Change('@shop-refund', 7, null, [])),
        );
    }
}
