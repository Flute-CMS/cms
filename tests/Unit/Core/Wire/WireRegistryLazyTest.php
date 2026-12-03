<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Wire;

use Flute\Core\Wire\Contracts\WireSurface;
use Flute\Core\Wire\WireRegistry;
use PHPUnit\Framework\TestCase;

final class WireRegistryLazyTest extends TestCase
{
    public function test_a_lazy_surface_is_built_when_first_asked_for_and_only_once(): void
    {
        $built = 0;
        $registry = new WireRegistry();
        $registry->lazy('demo.one', function () use (&$built): WireSurface {
            $built++;

            return $this->surface('demo.one');
        });

        self::assertTrue($registry->has('demo.one'));
        self::assertSame(0, $built);

        $surface = $registry->get('demo.one');

        self::assertSame($surface, $registry->get('demo.one'));
        self::assertSame(['demo.one' => $surface], $registry->all());
        self::assertSame(1, $built);
    }

    public function test_a_surface_that_answers_to_another_id_is_not_served(): void
    {
        $registry = new WireRegistry();
        $registry->lazy('demo.one', fn(): WireSurface => $this->surface('demo.other'));

        self::assertNull($registry->get('demo.one'));
        self::assertFalse($registry->has('demo.one'));
    }

    public function test_a_registered_instance_wins_over_a_lazy_one(): void
    {
        $ready = $this->surface('demo.one');
        $registry = new WireRegistry();
        $registry->lazy('demo.one', fn(): WireSurface => $this->surface('demo.one'));
        $registry->register($ready);
        $registry->lazy('demo.one', fn(): WireSurface => $this->surface('demo.one'));

        self::assertSame($ready, $registry->get('demo.one'));
    }

    private function surface(string $id): WireSurface
    {
        $surface = $this->createStub(WireSurface::class);
        $surface->method('id')->willReturn($id);

        return $surface;
    }
}
