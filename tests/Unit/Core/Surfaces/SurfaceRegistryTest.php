<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Surfaces;

use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

interface FakeSurface
{
}

class FakeSurfaceA implements FakeSurface
{
}

class FakeSurfaceB
{
}

class SurfaceRegistryTest extends TestCase
{
    public function test_a_provider_class_is_not_touched_until_its_key_is_asked_for(): void
    {
        $registry = new SurfaceRegistry();
        $registry->add(SurfaceKeys::PLAYER_TAB, 'Flute\\Tests\\NoSuchSurfaceProvider');

        self::assertTrue($registry->has(SurfaceKeys::PLAYER_TAB));

        self::assertSame([], $registry->providers(SurfaceKeys::PLAYER_TAB));
    }

    public function test_every_declared_key_takes_a_provider(): void
    {
        $registry = new SurfaceRegistry();
        foreach (( new \ReflectionClass(SurfaceKeys::class) )->getConstants() as $key) {
            $registry->add($key, new FakeSurfaceA());
            self::assertTrue($registry->has($key), $key);
        }
    }

    public function test_registers_instances_and_lazy_classes(): void
    {
        $registry = new SurfaceRegistry(static fn(string $class): object => new $class());
        $instance = new FakeSurfaceA();

        $registry->add(SurfaceKeys::PLAYER_TAB, $instance);
        $registry->add(SurfaceKeys::PLAYER_TAB, FakeSurfaceA::class);

        $providers = $registry->providers(SurfaceKeys::PLAYER_TAB);
        $this->assertCount(2, $providers);
        $this->assertSame($instance, $providers[0]);
        $this->assertInstanceOf(FakeSurfaceA::class, $providers[1]);
    }

    public function test_providers_as_filters_wrong_contracts(): void
    {
        $registry = new SurfaceRegistry(static fn(string $class): object => new $class());
        $registry->add(SurfaceKeys::ADMIN_WIDGET, new FakeSurfaceA());
        $registry->add(SurfaceKeys::ADMIN_WIDGET, new FakeSurfaceB());

        $this->assertCount(2, $registry->providers(SurfaceKeys::ADMIN_WIDGET));
        $this->assertCount(1, $registry->providersAs(SurfaceKeys::ADMIN_WIDGET, FakeSurface::class));
    }

    public function test_permission_gated_entries_are_dropped(): void
    {
        $registry = new SurfaceRegistry(static fn(string $class): object => new $class());
        $registry->add(SurfaceKeys::ADMIN_WIDGET, new FakeSurfaceA(), 0, 'admin.secret');
        $registry->add(SurfaceKeys::ADMIN_WIDGET, new FakeSurfaceB());

        $visible = $registry->providers(SurfaceKeys::ADMIN_WIDGET, static fn(string $permission): bool => false);
        $this->assertCount(1, $visible);
        $this->assertInstanceOf(FakeSurfaceB::class, $visible[0]);
    }

    public function test_order_sorts_providers(): void
    {
        $registry = new SurfaceRegistry(static fn(string $class): object => new $class());
        $second = new FakeSurfaceB();
        $first = new FakeSurfaceA();
        $registry->add(SurfaceKeys::ADMIN_WIDGET, $second, 20);
        $registry->add(SurfaceKeys::ADMIN_WIDGET, $first, 10);

        $this->assertSame([$first, $second], $registry->providers(SurfaceKeys::ADMIN_WIDGET));
    }

    public function test_resolution_is_cached_until_new_registration(): void
    {
        $calls = 0;
        $registry = new SurfaceRegistry(static function (string $class) use (&$calls): object {
            $calls++;

            return new $class();
        });

        $registry->add(SurfaceKeys::ADMIN_NAV, FakeSurfaceA::class);
        $registry->providers(SurfaceKeys::ADMIN_NAV);
        $registry->providers(SurfaceKeys::ADMIN_NAV);
        $this->assertSame(1, $calls);

        // A new provider invalidates the cache; every class-string entry for the key is re-resolved.
        $registry->add(SurfaceKeys::ADMIN_NAV, FakeSurfaceB::class);
        $registry->providers(SurfaceKeys::ADMIN_NAV);
        $this->assertSame(3, $calls);
    }

    /**
     * Re-adding a class-string provider must not duplicate it or bust the resolution cache: module scans and core can both reach it.
     */
    public function test_duplicate_class_string_registration_is_ignored(): void
    {
        $calls = 0;
        $registry = new SurfaceRegistry(static function (string $class) use (&$calls): object {
            $calls++;

            return new $class();
        });

        $registry->add(SurfaceKeys::ADMIN_NAV, FakeSurfaceA::class);
        $registry->providers(SurfaceKeys::ADMIN_NAV);
        $this->assertSame(1, $calls);

        $registry->add(SurfaceKeys::ADMIN_NAV, FakeSurfaceA::class);
        $providers = $registry->providers(SurfaceKeys::ADMIN_NAV);

        $this->assertCount(1, $providers);
        $this->assertSame(1, $calls, 'a duplicate class-string registration must not invalidate the cache');
    }

    #[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
    #[\PHPUnit\Framework\Attributes\PreserveGlobalState(false)]
    public function test_a_worker_builds_the_provider_for_each_request_and_keeps_its_permission(): void
    {
        define('FLUTE_WORKER', true);
        $calls = 0;
        $registry = new SurfaceRegistry(static function (string $class) use (&$calls): object {
            $calls++;

            return new $class();
        });
        $registry->add(SurfaceKeys::ADMIN_NAV, FakeSurfaceA::class, permission: 'admin.example');

        $first = $registry->providers(SurfaceKeys::ADMIN_NAV)[0];
        $registry->providers(SurfaceKeys::ADMIN_NAV);

        $this->assertSame(2, $calls);
        $this->assertSame('admin.example', $registry->permissionOf(SurfaceKeys::ADMIN_NAV, $first));
    }

    public function test_unknown_key_is_empty(): void
    {
        $registry = new SurfaceRegistry(static fn(string $class): object => new $class());

        $this->assertFalse($registry->has(SurfaceKeys::PLAYER_BADGE));
        $this->assertSame([], $registry->providers(SurfaceKeys::PLAYER_BADGE));
    }

    public function test_invalid_key_is_rejected(): void
    {
        $registry = new SurfaceRegistry(static fn(string $class): object => new $class());

        $this->expectException(InvalidArgumentException::class);
        $registry->add('flute.not.a.surface', new FakeSurfaceA());
    }

    public function test_a_provider_that_cannot_be_built_leaves_the_admin_standing_and_nothing_else_hidden(): void
    {
        $registry = new SurfaceRegistry(static fn(string $class): object => $class === \ArrayObject::class
            ? new \ArrayObject()
            : throw new \RuntimeException('cannot be built'));
        $registry->add(SurfaceKeys::ADMIN_SETTINGS, \stdClass::class);
        $registry->add(SurfaceKeys::ADMIN_SETTINGS, \ArrayObject::class);
        $registry->add(SurfaceKeys::PRIVACY_CONTRIBUTOR, \stdClass::class);

        self::assertCount(1, $registry->providers(SurfaceKeys::ADMIN_SETTINGS));

        $this->expectException(\RuntimeException::class);
        $registry->providers(SurfaceKeys::PRIVACY_CONTRIBUTOR);
    }
}
