<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Payments\Gateway;

use Flute\Core\Modules\Payments\Gateway\EventJournal;
use Flute\Core\Modules\Payments\Gateway\GatewayEvent;
use Flute\Core\Modules\Payments\Gateway\Money;
use Flute\Tests\Support\FluteTestCase;

/** An event without a gateway id is told apart by its amount: two different payments must not share a key. */
final class EventJournalKeyTest extends FluteTestCase
{
    public function test_events_without_an_id_differ_by_amount_and_by_currency(): void
    {
        $base = EventJournal::key(GatewayEvent::paid('tx_1', Money::ofMinor(10_000, 'RUB')));

        self::assertSame($base, EventJournal::key(GatewayEvent::paid('tx_1', Money::ofMinor(10_000, 'RUB'))));
        self::assertNotSame($base, EventJournal::key(GatewayEvent::paid('tx_1', Money::ofMinor(20_000, 'RUB'))));
        self::assertNotSame($base, EventJournal::key(GatewayEvent::paid('tx_1', Money::ofMinor(10_000, 'USD'))));
        self::assertNotSame($base, EventJournal::key(GatewayEvent::paid('tx_1', '100.00')));
    }

    public function test_an_event_id_is_the_key_whatever_the_amount(): void
    {
        self::assertSame(
            EventJournal::key(GatewayEvent::paid('tx_1', Money::ofMinor(10_000, 'RUB'), 'evt_1')),
            EventJournal::key(GatewayEvent::paid('tx_1', Money::ofMinor(20_000, 'USD'), 'evt_1')),
        );
        self::assertNotSame(
            EventJournal::key(GatewayEvent::paid('tx_1', Money::ofMinor(10_000, 'RUB'), 'evt_1')),
            EventJournal::key(GatewayEvent::paid('tx_1', Money::ofMinor(10_000, 'RUB'), 'evt_2')),
        );
    }
}
