<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Moderation;

use Flute\Core\Moderation\ReasonPresets;
use Flute\Core\Moderation\Values\ReasonPreset;
use Flute\Tests\Support\FluteTestCase;
use RuntimeException;

final class ReasonPresetsTest extends FluteTestCase
{
    public function test_providers_add_up_in_registration_order_and_get_the_scope(): void
    {
        $presets = new ReasonPresets();
        $presets->register(static fn(string $scope): array => [new ReasonPreset(
            '1.1 Spam',
            'Spam in ' . $scope,
            3600,
        )]);
        $presets->register(static fn(string $scope): array => (
            $scope === 'forum' ? [new ReasonPreset('2.4 Off-topic', 'Off-topic', url: '/rules#2-4')] : []
        ));

        self::assertSame(['1.1 Spam', '2.4 Off-topic'], array_column($presets->for('forum'), 'label'));
        self::assertSame('Spam in forum', $presets->for('forum')[0]->reason);
        self::assertSame(['1.1 Spam'], array_column($presets->for('chat'), 'label'));
        self::assertSame([], ( new ReasonPresets() )->for('*'));
    }

    public function test_a_throwing_provider_leaves_the_others_in_place(): void
    {
        $presets = new ReasonPresets();
        $presets->register(static fn(string $scope): array => throw new RuntimeException('rules are down'));
        $presets->register(static fn(string $scope): array => [new ReasonPreset('Insults', 'Insults')]);

        self::assertSame(['Insults'], array_column($presets->for('*'), 'label'));
    }

    public function test_what_is_not_a_usable_preset_is_dropped_and_an_unsafe_clause_link_is_cut(): void
    {
        $presets = new ReasonPresets();
        $presets->register(static fn(string $scope): array => [
            'not a preset',
            new ReasonPreset(' ', 'no label'),
            new ReasonPreset('No reason', ''),
            new ReasonPreset('Link', 'Reason', -5, 'javascript:alert(1)'),
            new ReasonPreset('Kept', 'Reason', 60, 'https://example.test/rules'),
        ]);

        $got = $presets->for('*');
        self::assertSame(['Link', 'Kept'], array_column($got, 'label'));
        self::assertNull($got[0]->url);
        self::assertNull($got[0]->seconds);
        self::assertSame('https://example.test/rules', $got[1]->url);
        self::assertSame(60, $got[1]->seconds);
    }
}
