<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Review;

use Flute\Core\Database\Entities\PaymentInvoice;
use Flute\Core\Database\Entities\User;
use Flute\Core\Privacy\Contracts\ErasesAfterCommit;
use Flute\Core\Privacy\Contracts\PersonalDataContributor;

/**
 * A user's transfer requests: the archive lists them (not the receipt files); erasure deletes receipts after commit.
 */
final class TransferData implements PersonalDataContributor, ErasesAfterCommit
{
    public function __construct(
        private readonly TransferReviews $reviews,
    ) {
    }

    public function key(): string
    {
        return 'payment_transfers';
    }

    public function export(User $user): array
    {
        $out = [];
        foreach (self::requests($user) as $invoice) {
            $review = (array) ( $invoice->getAdditional()['review'] ?? [] );
            $out[] = [
                'transaction' => $invoice->transactionId,
                'status' => $invoice->isPaid ? 'paid' : $invoice->status,
                'due' => $review['due'] ?? null,
                'sent_at' => $review['sent_at'] ?? null,
                'reason' => $review['reason'] ?? null,
                'receipt_kept' => isset($review['proof']),
            ];
        }

        return $out;
    }

    /** Nothing here: the core empties `additional` of the user's invoices (the payer's address with it). */
    public function erase(User $user): void
    {
    }

    /**
     * After the commit: the receipts go. Found by the invoice numbers, not by `additional` — the
     * erasure has just emptied it.
     */
    public function afterErase(User $user): void
    {
        foreach (PaymentInvoice::query()->where('user_id', $user->id)->fetchAll() as $invoice) {
            if ($invoice instanceof PaymentInvoice && $this->reviews->reviewed($invoice->gateway)) {
                TransferReviews::forgetFiles((string) $invoice->transactionId);
            }
        }
    }

    /** @return list<PaymentInvoice> */
    private static function requests(User $user): array
    {
        return array_values(array_filter(
            PaymentInvoice::query()
                ->where('user_id', $user->id)
                ->where('additional', 'like', '%"review":%')
                ->fetchAll(),
            static fn(mixed $i): bool => $i instanceof PaymentInvoice,
        ));
    }
}
