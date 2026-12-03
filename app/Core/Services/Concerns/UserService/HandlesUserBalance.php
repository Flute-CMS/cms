<?php

declare(strict_types = 1);

namespace Flute\Core\Services\Concerns\UserService;

use Flute\Core\Database\Entities\BalanceHistory;
use Flute\Core\Database\Entities\User;
use Flute\Core\Events\UserChangedEvent;
use Flute\Core\Exceptions\BalanceNotEnoughException;
use Flute\Core\Exceptions\UserNotFoundException;
use Flute\Core\Modules\Payments\Services\ChargebackService;
use Flute\Core\Modules\Payments\Services\Minor;
use Flute\Core\Modules\Payments\Services\WalletLedger;
use Flute\Core\Queue\Jobs\DispatchDomainEventJob;
use Flute\Core\Queue\OutboxService;
use Flute\Core\Services\BalanceHistoryMeta;
use InvalidArgumentException;
use Throwable;

/**
 * Public balance API (`user()->topup/refund/unbalance/adminAdjustBalance`). Every
 * write goes through {@see WalletLedger::apply()}: row lock + minor-unit SQL write +
 * ledger row + entity sync, the single balance path in core.
 */
trait HandlesUserBalance
{
    /**
     * @throws Throwable
     */
    public function topup(
        float $sum,
        ?User $user = null,
        ?string $source = null,
        ?string $description = null,
        ?BalanceHistoryMeta $meta = null,
    ): void {
        $balanceUser = $this->balanceTarget($sum, $user);

        $balance = $this->ledgerWrite(static fn(): float => WalletLedger::apply(
            $balanceUser,
            abs($sum),
            BalanceHistory::TYPE_TOPUP,
            $source ?? 'payment',
            $description,
            $meta,
        ));

        if (function_exists('notify')) {
            try {
                notify('core.balance_topup', $balanceUser, [
                    'amount' => number_format($sum, 2),
                    'balance' => number_format($balance, 2),
                ]);
            } catch (Throwable $e) {
                logs()->error('Notification [core.balance_topup] failed: ' . $e->getMessage());
            }
        }

        ChargebackService::settleIfRepaid($balanceUser);
        events()->dispatch(new UserChangedEvent($balanceUser), UserChangedEvent::NAME);
    }

    public function refund(
        float $sum,
        ?User $user = null,
        ?string $source = null,
        ?string $description = null,
        ?BalanceHistoryMeta $meta = null,
    ): void {
        $balanceUser = $this->balanceTarget($sum, $user);

        $this->ledgerWrite(static fn(): float => WalletLedger::apply(
            $balanceUser,
            abs($sum),
            BalanceHistory::TYPE_REFUND,
            $source ?? 'refund',
            $description,
            $meta,
        ));

        events()->dispatch(new UserChangedEvent($balanceUser), UserChangedEvent::NAME);
    }

    /**
     * @throws BalanceNotEnoughException {@see BalanceNotEnoughException::getNeededSum()} is the shortfall
     * @throws Throwable
     */
    public function unbalance(
        float $sum,
        ?User $user = null,
        ?string $source = null,
        ?string $description = null,
        ?BalanceHistoryMeta $meta = null,
    ): void {
        $balanceUser = $this->balanceTarget($sum, $user);

        // Every balance spend (shop modules, cosmetics) funnels through here, so the
        // chargeback purchase block lives here once. Admin debits stay allowed.
        if ($source !== 'admin') {
            ChargebackService::assertCanSpend($balanceUser->id);
        }

        $this->ledgerWrite(static fn(): float => WalletLedger::apply(
            $balanceUser,
            -abs($sum),
            BalanceHistory::TYPE_PURCHASE,
            $source ?? 'system',
            $description,
            $meta,
        ));

        events()->dispatch(new UserChangedEvent($balanceUser), UserChangedEvent::NAME);
    }

    /**
     * Single guarded entry point for ADMIN balance edits: absolute target, recorded as
     * a TYPE_ADMIN delta under the same row lock. No-op when target == current.
     *
     * @throws Throwable
     */
    public function adminAdjustBalance(
        float $targetBalance,
        ?User $user = null,
        ?string $source = null,
        ?string $description = null,
        ?BalanceHistoryMeta $meta = null,
    ): void {
        $balanceUser = $user ?? $this->getCurrentUser();

        if (!$balanceUser) {
            throw new UserNotFoundException();
        }

        $this->adminLedgerWrite(
            $balanceUser,
            static fn(int $currentMinor): int => WalletLedger::minor($targetBalance) - $currentMinor,
            $source,
            $description,
            $meta,
            true,
        );
    }

