<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Webhooks;

use Flute\Core\Webhooks\WebhookEvents;
use Flute\Tests\Support\FluteTestCase;

/**
 * sanitize() gates caller-supplied event names: unknown names must never be stored, malformed entries must not crash.
 */
final class WebhookEventsTest extends FluteTestCase
{
    public function test_sanitize_keeps_only_known_events(): void
    {
        $clean = WebhookEvents::sanitize([WebhookEvents::USER_REGISTERED, 'not.a.real.event']);

        self::assertSame([WebhookEvents::USER_REGISTERED], $clean);
    }

    public function test_sanitize_keeps_wildcard(): void
    {
        $clean = WebhookEvents::sanitize([WebhookEvents::ANY]);

        self::assertSame(['*'], $clean);
    }

    public function test_sanitize_dedupes(): void
    {
        $clean = WebhookEvents::sanitize([
            WebhookEvents::USER_REGISTERED,
            WebhookEvents::USER_REGISTERED,
            ' ' . WebhookEvents::USER_REGISTERED . ' ',
        ]);

        self::assertSame([WebhookEvents::USER_REGISTERED], $clean);
    }

    public function test_sanitize_drops_non_string_entries(): void
    {
        $clean = WebhookEvents::sanitize([123, null, ['nested'], WebhookEvents::PAYMENT_COMPLETED]);

        self::assertSame([WebhookEvents::PAYMENT_COMPLETED], $clean);
    }

    public function test_sanitize_of_all_unknown_events_is_empty(): void
    {
        self::assertSame([], WebhookEvents::sanitize(['bogus.one', 'bogus.two']));
    }

    public function test_is_valid_matches_catalogue_and_wildcard_only(): void
    {
        self::assertTrue(WebhookEvents::isValid(WebhookEvents::USER_UPDATED));
        self::assertTrue(WebhookEvents::isValid('*'));
        self::assertFalse(WebhookEvents::isValid('user.deleted'));
    }

    public function test_balance_purchases_can_be_subscribed_to(): void
    {
        self::assertSame(
            ['purchase.completed', 'purchase.refunded'],
            WebhookEvents::sanitize(['purchase.completed', 'purchase.refunded']),
        );
    }

    public function test_a_registered_event_can_be_subscribed_to_until_forgotten(): void
    {
        self::assertSame([], WebhookEvents::sanitize(['unit_demo.shipped']));

        WebhookEvents::register('unit_demo.shipped', 'unit_demo.webhooks.shipped', 'unit_demo.view');

        try {
            self::assertTrue(WebhookEvents::isValid('unit_demo.shipped'));
            self::assertContains('unit_demo.shipped', WebhookEvents::all());
            self::assertSame(['unit_demo.shipped'], WebhookEvents::sanitize(['unit_demo.shipped', 'unit_demo.other']));
            self::assertSame('unit_demo.view', WebhookEvents::permission('unit_demo.shipped'));
            self::assertNull(WebhookEvents::presenter('unit_demo.shipped'));
        } finally {
            WebhookEvents::forget('unit_demo.shipped');
        }

        self::assertFalse(WebhookEvents::isValid('unit_demo.shipped'));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('refusedNames')]
    public function test_a_core_or_malformed_name_cannot_be_registered(string $name): void
    {
        $this->expectException(\InvalidArgumentException::class);

        WebhookEvents::register($name, 'x.y');
    }

    /** @return array<string, array{string}> */
    public static function refusedNames(): array
    {
        return [
            'core event' => [WebhookEvents::PAYMENT_COMPLETED],
            'wildcard' => ['*'],
            'no namespace' => ['shipped'],
            'upper case' => ['Demo.Shipped'],
            'spaces' => ['demo. shipped'],
            'empty' => [''],
        ];
    }
}
