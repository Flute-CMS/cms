<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Services;

use DateTimeImmutable;
use Flute\Core\Database\Entities\BalanceHistory;
use Flute\Core\Database\Entities\User;
use Flute\Core\Exceptions\BalanceNotEnoughException;
use Flute\Core\Modules\Payments\Exceptions\WalletException;
use Flute\Core\Services\AuditLogService;
use Flute\Core\Services\BalanceHistoryMeta;
use Flute\Core\Support\ElapsedTime;
use Throwable;

/**
 * User-to-user balance transfer. Off unless `lk.transfer_enabled`.
 *
 * Limits (all in site currency, 0 = no limit): `lk.transfer_min`,
 * `lk.transfer_max` per transfer, `lk.transfer_daily_limit` over a rolling 24 h of
 * debited amounts (fee included). The sender pays `lk.transfer_fee_percent` on top;
 * the recipient gets the full amount. Both rows are locked in id order, so two
 * opposite transfers cannot deadlock, and the daily sum is read under the sender's
 * lock, so parallel transfers cannot both slip under the limit.
 */
final class BalanceTransferService
{
    public const SOURCE = 'transfer';

    public static function enabled(): bool
    {
        return (bool) config('lk.transfer_enabled', false) && (bool) config('app.balance_enabled', true);
    }

    public static function feePercent(): float
    {
        return max(0.0, min(100.0, (float) config('lk.transfer_fee_percent', 0)));
    }

    /**
     * @throws WalletException every refusal, with a user-facing message
     *
     * @return array{amount: float, fee: float, balance: float}
     */
    public function transfer(User $sender, User $recipient, float $amount): array
    {
        if (!self::enabled()) {
            throw new WalletException(__('wallet.errors.transfer_disabled'));
        }

        if ($sender->id === $recipient->id) {
            throw new WalletException(__('wallet.errors.transfer_self'));
        }

        $amountMinor = WalletLedger::minor($amount);
        $minMinor = max(1, self::configMinor('lk.transfer_min', 1));
        $maxMinor = self::configMinor('lk.transfer_max', 0);

        if ($amountMinor < $minMinor) {
            throw new WalletException(__('wallet.errors.transfer_min', [':min' => self::money($minMinor)]));
        }
        if ($maxMinor > 0 && $amountMinor > $maxMinor) {
            throw new WalletException(__('wallet.errors.transfer_max', [':max' => self::money($maxMinor)]));
        }

        $feeMinor = Minor::percent($amountMinor, self::feePercent());

        $database = db();
        $database->begin();

        $locked = [];

        try {
            foreach ([min($sender->id, $recipient->id), max($sender->id, $recipient->id)] as $id) {
                $locked[$id] = WalletLedger::lockBalance($id);
            }

            // After the locks: a chargeback debit this transfer waited for is seen.
            ChargebackService::assertCanSpend($sender->id);

            $this->assertDailyLimit($sender, $amountMinor + $feeMinor);

            try {
                $balance = WalletLedger::apply(
                    $sender,
                    Minor::major(-( $amountMinor + $feeMinor )),
                    BalanceHistory::TYPE_TRANSFER,
                    self::SOURCE,
                    __('wallet.history.transfer_out', [':name' => $recipient->name]),
                    BalanceHistoryMeta::make()->itemId($recipient->id)->set('fee', Minor::major($feeMinor)),
                );
            } catch (BalanceNotEnoughException) {
                throw new WalletException(__('wallet.errors.insufficient'));
            }

            WalletLedger::apply(
                $recipient,
                Minor::major($amountMinor),
                BalanceHistory::TYPE_TRANSFER,
                self::SOURCE,
                __('wallet.history.transfer_in', [':name' => $sender->name]),
                BalanceHistoryMeta::make()->itemId($sender->id),
            );

            app(AuditLogService::class)->record(
                'wallet.transfer',
                'user',
                $recipient->id,
                [
                    'from' => $sender->id,
                    'to' => $recipient->id,
                    'amount' => Minor::major($amountMinor),
                    'fee' => Minor::major($feeMinor),
                ],
                $sender,
            );

            $database->commit();
        } catch (Throwable $e) {
            $database->rollback();
            WalletLedger::resync($sender, $locked[$sender->id] ?? null);
            WalletLedger::resync($recipient, $locked[$recipient->id] ?? null);

            throw $e;
        }

        try {
            notify('core.balance_transfer_received', $recipient, [
                'amount' => number_format(Minor::major($amountMinor), 2),
                'sender' => $sender->name,
            ]);
        } catch (Throwable $e) {
            logs()->error('Notification [core.balance_transfer_received] failed: ' . $e->getMessage());
        }

        WalletLedger::announce($sender);

        return ['amount' => Minor::major($amountMinor), 'fee' => Minor::major($feeMinor), 'balance' => $balance];
    }

    /** @throws WalletException */
    private function assertDailyLimit(User $sender, int $debitMinor): void
    {
        $limitMinor = self::configMinor('lk.transfer_daily_limit', 0);
        if ($limitMinor <= 0) {
            return;
        }

        $sent = db()
            ->select()
            ->from('balance_histories')
            ->where('user_id', $sender->id)
            ->where('type', BalanceHistory::TYPE_TRANSFER)
            ->where('amount', '<', 0)
            ->where('created_at', '>=', ElapsedTime::shift(new DateTimeImmutable(), -86400))
            ->sum('amount');

        $leftMinor = $limitMinor + Minor::of((string) ( $sent ?? '0' ));

        if ($debitMinor > $leftMinor) {
            throw new WalletException(__('wallet.errors.transfer_daily', [
                ':left' => self::money(max(0, $leftMinor)),
            ]));
        }
    }

    private static function money(int $minor): string
    {
        return number_format(Minor::major($minor), 2, '.', ' ') . ' ' . config('lk.currency_view', '');
    }

    /** A limit from the settings; anything that is not a number counts as the default. */
    private static function configMinor(string $key, int $default): int
    {
        $value = config($key, $default);

        return Minor::of(is_numeric($value) ? (float) $value : $default);
    }
}
