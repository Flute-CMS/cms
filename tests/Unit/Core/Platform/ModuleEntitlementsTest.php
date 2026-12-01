<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Platform;

use DateTimeImmutable;
use Flute\Core\Platform\ModuleEntitlements;
use Flute\Tests\Support\FluteTestCase;

final class ModuleEntitlementsTest extends FluteTestCase
{
    private const ANSWER = [
        'expires_at' => '2026-10-11T00:00:00Z',
        'grace_until' => '2026-10-20T00:00:00Z',
        'modules' => [
            ['slug' => 'fresh', 'source' => 'base', 'features' => ['a']],
            ['slug' => 'refunded', 'status' => 'refunded'],
        ],
        'items' => [
            ['product_slug' => 'Example', 'status' => 'active', 'features' => ['community_hub', 7]],
            ['slug' => 'other', 'status' => 'expired', 'features' => ['x']],
            'garbage',
        ],
        'demos' => [
            'plan_slug' => 'pro',
            'features' => ['match', 'voice'],
            'limits' => ['matches_per_month' => 1000, 'storage_gb' => '100', 'bad' => 'many', 5 => 1],
            'period_ends_at' => '2026-11-01T00:00:00Z',
        ],
        'ai' => 'not a block',
    ];

    public function test_a_bought_module_is_licensed_with_its_features(): void
    {
        $one = $this->resolve('example');

        self::assertTrue($one->licensed);
        self::assertFalse($one->stale);
        self::assertNull($one->until);
        self::assertSame(['community_hub'], $one->features);
        self::assertTrue($one->has('community_hub'));
        self::assertFalse($one->has('other'));
        self::assertFalse($one->subscribed);
        self::assertTrue($this->resolve('fresh')->subscribed);
    }

    public function test_a_module_block_carries_features_limits_and_the_period_end(): void
    {
        $demos = $this->resolve('Demos');

        self::assertTrue($demos->licensed);
        self::assertSame(['match', 'voice'], $demos->features);
        self::assertSame(['matches_per_month' => 1000, 'storage_gb' => 100], $demos->limits);
        self::assertSame(1000, $demos->limit('matches_per_month'));
        self::assertNull($demos->limit('voice_minutes_per_month'));
        self::assertSame('2026-11-01', $demos->until?->format('Y-m-d'));
    }

    public function test_an_ended_period_an_inactive_row_and_an_unknown_module_are_not_licensed(): void
    {
        $ended = $this->resolve('demos', now: '2026-11-02');
        self::assertFalse($ended->licensed);
        self::assertFalse($ended->has('match'));
        self::assertNull($ended->limit('matches_per_month'));

        self::assertFalse($this->resolve('other')->licensed);
        self::assertFalse($this->resolve('other')->has('x'));
        self::assertFalse($this->resolve('nothing')->licensed);
        self::assertFalse($this->resolve('ai')->licensed);
        self::assertFalse($this->resolve('items')->licensed);
    }

    public function test_a_module_row_is_active_unless_it_says_otherwise(): void
    {
        self::assertTrue($this->resolve('fresh')->has('a'));
        self::assertFalse($this->resolve('refunded')->licensed);
    }

    public function test_the_answer_stands_through_grace_then_licenses_nothing(): void
    {
        self::assertFalse($this->resolve('example')->stale);

        $grace = $this->resolve('example', now: '2026-10-15 12:00');
        self::assertTrue($grace->stale);
        self::assertTrue($grace->has('community_hub'));

        $gone = $this->resolve('example', now: '2026-10-21 00:00');
        self::assertTrue($gone->stale);
        self::assertFalse($gone->licensed);
        self::assertSame([], $gone->features);
    }

    public function test_an_unsigned_answer_without_dates_licenses_nothing(): void
    {
        self::assertFalse(ModuleEntitlements::resolve(
            ['items' => self::ANSWER['items']],
            'example',
            new DateTimeImmutable(),
        )->licensed);
    }

    private function resolve(string $module, string $now = '2026-10-10 12:00')
    {
        return ModuleEntitlements::resolve(self::ANSWER, $module, new DateTimeImmutable($now));
    }
}
