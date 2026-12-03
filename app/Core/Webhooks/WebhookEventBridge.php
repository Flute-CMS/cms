<?php

declare(strict_types = 1);

namespace Flute\Core\Webhooks;

use Flute\Core\Database\Entities\PaymentInvoice;
use Flute\Core\Database\Entities\User;
use Flute\Core\Discussion\Events\CommentPublished;
use Flute\Core\Events\UserChangedEvent;
use Flute\Core\Moderation\Events\InboxItemAnnounced;
use Flute\Core\Modules\Auth\Events\UserRegisteredEvent;
use Flute\Core\Modules\Payments\Events\PaymentDisputeOpenedEvent;
use Flute\Core\Modules\Payments\Events\PaymentDisputeResolvedEvent;
use Flute\Core\Modules\Payments\Events\PaymentRefundedEvent;
use Flute\Core\Modules\Payments\Events\PaymentSuccessEvent;
use Flute\Core\Modules\Payments\Events\PurchaseCompletedEvent;
use Flute\Core\Modules\Payments\Events\PurchaseRefundedEvent;
use Flute\Core\Players\Events\PlayerLinked;
use Flute\Core\Players\Events\PlayerUnlinked;
use Flute\Core\Resilience\Locks;
use Throwable;

/**
 * Translates core domain events into webhook dispatches. Handlers are best-effort: a webhook failure must never break the flow that fired the event.
 */
final class WebhookEventBridge
{
    public function __construct(
        private WebhookService $webhooks,
    ) {
    }

    public function onUserRegistered(UserRegisteredEvent $event): void
    {
        $this->safeDispatch(WebhookEvents::USER_REGISTERED, static function () use ($event): array {
            $user = $event->getUser();

            return ['user' => [
                'id' => $user->id,
                'name' => $user->name,
                'login' => $user->login,
            ]];
        });
    }

    public function onUserChanged(UserChangedEvent $event): void
    {
        $this->safeDispatch(WebhookEvents::USER_UPDATED, static function () use ($event): array {
            $user = $event->getUser();

            return ['user' => [
                'id' => $user->id,
                'name' => $user->name,
                'login' => $user->login,
            ]];
        });
    }

    public function onPaymentSuccess(PaymentSuccessEvent $event): void
    {
        $this->safeDispatch(WebhookEvents::PAYMENT_COMPLETED, static function () use ($event): array {
            $user = $event->getUser();
            $invoice = $event->getInvoice();

            return [
                'user' => ['id' => $user->id, 'name' => $user->name],
                'payment' => [
                    'id' => $invoice->id ?? null,
                    'amount' => $invoice->amount ?? null,
                ],
            ];
        });
    }

    public function onPaymentRefunded(PaymentRefundedEvent $event): void
    {
        $this->safeDispatch(
            WebhookEvents::PAYMENT_REFUNDED,
            static fn(): array => (
                self::reversal($event->invoice, $event->user, $event->reversalId)
                + ['refund' => ['balance_debited' => $event->balanceDebited, 'full' => $event->full]]
            ),
        );
    }

    public function onPaymentDisputeOpened(PaymentDisputeOpenedEvent $event): void
    {
        $this->safeDispatch(WebhookEvents::PAYMENT_DISPUTE_OPENED, static fn(): array => self::reversal(
            $event->invoice,
            $event->user,
            $event->reversalId,
        ));
    }

    public function onPaymentDisputeResolved(PaymentDisputeResolvedEvent $event): void
    {
        $this->safeDispatch(
            WebhookEvents::PAYMENT_DISPUTE_RESOLVED,
            static fn(): array => (
                self::reversal($event->invoice, $event->user, $event->reversalId)
                + ['dispute' => ['won' => $event->won]]
            ),
        );
    }

    /** @return array<string, mixed> */
    private static function reversal(PaymentInvoice $invoice, User $user, int $reversalId): array
    {
        return [
            'user' => ['id' => $user->id, 'name' => $user->name],
            'payment' => [
                'id' => $invoice->id,
                'transaction_id' => $invoice->transactionId,
                'gateway' => $invoice->gateway,
                'amount' => $invoice->amount,
            ],
            'reversal_id' => $reversalId,
        ];
    }

