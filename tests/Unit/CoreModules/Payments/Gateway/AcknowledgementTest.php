<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Payments\Gateway;

use Flute\Core\Modules\Payments\Gateway\GatewayDefinition;
use Flute\Core\Modules\Payments\Gateway\Notification;
use Flute\Core\Modules\Payments\Gateway\NotificationKind;
use Flute\Core\Modules\Payments\Gateway\OutcomeStatus;
use Flute\Core\Modules\Payments\Gateway\WebhookOutcome;
use Flute\Tests\Support\FluteTestCase;
use Flute\Tests\Unit\CoreModules\Payments\Gateway\Fixtures\FakeNativeGateway;
use PHPUnit\Framework\Attributes\DataProvider;

final class AcknowledgementTest extends FluteTestCase
{
    /** @return iterable<string, array{0: OutcomeStatus, 1: int, 2: string}> */
    public static function outcomes(): iterable
    {
        yield 'accepted' => [OutcomeStatus::Accepted, 200, 'YES'];
        yield 'duplicate' => [OutcomeStatus::Duplicate, 200, 'YES'];
        yield 'ignored' => [OutcomeStatus::Ignored, 200, 'YES'];
        yield 'rejected' => [OutcomeStatus::Rejected, 400, 'rejected'];
        yield 'retry' => [OutcomeStatus::Retry, 503, 'retry'];
    }

    #[DataProvider('outcomes')]
    public function test_default_answer(OutcomeStatus $status, int $code, string $body): void
    {
        $driver = new FakeNativeGateway();
        $driver->definition = GatewayDefinition::make('FakeNative')->ack('YES');

        $response = $driver->acknowledge(
            new Notification(NotificationKind::Webhook, 'POST'),
            new WebhookOutcome($status, null, 'amount_too_low'),
        );

        self::assertSame($code, $response->getStatusCode());
        self::assertSame($body, $response->getContent());
        self::assertSame('text/plain', $response->headers->get('Content-Type'));
        self::assertStringNotContainsString('amount_too_low', (string) $response);
    }

    public function test_definition_sets_body_status_and_content_type(): void
    {
        $driver = new FakeNativeGateway();
        $driver->definition = GatewayDefinition::make('FakeNative')->ack('{"ok":true}', 202, 'application/json');

        $response = $driver->acknowledge(
            new Notification(NotificationKind::Webhook, 'POST'),
            new WebhookOutcome(OutcomeStatus::Accepted),
        );

        self::assertSame(202, $response->getStatusCode());
        self::assertSame('{"ok":true}', $response->getContent());
        self::assertSame('application/json', $response->headers->get('Content-Type'));
    }

    public function test_default_ack_is_plain_ok(): void
    {
        $driver = new FakeNativeGateway();
        $driver->definition = GatewayDefinition::make('FakeNative');

        $response = $driver->acknowledge(
            new Notification(NotificationKind::Webhook, 'POST'),
            new WebhookOutcome(OutcomeStatus::Accepted),
        );

        self::assertSame([200, 'OK'], [$response->getStatusCode(), $response->getContent()]);
    }
}
