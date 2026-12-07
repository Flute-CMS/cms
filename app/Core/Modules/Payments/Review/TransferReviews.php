<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Review;

use DateTimeImmutable;
use finfo;
use Flute\Core\Database\Entities\PaymentGateway;
use Flute\Core\Database\Entities\PaymentInvoice;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Support\JsonText;
use Flute\Core\Exceptions\TooManyRequestsException;
use Flute\Core\Moderation\InboxAnnouncer;
use Flute\Core\Moderation\UserLookup;
use Flute\Core\Modules\Payments\Exceptions\InvoiceAlreadyPaidException;
use Flute\Core\Modules\Payments\Exceptions\PaymentException;
use Flute\Core\Modules\Payments\Gateway\GatewayCheckout;
use Flute\Core\Modules\Payments\Gateway\GatewayRegistry;
use Flute\Core\Modules\Payments\Services\InvoiceStates;
use Flute\Core\Players\Actor;
use Flute\Core\Services\AuditLogService;
use Flute\Core\Storage\PrivateFiles;
use Flute\Core\Support\ElapsedTime;
use Flute\Core\Support\FileUploader;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Throwable;

/**
 * Payments confirmed by staff ({@see \Flute\Core\Modules\Payments\Gateway\GatewayDefinition::reviewedByStaff()}):
 * the payer's proof, then one decision. What is kept lives in `payment_invoices.additional.review`;
 * the proof file sits on the private disk under `payments/proofs/`.
 */
final class TransferReviews
{
    public const PERMISSION = 'admin.payments.confirm';

    private const AREA = 'payments/proofs/';

    private const PDF = 'application/pdf';

    public function __construct(
        private readonly GatewayRegistry $registry,
        private readonly GatewayCheckout $checkout,
        private readonly InvoiceStates $states,
        private readonly PrivateFiles $files,
        private readonly FileUploader $uploader,
    ) {
    }

