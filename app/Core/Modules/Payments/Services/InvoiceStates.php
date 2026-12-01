<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Services;

use Cycle\Database\Injection\Parameter;
use DateTimeImmutable;
use Flute\Core\Database\Entities\PaymentInvoice;
use Flute\Core\Support\ElapsedTime;

/**
 * Writes the invoice states `isPaid` cannot express, and the gateway's payment id.
 * A status is written only while `is_paid = 0`: `paid` belongs to PaymentCreditor alone.
 *
 * Not final: unit tests record the calls instead of writing.
 */
class InvoiceStates
{
    public const CREATED = 'created';
    public const PENDING = 'pending';
    public const FAILED = 'failed';
    public const EXPIRED = 'expired';
    public const PAID = 'paid';

    /** The payer sent a proof of a transfer; staff decide (`payments.review`). Never expires by itself. */
    public const REVIEW = 'review';

    /** One staff member holds the decision on a `review` invoice (claim); a stale hold may be taken over. */
    public const DECIDING = 'deciding';

    private const DECIDING_STALE_SECONDS = 120;

    private const TABLE = 'payment_invoices';

    /** `additional` key: the gateway payments the invoice was started under before the one in `external_id`. */
    public const STARTED = 'started';

    private const STARTED_KEPT = 20;

    /** Its amounts were fixed at a rate of its own day: once that is over, the payment starts on a new invoice. */
    public static function lapsed(PaymentInvoice $invoice, ?DateTimeImmutable $now = null): bool
    {
        return (
            $invoice->status === self::EXPIRED
            || $invoice->expiresAt !== null
            && $invoice->expiresAt <= ( $now ?? new DateTimeImmutable() )
        );
    }

    /** The payment was started, or the gateway says it is in progress. */
    public function pending(int $invoiceId, ?string $externalId = null): void
    {
        $values = ['status' => self::PENDING];

        if ($externalId !== null && $externalId !== '') {
            $values['external_id'] = self::cut($externalId);
            // A payer who opens the payment again gets a new gateway payment; the earlier one may be the one paid.
            // ponytail: read then write, two starts at one moment may keep only one of them; a row per start if so.
            $row = db()
                ->select('external_id', 'additional')
                ->from(self::TABLE)
                ->where('id', $invoiceId)
                ->run()
                ->fetch();
            if (is_array($row) && $row['external_id'] !== null && $row['external_id'] !== $values['external_id']) {
                $additional = json_decode((string) ( $row['additional'] ?? '' ), true);
                $additional = is_array($additional) ? $additional : [];
                $started = is_array($additional[self::STARTED] ?? null) ? $additional[self::STARTED] : [];
                $additional[self::STARTED] = array_slice(
                    array_values(array_unique([...$started, (string) $row['external_id']])),
                    -self::STARTED_KEPT,
                );
                $values['additional'] = json_encode($additional, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            }
        }

        $this->move($invoiceId, [self::CREATED, self::PENDING, self::FAILED], $values);
    }

    /** @param array<string, mixed> $additional the invoice's `additional` with the proof in it */
    public function review(int $invoiceId, array $additional): bool
    {
        return $this->move(
            $invoiceId,
            [self::CREATED, self::PENDING],
            [
                'status' => self::REVIEW,
                'additional' => json_encode($additional, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            ],
        ) === 1;
    }

    /**
     * @param array<string, mixed> $additional with the reason in it
     */
    public function rejected(int $invoiceId, array $additional): bool
    {
        return $this->move(
            $invoiceId,
            [self::DECIDING],
            [
                'status' => self::FAILED,
                'additional' => json_encode($additional, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            ],
        ) === 1;
    }

    /**
     * Take the decision on a request in review: the row is locked (`SELECT … FOR UPDATE`), and only
     * the one who finds it in review — or holding a stale claim — moves it to `deciding`.
     */
    public function claim(int $invoiceId, ?DateTimeImmutable $now = null): bool
    {
        $now ??= new DateTimeImmutable();
        $database = db();
        $database->begin(\Cycle\Database\Driver\DriverInterface::ISOLATION_READ_COMMITTED);

        try {
            // The lock queues a colleague's claim behind this one; the condition decides who wins.
            $database->select('id')->from(self::TABLE)->where('id', $invoiceId)->forUpdate()->fetchAll();
            $free = $database
                ->update(self::TABLE)
                ->values(['status' => self::DECIDING, 'updated_at' => $now])
                ->where('id', $invoiceId)
                ->where('is_paid', false)
                ->where(static fn($q) => $q->where('status', self::REVIEW)->orWhere(static fn($stale) => $stale->where(
                    'status',
                    self::DECIDING,
                )->where('updated_at', '<', ElapsedTime::shift($now, -self::DECIDING_STALE_SECONDS))))
                ->run() === 1;
            $database->commit();

            return $free;
        } catch (\Throwable $e) {
            $database->rollback();

            throw $e;
        }
    }

    /** The decision did not go through: the request is back in review. */
    public function release(int $invoiceId): void
    {
        $this->move($invoiceId, [self::DECIDING], ['status' => self::REVIEW]);
    }

    /** Bring `expires_at` forward to `$at`; a later deadline never extends it. */
    public function deadline(int $invoiceId, DateTimeImmutable $at): void
    {
        db()
            ->update(self::TABLE)
            ->values(['expires_at' => $at])
            ->where('id', $invoiceId)
            ->where('is_paid', false)
            ->where(static fn($q) => $q->where('expires_at', null)->orWhere('expires_at', '>', $at))
            ->run();
    }

    public function failed(int $invoiceId): void
    {
        $this->move($invoiceId, [self::CREATED, self::PENDING], ['status' => self::FAILED]);
    }

    /** Remember the id the gateway knows the payment by; later events may carry nothing else. */
    public function externalId(int $invoiceId, string $externalId): void
    {
        db()->update(self::TABLE, ['external_id' => self::cut($externalId)], ['id' => $invoiceId])->run();
    }

    /** The gateway was asked about the invoice; the next question waits for its turn. */
    public function polled(int $invoiceId, ?DateTimeImmutable $now = null): void
    {
        db()->update(self::TABLE, ['polled_at' => $now ?? new DateTimeImmutable()], ['id' => $invoiceId])->run();
    }

    /** @return int invoices whose time ran out */
    public function expire(?DateTimeImmutable $now = null): int
    {
        return db()
            ->update(self::TABLE)
            ->values(['status' => self::EXPIRED])
            ->where('is_paid', false)
            ->where('status', 'IN', new Parameter([self::CREATED, self::PENDING]))
            ->where('expires_at', '<', $now ?? new DateTimeImmutable())
            ->run();
    }

    /**
     * @param list<string> $from
     * @param array<string, string> $values
     */
    private function move(int $invoiceId, array $from, array $values): int
    {
        return db()
            ->update(self::TABLE)
            ->values($values)
            ->where('id', $invoiceId)
            ->where('is_paid', false)
            ->where('status', 'IN', new Parameter($from))
            ->run();
    }

    private static function cut(string $externalId): string
    {
        return mb_strcut($externalId, 0, 128, 'UTF-8');
    }
}
