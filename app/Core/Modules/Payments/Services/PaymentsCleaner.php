<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Services;

use Cycle\Database\Injection\Parameter;
use DateTime;
use Flute\Core\Database\Entities\PaymentInvoice;
use Flute\Core\Modules\Payments\Review\TransferReviews;
use Throwable;

/** The scheduled housekeeping of invoices (task `payments.expire`). */
class PaymentsCleaner
{
    protected const CACHE_KEY = 'flute.payments.check_old';

    protected const DAYS = 60;

    private const BATCH = 500;

    public function __construct(
        private readonly InvoiceStates $states,
    ) {
    }

    /** Close invoices whose time ran out, then drop long-unpaid ones. */
    public function run(): void
    {
        $this->states->expire();
        app(TransferReviews::class)->purgeExpiredProofs();
        $this->cleanOldPayments();
    }

    public function cleanOldPayments(): void
    {
        if (cache()->has(self::CACHE_KEY)) {
            return;
        }

        $threshold = ( new DateTime() )->modify('-' . self::DAYS . ' days');
        $keep = [InvoiceStates::REVIEW, InvoiceStates::DECIDING];
        $afterId = 0;

        do {
            // A prepaid code the gateway already took is kept: its claim points at this invoice.
            $batch = PaymentInvoice::query()
                ->where('isPaid', false)
                ->where('created_at', '<', $threshold)
                ->where('status', 'NOT IN', new Parameter($keep))
                ->where(static fn($q) => $q->where('external_id', null)->orWhere('external_id', 'NOT LIKE', 'code:%'))
                ->where('id', '>', $afterId)
                ->orderBy('id')
                ->limit(self::BATCH)
                ->fetchAll();

            foreach ($batch as $invoice) {
                $afterId = $invoice->id;
                try {
                    self::deleteUnpaid($invoice, $keep);
                } catch (Throwable $e) {
                    logs()->warning('payments.cleaner.delete_failed', [
                        'id' => $invoice->id,
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        } while (count($batch) === self::BATCH);

        cache()->set(self::CACHE_KEY, true, 43200);
    }

    /**
     * Delete an invoice only while it is still unpaid and not in one of the $keep statuses. The row is read again
     * under its lock and deleted before the lock is released: a payment committed after the caller looked keeps it,
     * with the credit record refunds and chargebacks count against.
     *
     * @param list<string> $keep
     */
    public static function deleteUnpaid(PaymentInvoice $invoice, array $keep = []): bool
    {
        $database = db();
        $database->begin();

        try {
            $row = $database
                ->select('is_paid', 'status')
                ->from('payment_invoices')
                ->where('id', $invoice->id)
                ->forUpdate()
                ->run()
                ->fetch();

            if (!is_array($row) || (bool) $row['is_paid'] || in_array((string) $row['status'], $keep, true)) {
                $database->rollback();

                return false;
            }

            $invoice->delete();
            $database->commit();
        } catch (Throwable $e) {
            $database->rollback();

            throw $e;
        }

        TransferReviews::forget($invoice);

        return true;
    }
}
