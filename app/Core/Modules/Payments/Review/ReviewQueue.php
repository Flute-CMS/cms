<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Review;

use Cycle\Database\Injection\Parameter;
use DateTimeImmutable;
use Flute\Core\Authorization\ElevationService;
use Flute\Core\Database\Entities\PaymentGateway;
use Flute\Core\Database\Entities\PaymentInvoice;
use Flute\Core\Moderation\Contracts\HasIcon;
use Flute\Core\Moderation\Contracts\InboxSource;
use Flute\Core\Moderation\InboxDenied;
use Flute\Core\Moderation\InboxRefused;
use Flute\Core\Moderation\UserLookup;
use Flute\Core\Moderation\Values\Evidence;
use Flute\Core\Moderation\Values\InboxItem;
use Flute\Core\Moderation\Values\InboxPage;
use Flute\Core\Moderation\Values\InboxQuery;
use Flute\Core\Modules\Payments\Controllers\TransferProofController;
use Flute\Core\Modules\Payments\Enums\PromoType;
use Flute\Core\Modules\Payments\Exceptions\PaymentException;
use Flute\Core\Modules\Payments\Gateway\GatewayRegistry;
use Flute\Core\Modules\Payments\Gateway\PaymentMethods;
use Flute\Core\Modules\Payments\Services\InvoiceStates;
use Flute\Core\Modules\Payments\Services\Minor;
use Flute\Core\Players\Actor;
use Flute\Core\Players\Values\Badge;
use Flute\Core\Players\Values\QuickAction;
use Flute\Core\Support\FluteRequest;
use Flute\Core\Surfaces\Values\Field;

/** Top-ups whose payer sent a proof of the transfer: staff confirm (the credit) or reject with a reason. */
final class ReviewQueue implements InboxSource, HasIcon
{
    public const KEY = 'payments.review';

