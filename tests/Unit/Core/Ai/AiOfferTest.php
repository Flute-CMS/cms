<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Ai;

use Flute\Core\Ai\AiOffer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AiOfferTest extends TestCase
{
    #[DataProvider('states')]
    public function test_the_next_step_towards_a_working_assistant(
        AiOffer $expected,
        bool $bound,
        bool $installed,
        bool $withheld,
        bool $connected,
        bool $subscribed,
    ): void {
        self::assertSame($expected, AiOffer::pick($bound, $installed, $withheld, $connected, $subscribed));
        self::assertSame($expected === AiOffer::Subscribe, $expected->external());
    }

    public static function states(): iterable
    {
        yield 'no module, no key' => [AiOffer::Key, false, false, false, false, false];
        yield 'no module, key, subscription' => [AiOffer::Install, false, false, false, true, true];
        yield 'no module, key, no subscription' => [AiOffer::Install, false, false, false, true, false];
        yield 'module switched off, subscription' => [AiOffer::Enable, false, true, false, true, true];
        yield 'module switched off, no key' => [AiOffer::Enable, false, true, false, false, false];
        yield 'module withheld without a licence' => [AiOffer::Subscribe, false, true, true, true, false];
        yield 'module withheld, no key' => [AiOffer::Key, false, true, true, false, false];
        yield 'module runs, no subscription' => [AiOffer::Subscribe, true, true, false, true, false];
        yield 'module runs, no key' => [AiOffer::Key, true, true, false, false, false];
        yield 'module runs, subscription, switched off in its settings' => [
            AiOffer::Settings,
            true,
            true,
            false,
            true,
            true,
        ];
    }
}