    public function reviewed(string $adapter): bool
    {
        try {
            return $this->registry->definition($adapter)?->staffReview === true;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * The payer says «I paid» and attaches the proof.
     *
     * @throws PaymentException the payer may read the message
     */
    public function submit(PaymentInvoice $invoice, PaymentGateway $gateway, ?UploadedFile $file): void
    {
        if (
            !$this->reviewed($gateway->adapter)
            || $invoice->isPaid
            || !in_array($invoice->status, [InvoiceStates::CREATED, InvoiceStates::PENDING], true)
        ) {
            throw new PaymentException(__('lk.transfer.closed'));
        }

        // Expired details, a guest where only members may pay: start() refuses as on the page.
        $policy = $this->checkout->start($invoice, $gateway)->review;
        if ($policy === null) {
            throw new PaymentException(__('lk.transfer.closed'));
        }

        $owner = (int) $invoice->user->id;
        if (self::open($owner) >= max(1, $policy->maxOpen)) {
            throw new PaymentException(__('lk.transfer.too_many_open', ['count' => $policy->maxOpen]));
        }

        if (!$file instanceof UploadedFile || !$file->isValid()) {
            throw new PaymentException(__('lk.transfer.proof_required'));
        }

        // The file is checked before the daily allowance is spent: a wrong file costs the payer nothing.
        $path = $this->store($file, (string) $invoice->transactionId, max(1, $policy->maxFileMb));

        try {
            throttler()->throttle(['payments.proof', $owner], max(1, $policy->perDay), 86400, force: true);
        } catch (TooManyRequestsException) {
            $this->files->disk()->delete($path);

            throw new PaymentException(__('lk.transfer.too_often'));
        }

        $review = [
            'proof' => $path,
            'due' => $policy->dueText(),
            'proof_days' => max(1, $policy->proofDays),
            'sent_at' => ( new DateTimeImmutable() )->format(DATE_ATOM),
            'due_at' => ElapsedTime::shift(new DateTimeImmutable(), max(1, $policy->reviewHours) * 3600)->format(
                DATE_ATOM,
            ),
            'payer_ip' => (string) request()->ip(),
        ];
        if (!$this->states->review($invoice->id, ['review' => $review] + $invoice->getAdditional())) {
            $this->files->disk()->delete($path);

            throw new PaymentException(__('lk.transfer.closed'));
        }

        $invoice->status = InvoiceStates::REVIEW;
        $invoice->additional = ['review' => $review] + $invoice->getAdditional();

        app(InboxAnnouncer::class)->announce(
            ReviewQueue::KEY,
            app(ReviewQueue::class)->record($invoice, signed: true),
            [$owner, $invoice->payer?->id],
        );
    }

    /**
     * Credit the invoice. A second press, a colleague who was quicker, a second bot: one credit,
     * the rest get «already decided».
     *
     * @throws PaymentException why it cannot be done; nothing changed
     */
    public function confirm(PaymentInvoice $invoice, User $staff): void
    {
        $this->decide($invoice, $staff, static function () use ($invoice): void {
            try {
                payments()->processor()->setInvoiceAsPaidManually((string) $invoice->transactionId);
            } catch (InvoiceAlreadyPaidException) {
                throw new PaymentException(__('lk.transfer.already_decided'));
            }
        });
        $this->keep($invoice, $staff);

        app(AuditLogService::class)->record(
            'admin.payment.invoice_marked_paid',
            'payment.invoice',
            $invoice->id,
            [
                'transaction_id' => $invoice->transactionId,
                'amount' => $invoice->amount,
                'user_id' => $invoice->user->id ?? null,
                'via' => 'transfer_review',
            ],
            $staff,
        );
    }

    /** @throws PaymentException */
    public function reject(PaymentInvoice $invoice, User $staff, string $reason): void
    {
        $reason = trim(mb_substr($reason, 0, 500));
        if ($reason === '') {
            throw new PaymentException(__('lk.transfer.reason_required'));
        }
        $this->decide($invoice, $staff, function () use ($invoice, $staff, $reason): void {
            $additional = $invoice->getAdditional();
            $additional['review'] = self::decided((array) ( $additional['review'] ?? [] ), $staff)
            + ['reason' => $reason];
            if (!$this->states->rejected($invoice->id, $additional)) {
                throw new PaymentException(__('lk.transfer.already_decided'));
            }
            $invoice->status = InvoiceStates::FAILED;
            $invoice->additional = $additional;
        });

        app(AuditLogService::class)->record(
            'payment.invoice.rejected',
            'payment.invoice',
            $invoice->id,
            [
                'transaction_id' => $invoice->transactionId,
                'reason' => $reason,
            ],
            $staff,
        );

        $owner = (int) $invoice->user->id;
        foreach (UserLookup::byLocale([$owner]) as $locale => $ids) {
            notification()->createTextNotificationsForUserIds(
                $ids,
                __('lk.transfer.rejected_title', [], $locale),
                __('lk.transfer.rejected_body', ['reason' => $reason], $locale),
                'sl.linear.close-circle',
                url('/payment/' . $invoice->transactionId)->get(),
            );
        }
    }

    /** @return ?array{path: string, pdf: bool} the proof of an invoice, if it has one */
    public static function proof(PaymentInvoice $invoice): ?array
    {
        $path = $invoice->getAdditional()['review']['proof'] ?? null;

        return (
            is_string($path) && str_starts_with($path, self::AREA)
                ? ['path' => $path, 'pdf' => str_ends_with($path, '.pdf')]
                : null
        );
    }

    /** Requests of one account waiting for staff. */
    public static function open(int $userId): int
    {
        return PaymentInvoice::query()
            ->where('user_id', $userId)
            ->where('isPaid', false)
            ->where(
                'status',
                'IN',
                new \Cycle\Database\Injection\Parameter([InvoiceStates::REVIEW, InvoiceStates::DECIDING]),
            )
            ->count();
    }

    /**
     * One decision per invoice: the row is claimed under its database lock ({@see InvoiceStates::claim()}),
     * so a confirm and a reject, two colleagues or two bots never both act — the credit alone would take
     * any unpaid invoice. A decision that fails gives the claim back.
     *
     * @param callable(): void $act
     * @throws PaymentException
     */
    private function decide(PaymentInvoice $invoice, User $staff, callable $act): void
    {
        $this->assertDecidable($invoice, $staff);
        if (!$this->states->claim($invoice->id)) {
            throw new PaymentException(__('lk.transfer.already_decided'));
        }

        try {
            // The loaded entity may be older than a colleague's decision: read the row itself.
            $row = db()
                ->select('is_paid', 'additional')
                ->from('payment_invoices')
                ->where('id', $invoice->id)
                ->fetchAll()[0] ?? [];
            $invoice->isPaid = (bool) ( $row['is_paid'] ?? true );
            $invoice->status = InvoiceStates::DECIDING;
            $invoice->additional = is_string($row['additional'] ?? null)
                ? (array) json_decode($row['additional'], true)
                : null;
            $act();
        } catch (Throwable $e) {
            $this->states->release($invoice->id);

            throw $e;
        }
    }

    /**
     * @param array<string, mixed> $review
     * @return array<string, mixed> with who decided, when, and until when the proof is kept
     */
    private static function decided(array $review, User $staff): array
    {
        $days = max(1, (int) ( $review['proof_days'] ?? 90 ));

        return [
            'decided_by' => $staff->id,
            'decided_at' => ( new DateTimeImmutable() )->format(DATE_ATOM),
            'keep_until' => ( new DateTimeImmutable('+' . $days . ' days') )->format(DATE_ATOM),
        ] + $review;
    }

    /** After a credit: when the proof of the paid invoice may go. */
    private function keep(PaymentInvoice $invoice, User $staff): void
    {
        $additional = $invoice->getAdditional();
        $additional['review'] = self::decided((array) ( $additional['review'] ?? [] ), $staff);
        db()->update(
            'payment_invoices',
            ['additional' => json_encode($additional, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)],
            ['id' => $invoice->id],
        )->run();
        $invoice->additional = $additional;
    }

    /**
     * Cron: proofs of decided requests past their `keep_until` are deleted, the request keeps the rest.
     *
     * @return int proofs deleted
     */
    public function purgeExpiredProofs(?DateTimeImmutable $now = null): int
    {
        $now ??= new DateTimeImmutable();
        $gone = 0;
        // ponytail: a LIKE over `additional`, 200 rows a run; a proof column if this ever shows in a profile.
        $db = db();
        $rows = $db
            ->select('id', 'additional')
            ->from('payment_invoices')
            ->where(static fn($q) => $q->where('is_paid', true)->orWhere('status', InvoiceStates::FAILED))
            // `%` after the colon: MySQL hands a JSON column back with a space there.
            ->where(JsonText::column($db, 'additional'), 'like', '%"proof":%"payments%')
            ->limit(200)
            ->fetchAll();
        foreach ($rows as $row) {
            $additional = (array) json_decode((string) $row['additional'], true);
            $until = $additional['review']['keep_until'] ?? null;
            if (is_string($until) && new DateTimeImmutable($until) < $now) {
                $this->dropProof((int) $row['id'], $additional);
                $gone++;
            }
        }

        return $gone;
    }

    /** Before an invoice row goes (cleaner, admin, erasure): its proof goes first. */
    public static function forget(PaymentInvoice $invoice): void
    {
        $proof = self::proof($invoice);
        if ($proof !== null) {
            app(PrivateFiles::class)->disk()->delete($proof['path']);
        }
    }

    /** Every receipt file an invoice number may have, whatever its row still says. */
    public static function forgetFiles(string $transactionId): void
    {
        $name = self::AREA . preg_replace('/[^A-Za-z0-9_-]/', '', $transactionId);
        foreach (['.img', '.pdf'] as $ext) {
            app(PrivateFiles::class)->disk()->delete($name . $ext);
        }
    }

    /** @param array<string, mixed> $additional */
    public function dropProof(int $invoiceId, array $additional): void
    {
        $path = $additional['review']['proof'] ?? null;
        if (is_string($path) && str_starts_with($path, self::AREA)) {
            $this->files->disk()->delete($path);
        }
        unset($additional['review']['proof']);
        $additional['review']['proof_deleted_at'] = ( new DateTimeImmutable() )->format(DATE_ATOM);
        db()->update(
            'payment_invoices',
            ['additional' => json_encode($additional, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)],
            ['id' => $invoiceId],
        )->run();
    }

    /** The right itself, or the superuser's — also for an account acting from a bot, outside its session. */
    public static function mayDecide(User $staff): bool
    {
        return Actor::fromUser($staff)->can(self::PERMISSION) || $staff->hasPermission('admin.boss');
    }

    /** @throws PaymentException */
    private function assertDecidable(PaymentInvoice $invoice, User $staff): void
    {
        if (!$this->reviewed($invoice->gateway) || !self::mayDecide($staff)) {
            throw new PaymentException(__('def.action_forbidden'));
        }
        // Nobody credits their own transfer, nor one they paid for someone else.
        if (in_array($staff->id, [$invoice->user->id ?? null, $invoice->payer?->id], true)) {
            throw new PaymentException(__('lk.transfer.not_own'));
        }
    }

    /**
     * An image is re-encoded (nothing of the original survives), a PDF is kept as sent; the type is
     * read from the bytes, never from the name.
     *
     * @throws PaymentException
     */
    private function store(UploadedFile $file, string $transactionId, int $maxMb): string
    {
        $type = (string) ( new finfo(FILEINFO_MIME_TYPE) )->file($file->getPathname());
        $name = self::AREA . preg_replace('/[^A-Za-z0-9_-]/', '', $transactionId);

        try {
            if ($type === self::PDF) {
                $this->files->store($file, $name . '.pdf', $maxMb);

                return $name . '.pdf';
            }
            if (in_array($type, FileUploader::IMAGE_MIME_TYPES, true)) {
                $this->files->disk()->put($name . '.img', $this->uploader->sanitizeImage($file, $maxMb));

                return $name . '.img';
            }
        } catch (Throwable $e) {
            logs()->warning('payments.proof.refused', ['error' => $e::class]);

            throw new PaymentException(__('lk.transfer.proof_invalid', ['mb' => $maxMb]));
        }

        throw new PaymentException(__('lk.transfer.proof_invalid', ['mb' => $maxMb]));
    }
}