    public function __construct(
        private readonly TransferReviews $reviews,
        private readonly GatewayRegistry $registry,
    ) {
    }

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return 'lk.transfer.queue';
    }

    public function icon(): string
    {
        return 'sl.linear.bill-list';
    }

    public function permission(): string
    {
        return TransferReviews::PERMISSION;
    }

    public function count(Actor $actor): int
    {
        return self::waiting()->count();
    }

    public function filters(Actor $actor): array
    {
        return [];
    }

    public function page(InboxQuery $query): InboxPage
    {
        $select = self::waiting();
        if ($query->exclude !== []) {
            $select->where('id', 'NOT IN', new Parameter(array_map(intval(...), $query->exclude)));
        }
        if ($query->search !== '') {
            $select->where('transactionId', 'like', '%' . addcslashes($query->search, '%_\\') . '%');
        }

        $total = ( clone $select )->count();
        $rows = array_values(
            $select->load('user')->orderBy('id', 'ASC')->limit($query->perPage)->offset($query->offset())->fetchAll(),
        );

        return new InboxPage(
            array_map(fn(PaymentInvoice $invoice): InboxItem => $this->record($invoice, light: true), $rows),
            $total,
            ( $query->offset() + count($rows) ) < $total,
        );
    }

    public function item(string $id, Actor $actor): ?InboxItem
    {
        $invoice = ctype_digit($id)
            ? self::waiting()
                ->where('id', (int) $id)
                ->fetchOne()
            : null;

        return $invoice instanceof PaymentInvoice ? $this->record($invoice) : null;
    }

    public function handle(InboxItem $item, string $action, Actor $actor, FluteRequest $request): mixed
    {
        $invoice = PaymentInvoice::findByPK((int) $item->id);
        $staff = $actor->user();
        if (!$invoice instanceof PaymentInvoice || $staff === null) {
            throw new InboxDenied('The transfer request is gone.');
        }

        // A credit is "Mark paid": a person signed in here confirms the login; a bot button has no session to confirm.
        if ($action === 'confirm' && session()->get('user_id') === $staff->id) {
            app(ElevationService::class)->requireElevated();
        }

        try {
            match ($action) {
                'confirm' => $this->reviews->confirm($invoice, $staff),
                'reject' => $this->reviews->reject($invoice, $staff, (string) $request->input('reason', '')),
                default => throw new InboxDenied('Unknown transfer action.'),
            };
        } catch (PaymentException $e) {
            throw new InboxRefused($e->getMessage());
        }

        return __('lk.transfer.done.' . $action);
    }

    private static function credit(PaymentInvoice $invoice): float
    {
        $promo = $invoice->promoCode;
        $bonus = $promo === null
            ? 0.0
            : PromoType::bonusOf(['type' => $promo->type, 'value' => $promo->value], $invoice->amount);

        $percent = PaymentMethods::invoiceBonus($invoice, PaymentGateway::findOne(['adapter' => $invoice->gateway]));

        return $invoice->amount + $bonus + Minor::major(Minor::percent(Minor::of($invoice->amount), $percent));
    }

    /**
     * The record of one request, as the queue, the announcement and the bots show it.
     *
     * @param bool $signed the proof link opens without a session: for the messengers' servers
     */
    public function record(PaymentInvoice $invoice, bool $light = false, bool $signed = false): InboxItem
    {
        $review = (array) ( $invoice->getAdditional()['review'] ?? [] );
        $sent = is_string($review['sent_at'] ?? null) ? new DateTimeImmutable($review['sent_at']) : $invoice->createdAt;
        $owner = $invoice->user->id ?? null;
        $amount = number_format($invoice->originalAmount, 2, '.', ' ') . ' ' . ( $invoice->currency->code ?? '' );
        $proof = TransferReviews::proof($invoice);
        $link = $signed
            ? TransferProofController::signedUrl((string) $invoice->transactionId)
            : url('/payment/' . $invoice->transactionId . '/proof')->get();

        return new InboxItem(
            (string) $invoice->id,
            __('lk.transfer.record_title', ['amount' => trim($amount)]),
            $invoice->user->name ?? null,
            (string) $invoice->transactionId,
            null,
            $sent,
            __('lk.transfer.state'),
            Badge::TONE_WARNING,
            urgent: true,
            actions: self::actions(),
            facts: $light
                ? []
                : [
                    ['label' => __('lk.transfer.due'), 'value' => (string) ( $review['due'] ?? $amount )],
                    [
                        'label' => __('lk.transfer.credit'),
                        'value' => number_format(self::credit($invoice), 2, '.', ' '),
                    ],
                    [
                        'label' => __('lk.transfer.gateway'),
                        'value' => (string) __(
                            $this->registry->definition($invoice->gateway)->name ?? $invoice->gateway,
                        ),
                    ],
                    ['label' => __('lk.transfer.open_count'), 'value' => (string) TransferReviews::open((int) $owner)],
                ],
            playerId: $light || $owner === null ? null : app(UserLookup::class)->playerIds([$owner])[$owner] ?? null,
            dueAt: is_string($review['due_at'] ?? null) ? new DateTimeImmutable($review['due_at']) : null,
            evidence: $light || $proof === null
                ? []
                : [
                    $proof['pdf']
                        ? Evidence::link(__('lk.transfer.proof_pdf'), $link)
                        : Evidence::image($link, __('lk.transfer.proof')),
                ],
            userId: $owner,
        );
    }

    /** @return list<QuickAction> */
    public static function actions(): array
    {
        return [
            new QuickAction(
                'confirm',
                'lk.transfer.actions.confirm',
                'sl.linear.check-circle',
                'primary',
                'lk.transfer.actions.confirm_ask',
            ),
            new QuickAction(
                'reject',
                'lk.transfer.actions.reject',
                'sl.linear.close-circle',
                'danger',
                fields: [new Field(
                    'reason',
                    'lk.transfer.actions.reason',
                    required: true,
                    value: (string) __('lk.transfer.actions.reasons.reject'),
                    max: 500,
                )],
            ),
        ];
    }

    /** @return \Cycle\ORM\Select<PaymentInvoice> */
    private static function waiting(): \Cycle\ORM\Select
    {
        // `deciding` stays visible: a decision that died half-way is taken over after two minutes.
        return PaymentInvoice::query()
            ->where('isPaid', false)
            ->where('status', 'IN', new Parameter([InvoiceStates::REVIEW, InvoiceStates::DECIDING]));
    }
}
