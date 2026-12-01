<?php

namespace Flute\Tests\Unit\Sections;

use Flute\Core\Modules\Sections\Sections\ZoneRegistry;
use Flute\Tests\Support\FluteTestCase;

/**
 * Studio shows only declared zones, keys follow `owner.name`, and a duplicate registration does not overwrite.
 */
final class ZoneRegistryTest extends FluteTestCase
{
    public function test_register_and_lookup(): void
    {
        $registry = new ZoneRegistry();
        $registry->register('servers.above', 'sections.zones.servers_above', 'servers');
        $registry->register('servers.below', 'sections.zones.servers_below', 'servers');

        self::assertTrue($registry->has('servers.above'));
        self::assertFalse($registry->has('servers.middle'));
        self::assertNull($registry->get('servers.middle'));
        self::assertSame(
            ['label' => 'sections.zones.servers_above', 'owner' => 'servers'],
            $registry->get('servers.above'),
        );
        self::assertSame(['servers.above', 'servers.below'], array_keys($registry->all()));
    }

    public function test_rejects_malformed_keys(): void
    {
        $registry = new ZoneRegistry();

        foreach ([
            '',
            'serversabove',
            'Servers.above',
            'servers.',
            '.above',
            'servers..above',
            'servers above',
            'servers.above!',
        ] as $bad) {
            try {
                $registry->register($bad, 'label', 'owner');
                self::fail("key '{$bad}' must be rejected");
            } catch (\InvalidArgumentException) { // @mago-expect lint:no-empty-catch-clause — ожидаемое исключение и есть проверка
            }
        }

        self::assertSame([], $registry->all());
    }

    public function test_duplicate_registration_keeps_first(): void
    {
        $registry = new ZoneRegistry();
        $registry->register('servers.above', 'one', 'servers');
        $registry->register('servers.above', 'two', 'servers');

        self::assertSame('one', $registry->get('servers.above')['label']);
        self::assertCount(1, $registry->all());
    }

    public function test_late_declaration_runs_once_on_the_first_miss(): void
    {
        $registry = new ZoneRegistry();
        $registry->register('servers.above', 'one', 'servers');
        $runs = 0;
        $registry->declareLate(static function (ZoneRegistry $zones) use (&$runs): void {
            $runs++;
            $zones->register('clans.above', 'late', 'clans');
        });

        self::assertTrue($registry->has('servers.above'));
        self::assertSame(0, $runs, 'объявленная зона не трогает хранилище');

        self::assertTrue($registry->has('clans.above'));
        self::assertFalse($registry->has('clans.middle'));
        self::assertSame('late', $registry->get('clans.above')['label']);
        self::assertCount(2, $registry->all());
        self::assertSame(1, $runs);
    }

    public function test_an_owner_forgets_only_its_own_zones_and_declares_them_anew(): void
    {
        $registry = new ZoneRegistry();
        $registry->register('header.blocks', 'Old theme', 'theme');
        $registry->register('example.above', 'Example', 'example');

        $registry->forget('theme');
        $registry->register('sidebar.blocks', 'New theme', 'theme');

        self::assertFalse($registry->has('header.blocks'));
        self::assertTrue($registry->has('example.above'));
        self::assertSame('New theme', $registry->get('sidebar.blocks')['label'] ?? null);
    }
}