    public function onInboxItemAnnounced(InboxItemAnnounced $event): void
    {
        $this->safeDispatch(WebhookEvents::MODERATION_ITEM_ARRIVED, static fn(): array => [
            'queue' => $event->source,
            'item' => [
                'id' => $event->item->id,
                'title' => $event->item->title,
                'urgent' => $event->item->urgent,
                'url' =>
                    (string) url('staff')
                        . '?'
                        . http_build_query(['view' => 'queue', 'source' => $event->source, 'item' => $event->item->id]),
            ],
        ]);
    }

    public function onCommentPublished(CommentPublished $event): void
    {
        $this->safeDispatch(WebhookEvents::COMMENT_PUBLISHED, static fn(): array => [
            'comment' => [
                'id' => $event->commentId,
                'subject_type' => $event->subjectType,
                'subject_id' => $event->subjectId,
                'author_id' => $event->authorId,
                'parent_id' => $event->parentId,
            ],
        ]);
    }

    public function onPlayerLinked(PlayerLinked $event): void
    {
        $this->safeDispatch(WebhookEvents::PLAYER_LINKED, static fn(): array => [
            'player' => ['id' => $event->playerId, 'identity_type' => $event->identityType],
            'user' => ['id' => $event->userId],
        ]);
    }

    public function onPlayerUnlinked(PlayerUnlinked $event): void
    {
        $this->safeDispatch(WebhookEvents::PLAYER_UNLINKED, static fn(): array => [
            'player' => [
                'id' => $event->playerId,
                'identity_type' => $event->identityType,
                'identity_value' => $event->identityValue,
            ],
            'user' => ['id' => $event->userId],
        ]);
    }

    public function onPurchaseCompleted(PurchaseCompletedEvent $event): void
    {
        if ($this->first(WebhookEvents::PURCHASE_COMPLETED, $event->ledgerId)) {
            $this->safeDispatch(WebhookEvents::PURCHASE_COMPLETED, static fn(): array => self::purchase($event));
        }
    }

    public function onPurchaseRefunded(PurchaseRefundedEvent $event): void
    {
        if ($this->first(WebhookEvents::PURCHASE_REFUNDED, $event->ledgerId)) {
            $this->safeDispatch(WebhookEvents::PURCHASE_REFUNDED, static fn(): array => self::purchase($event));
        }
    }

    /** @return array<string, mixed> */
    private static function purchase(PurchaseCompletedEvent|PurchaseRefundedEvent $event): array
    {
        return (
            [
                'user' => ['id' => $event->user->id, 'name' => $event->user->name],
                'purchase' => [
                    'id' => $event->purchaseId,
                    'source' => $event->source,
                    'reference' => $event->reference,
                    'amount' => $event->amount,
                    // One purchase can be refunded in parts: the ledger row tells its refunds apart.
                    'ledger_id' => $event->ledgerId,
                ],
            ] + ( $event instanceof PurchaseRefundedEvent ? ['full' => $event->full] : [] )
        );
    }

    /**
     * Announced after commit and again by the outbox relay, so a crash between them still means one delivery per ledger row.
     */
    private function first(string $event, int $ledgerId): bool
    {
        $key = 'webhook.sent.' . md5($event . '.' . $ledgerId);
        $first = Locks::once($key, 86400);
        if ($first !== null) {
            return $first;
        }

        try {
            // ponytail: without Redis has + set is not atomic; the two announcements are a relay tick apart.
            if (cache()->has($key)) {
                return false;
            }
            cache()->set($key, 1, 86400);
        } catch (Throwable) {
            return true;
        }

        return true;
    }

    private function safeDispatch(string $event, callable $payloadFactory): void
    {
        try {
            $this->webhooks->dispatch($event, $payloadFactory());
        } catch (Throwable $e) {
            logs()->warning("webhook.bridge_failed[{$event}]: " . $e->getMessage());
        }
    }
}