    /**
     * Admin credit (positive) or debit (negative) by a delta applied under the row
     * lock: a write that lands between the form render and the submit is added to,
     * never overwritten — which an absolute target from a stale form would do.
     *
     * `$idempotencyKey` (one per rendered form) makes a repeated submit a no-op:
     * the key is stored on the ledger row and checked under the same row lock, so
     * two concurrent posts of one form cannot both apply.
     *
     * @throws BalanceNotEnoughException a debit would take the balance below zero
     * @throws Throwable
     *
     * @return bool false when this key was already applied (nothing written)
     */
    public function adminChangeBalance(
        float $delta,
        User $user,
        ?string $description = null,
        ?string $idempotencyKey = null,
    ): bool {
        $key = $idempotencyKey !== null ? preg_replace('/[^a-zA-Z0-9]/', '', $idempotencyKey) : '';
        $userId = $user->id;

        return $this->adminLedgerWrite(
            $user,
            static function (int $currentMinor) use ($delta, $key, $userId): ?int {
                $seen =
                    $key !== ''
                    && db()
                        ->select('id')
                        ->from('balance_histories')
                        ->where('user_id', $userId)
                        ->where('type', BalanceHistory::TYPE_ADMIN)
                        // Quoted on both sides: a value merely ending in $key is not a replay of it.
                        // Two spellings: json_encode keeps no space, a native JSON column adds one back.
                        ->where(
                            static fn($w) => $w->where(
                                'additional',
                                'LIKE',
                                '%"idempotency_key":"' . $key . '"%',
                            )->orWhere('additional', 'LIKE', '%"idempotency_key": "' . $key . '"%'),
                        )
                        ->limit(1)
                        ->run()
                        ->fetchColumn() !== false;

                return $seen ? null : WalletLedger::minor($delta);
            },
            'admin',
            $description,
            $key !== '' ? BalanceHistoryMeta::make()->set('idempotency_key', $key) : null,
            false,
        );
    }

    /**
     * @param callable(int): ?int $deltaMinorOf current balance (minor units, locked) → delta to apply, null = skip
     *
     * @return bool whether a ledger row was written
     */
    private function adminLedgerWrite(
        User $balanceUser,
        callable $deltaMinorOf,
        ?string $source,
        ?string $description,
        ?BalanceHistoryMeta $meta,
        bool $allowNegative,
    ): bool {
        $changed = $this->ledgerWrite(static function () use (
            $balanceUser,
            $deltaMinorOf,
            $source,
            $description,
            $meta,
            $allowNegative,
        ): float {
            $deltaMinor = $deltaMinorOf(WalletLedger::minor(WalletLedger::lockBalance($balanceUser->id)));

            if ($deltaMinor === null) {
                return 0.0;
            }

            if ($deltaMinor === 0) {
                return 0.0;
            }

            $after = WalletLedger::apply(
                $balanceUser,
                Minor::major($deltaMinor),
                BalanceHistory::TYPE_ADMIN,
                $source ?? 'admin',
                $description,
                $meta,
                $allowNegative,
            );

            // Transactional outbox: the admin adjustment is a domain event enrolled in the
            // SAME txn as the balance/ledger write, so it can never be lost after commit.
            app(OutboxService::class)->append('balance.admin_adjusted', [
                'queue_job' => DispatchDomainEventJob::class,
                'data' => [
                    'event' => 'balance.admin_adjusted',
                    'user_id' => $balanceUser->id,
                    'delta' => Minor::major($deltaMinor),
                    'balance_after' => $after,
                ],
            ]);

            return 1.0;
        });

        if ($changed > 0) {
            events()->dispatch(new UserChangedEvent($balanceUser), UserChangedEvent::NAME);
        }

        return $changed > 0;
    }

    public function hasEnoughBalance(float $sum): bool
    {
        try {
            if (!$this->isLoggedIn()) {
                return false;
            }

            $balanceMinor = WalletLedger::minor($this->currentUser->balance ?? 0);

            return $balanceMinor >= WalletLedger::minor($sum);
        } catch (Throwable $e) {
            $this->handleAuthStateFailure('Balance check failed', $e);

            return false;
        }
    }

    private function balanceTarget(float $sum, ?User $user): User
    {
        if (WalletLedger::minor($sum) <= 0) {
            throw new InvalidArgumentException('The sum must be a positive number.');
        }

        $balanceUser = $user ?? $this->getCurrentUser();

        if (!$balanceUser) {
            throw new UserNotFoundException();
        }

        return $balanceUser;
    }

    /** @param callable(): float $write */
    private function ledgerWrite(callable $write): float
    {
        $database = db();
        $database->begin();

        try {
            $result = $write();
            $database->commit();
        } catch (Throwable $e) {
            $database->rollback();

            throw $e;
        }

        return $result;
    }

    /**
     * Whether the current admin may change $target's balance: never their own, needs
     * admin.payments + rank over the target, and only a boss may touch a boss.
     */
    public function canAdjustBalanceOf(User $target): bool
    {
        $actor = $this->getCurrentUser();

        if ($actor === null || $actor->id === $target->id) {
            return false;
        }

        if (!$this->can('admin.payments') || !$this->can($target)) {
            return false;
        }

        return $this->can('admin.boss') || !$target->hasPermission('admin.boss');
    }
}
