<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Payments\Gateway;

use Flute\Core\Modules\Payments\Gateway\GatewayEvent;
use Flute\Core\Modules\Payments\Gateway\GatewayEventType;
use Flute\Core\Modules\Payments\Gateway\Money;
use Flute\Tests\Support\FluteTestCase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;

final class GatewayEventTest extends FluteTestCase
{
    public function test_paid_keeps_what_the_driver_reported(): void
    {
        $event = GatewayEvent::paid(' tx1 ', ' 199.90 ', eventId: 'evt', externalId: 'ext');

        self::assertSame(GatewayEventType::Paid, $event->type);
        self::assertSame('tx1', $event->transactionId);
        self::assertSame('199.90', $event->amount);
        self::assertSame('evt', $event->eventId);
        self::assertSame('ext', $event->externalId);
        self::assertFalse($event->cumulative);
        self::assertSame(128, strlen((string) GatewayEvent::paid('tx1', '1', str_repeat('e', 128))->eventId));
    }

    public function test_blank_identifiers_become_null(): void
    {
        $event = GatewayEvent::paid('', Money::ofMinor(100, 'USD'), '', 'pi_1');

        self::assertNull($event->transactionId);
        self::assertNull($event->eventId);
        self::assertSame('pi_1', $event->externalId);
    }

    public function test_refunded_total_derives_its_event_id_from_the_total(): void
    {
        $event = GatewayEvent::refundedTotal('tx1', Money::ofMinor(3000, 'USD'));

        self::assertSame(GatewayEventType::Refund, $event->type);
        self::assertTrue($event->cumulative);
        self::assertSame('total:3000', $event->eventId);
    }

    public function test_refund_and_dispute_factories(): void
    {
        self::assertNull(GatewayEvent::refund('tx1', null, 're_1')->amount);
        self::assertSame(GatewayEventType::DisputeOpened, GatewayEvent::disputeOpened('tx1', 'dp_1')->type);
        self::assertSame(GatewayEventType::DisputeWon, GatewayEvent::disputeWon('tx1', 'dp_1:won')->type);
        self::assertSame('fraud', GatewayEvent::disputeLost('tx1', 'dp_1:lost', null, 'fraud')->reason);
        self::assertSame('expired', GatewayEvent::failed('tx1', 'expired')->reason);
        self::assertSame(GatewayEventType::Pending, GatewayEvent::pending('tx1')->type);
    }

    /** @return iterable<string, array{0: callable(): GatewayEvent}> */
    public static function invalid(): iterable
    {
        yield 'no invoice reference' => [static fn(): GatewayEvent => GatewayEvent::paid(null, '10.00')];
        yield 'blank invoice reference' => [static fn(): GatewayEvent => GatewayEvent::failed(' ', 'x', null, '')];
        yield 'refund without event id' => [static fn(): GatewayEvent => GatewayEvent::refund('tx1', null, '')];
        yield 'dispute without event id' => [static fn(): GatewayEvent => GatewayEvent::disputeOpened('tx1', ' ')];
        yield 'dispute won without event id' => [static fn(): GatewayEvent => GatewayEvent::disputeWon('tx1', '')];
        yield 'dispute lost without event id' => [static fn(): GatewayEvent => GatewayEvent::disputeLost('tx1', '')];
        yield 'event id too long' => [
            static fn(): GatewayEvent => GatewayEvent::paid('tx1', '1', str_repeat('e', 129)),
        ];
        yield 'amount is not a number' => [static fn(): GatewayEvent => GatewayEvent::paid('tx1', 'abc')];
        yield 'amount with a tail' => [static fn(): GatewayEvent => GatewayEvent::paid('tx1', '10abc')];
        yield 'empty amount' => [static fn(): GatewayEvent => GatewayEvent::paid('tx1', '')];
        yield 'negative amount' => [static fn(): GatewayEvent => GatewayEvent::paid('tx1', '-5')];
    }

    #[DataProvider('invalid')]
    public function test_invalid_events_cannot_be_built(callable $make): void
    {
        $this->expectException(InvalidArgumentException::class);

        $make();
    }
}
