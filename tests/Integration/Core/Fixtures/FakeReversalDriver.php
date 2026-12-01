<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Fixtures;

use Flute\Core\Modules\Payments\Contracts\HandlesPaymentReversals;
use Flute\Core\Modules\Payments\Drivers\AbstractOmnipayDriver;
use Flute\Core\Modules\Payments\Enums\PaymentReversalType;
use Flute\Core\Modules\Payments\Reversals\PaymentReversal;
use Flute\Core\Support\FluteRequest;
use Omnipay\Common\Message\ResponseInterface;

/**
 * Test driver for the PHPUnitFake adapter: `event=refund|dispute_*` webhooks become reversals.
 * The invoice id comes from the verified response, like a real driver.
 */
final class FakeReversalDriver extends AbstractOmnipayDriver implements HandlesPaymentReversals
{
    public ?string $adapter = 'PHPUnitFake';

    public ?string $name = 'PHPUnit reversal driver';

    public function parseReversal(FluteRequest $request, ResponseInterface $verified): ?PaymentReversal
    {
        $type = PaymentReversalType::tryFrom((string) $request->input('event', ''));
        if ($type === null) {
            return null;
        }

        $amount = $request->input('amount_minor');

        return new PaymentReversal(
            $type,
            (string) ( $verified->getData()['invoice_id'] ?? '' ),
            (string) $request->input('event_id', ''),
            is_numeric($amount) ? (int) $amount : null,
            null,
            'phpunit webhook',
        );
    }
}
