<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Services;

use Flute\Core\Services\DatabaseService;
use Flute\Tests\Support\FluteTestCase;

/**
 * Pure, DB-free part of the integration registry; the DB-backed lookups live in the integration suite.
 */
final class DatabaseServiceIntegrationsTest extends FluteTestCase
{
    public function test_registers_with_full_metadata(): void
    {
        $service = new DatabaseService();
        $service->registerIntegration('sourcebans', [
            'label' => 'SourceBans++',
            'shared' => true,
            'icon' => 'sl.linear.shield',
        ]);

        self::assertSame(
            ['label' => 'SourceBans++', 'shared' => true, 'icon' => 'sl.linear.shield', 'url' => null],
            $service->registeredIntegrations()['sourcebans'],
        );
    }

    public function test_defaults_label_to_key_and_shared_false(): void
    {
        $service = new DatabaseService();
        $service->registerIntegration('example');

        self::assertSame(
            ['label' => 'example', 'shared' => false, 'icon' => null, 'url' => null],
            $service->registeredIntegrations()['example'],
        );
    }

    public function test_re_register_merges_only_provided_keys(): void
    {
        $service = new DatabaseService();
        $service->registerIntegration('example', ['label' => 'Example']);
        $service->registerIntegration('example', ['shared' => true]);

        // label survives the second call; shared is upgraded.
        self::assertSame(
            ['label' => 'Example', 'shared' => true, 'icon' => null, 'url' => null],
            $service->registeredIntegrations()['example'],
        );
    }

    public function test_plugin_metadata_passes_through_for_the_admin_picker(): void
    {
        $service = new DatabaseService();
        $service->registerIntegration('LR', ['label' => 'Levels Ranks', 'games' => ['730'], 'logo' => null]);
        $service->registerIntegration('LR', ['count' => ['table' => 'lvl_base', 'label' => 'x']]);

        $meta = $service->registeredIntegrations()['LR'];
        self::assertSame(['730'], $meta['games']);
        self::assertSame('lvl_base', $meta['count']['table']);
        self::assertArrayNotHasKey('logo', $meta, 'null values do not register');
    }

    public function test_blank_key_is_ignored(): void
    {
        $service = new DatabaseService();
        $service->registerIntegration('   ');

        self::assertSame([], $service->registeredIntegrations());
    }

    public function test_deferred_integrations_keep_the_order_of_registration(): void
    {
        $service = new DatabaseService();
        $service->registerIntegration('first');
        $service->integrationsLater(static function () use ($service): void {
            $service->registerIntegration('second', ['label' => 'Second']);
        });
        $service->registerIntegration('second', ['label' => 'Renamed']);
        $service->registerIntegration('third');

        $registered = $service->registeredIntegrations();

        self::assertSame(['first', 'second', 'third'], array_keys($registered));
        self::assertSame('Renamed', $registered['second']['label']);
    }
}
