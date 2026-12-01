<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Gateway;

use DateTimeImmutable;
use Flute\Core\Database\Entities\PaymentGateway as PaymentGatewayEntity;
use Flute\Core\Database\Entities\PaymentInvoice;
use Flute\Core\Modules\Payments\Contracts\PollsStatus;
use Flute\Core\Modules\Payments\Services\InvoiceStates;
use Flute\Core\Support\ElapsedTime;
use Throwable;

/**
 * Task `payments.poll`: asks PollsStatus gateways about unpaid invoices until they expire; answers apply like notifications, once.
 */
final class StatusPoller
{
    private const BATCH = 50;

    public function __construct(
        private readonly GatewayRegistry $registry,
        private readonly GatewayIntake $intake,
        private readonly GatewayCheckout $checkout,
        private readonly InvoiceStates $states,
    ) {
    }

    /** @return int invoices a gateway was asked about */
    public function run(?DateTimeImmutable $now = null): int
    {
        $now ??= new DateTimeImmutable();
        $asked = 0;

        foreach (PaymentGatewayEntity::findAll(['enabled' => true]) as $gateway) {
            try {
                $driver = $this->registry->native((string) $gateway->adapter);
            } catch (Throwable) {
                continue;
            }

            if (!$driver instanceof PollsStatus || $asked >= self::BATCH) {
                continue;
            }

            $every = $driver->definition()->pollMinutes;
            $context = $this->registry->context($gateway);

            foreach ($this->due((string) $gateway->adapter, $every, $now, self::BATCH - $asked) as $id) {
                $invoice = PaymentInvoice::findByPK($id);
                if (!$invoice instanceof PaymentInvoice) {
                    continue;
                }

                $asked++;

                try {
                    // Before the call: an invoice that crashes the driver must wait like any other.
                    $this->states->polled($invoice->id, $now);

                    $event = $driver->poll($this->checkout->reference($invoice, $gateway), $context);
                    if ($event !== null) {
                        $this->intake->apply($event, (string) $gateway->adapter, 'poll');
                    }
                } catch (Throwable $e) {
                    logs()->warning('payments.poll.failed', [
                        'gateway' => $gateway->adapter,
                        'transaction_id' => $invoice->transactionId,
                        'error' => $e::class,
                    ]);
                }
            }
        }

        return $asked;
    }

    /**
     * Ids of the invoices whose turn has come. The wait grows with the age of the
     * invoice: asked 5 minutes after it was started, the next question comes no sooner
     * than 5 minutes later, then 10, 20, …
     *
     * Read as plain rows: a loaded entity may be an older copy and would look due again.
     *
     * ponytail: the step is derived from polled_at − created_at; add an attempts column
     * if a gateway ever needs a schedule of its own.
     *
     * @return list<int>
     */
    private function due(string $gatewayId, int $everyMinutes, DateTimeImmutable $now, int $limit): array
    {
        $database = db();
        $zone = $database->getDriver()->getTimezone();

        $rows = $database
            ->select('id', 'created_at', 'polled_at')
            ->from('payment_invoices')
            ->where('gateway', $gatewayId)
            ->where('is_paid', false)
            ->where('status', InvoiceStates::PENDING)
            ->where('external_id', '!=', null)
            ->where('expires_at', '>', $now)
            ->where(static function ($query) use ($everyMinutes, $now): void {
                $query->where('polled_at', null)->orWhere(
                    'polled_at',
                    '<=',
                    ElapsedTime::shift($now, -$everyMinutes * 60),
                );
            })
            ->orderBy('polled_at', 'ASC')
            ->limit($limit)
            ->fetchAll();

        $ids = [];
        foreach ($rows as $row) {
            if ($row['polled_at'] !== null) {
                $last = ( new DateTimeImmutable((string) $row['polled_at'], $zone) )->getTimestamp();
                $created = ( new DateTimeImmutable((string) $row['created_at'], $zone) )->getTimestamp();

                if (( $now->getTimestamp() - $last ) < ( $last - $created )) {
                    continue;
                }
            }

            $ids[] = (int) $row['id'];
        }

        return $ids;
    }
}
