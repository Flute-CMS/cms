<?php

declare(strict_types = 1);

namespace Flute\Core\Api\GameLink;

use Closure;
use Cycle\Database\Driver\DriverInterface;
use Flute\Core\Api\Exceptions\ApiException;
use Flute\Core\Database\Entities\BalanceHistory;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Database\Entities\User;
use Flute\Core\Exceptions\BalanceNotEnoughException;
use Flute\Core\Modules\Payments\Exceptions\WalletException;
use Flute\Core\Modules\Payments\Services\ChargebackService;
use Flute\Core\Modules\Payments\Services\Purchase;
use Flute\Core\Modules\Payments\Services\WalletLedger;
use Flute\Core\Services\BalanceHistoryMeta;
use Throwable;

/**
 * Balance debits from a game server, one transaction: purchase-block check, row-locked debit + ledger row and the
 * caller's own writes (queued deliveries) commit or roll back together.
 */
final class LinkWallet
{
    public const SOURCE = 'gamelink';

    private const MAX_AMOUNT = 1_000_000;

    /** @var list<Closure(Server): bool> */
    private array $refusals = [];

    /**
     * A module's rule against balance debits on some servers (a platform that allows no other payment there);
     * true refuses the charge.
     *
     * @param callable(Server): bool $rule
     */
    public function refuseOn(callable $rule): void
    {
        $this->refusals[] = Closure::fromCallable($rule);
    }

    /** Whether a module's rule forbids balance debits on this server; a purchase made outside charge() asks here. */
    public function refuses(Server $server): bool
    {
        foreach ($this->refusals as $refuses) {
            if ($refuses($server)) {
                return true;
            }
        }

        return false;
    }

    public static function parseAmount(mixed $raw): float
    {
        if (!is_numeric($raw) || !preg_match('/^\d+(\.\d{1,2})?$/', (string) $raw)) {
            throw ApiException::badRequest('amount must be a positive number with at most 2 decimals.');
        }

        $amount = (float) $raw;
        if ($amount <= 0 || $amount > self::MAX_AMOUNT) {
            throw ApiException::badRequest('amount is out of range.');
        }

        return $amount;
    }

    /**
     * @param null|callable(): void $inTransaction runs after the debit, before commit
     * @param ?string $once purchase key: a repeat charges nothing and does not run `$inTransaction` again
     * @return array{charged: float, balance: float, currency: string}
     */
    public function charge(
        User $user,
        float $amount,
        string $reason,
        string $reference,
        Server $server,
        ?callable $inTransaction = null,
        ?string $once = null,
    ): array {
        if ($this->refuses($server)) {
            throw ApiException::chargeDisabled();
        }
        $meta = BalanceHistoryMeta::make()
            ->serverId($server->id)
            ->itemId(mb_substr($reference, 0, 120));
        if ($once !== null) {
            return $this->chargeOnce($user, $amount, $reason, $once, $meta, $inTransaction);
        }

        $database = db();
        // As every other debit: a repeatable-read snapshot makes a concurrent charge fail with
        // «record has changed» (MariaDB snapshot isolation) instead of waiting on the row lock.
        $database->begin(DriverInterface::ISOLATION_READ_COMMITTED);

        try {
            ChargebackService::assertCanSpend($user->id);

            $balance = WalletLedger::apply(
                $user,
                -$amount,
                BalanceHistory::TYPE_PURCHASE,
                self::SOURCE,
                mb_substr($reason, 0, 250) ?: null,
                $meta,
            );

            if ($inTransaction !== null) {
                $inTransaction();
            }

            $database->commit();
        } catch (WalletException $e) {
            $database->rollback();

            throw ApiException::purchasesBlocked($e->getMessage());
        } catch (BalanceNotEnoughException $e) {
            $database->rollback();

            throw ApiException::insufficientFunds($e->getNeededSum());
        } catch (Throwable $e) {
            $database->rollback();

            throw $e;
        }

        WalletLedger::announce($user);

        return [
            'charged' => $amount,
            'balance' => round($balance, 2),
            'currency' => (string) config('lk.currency_view', ''),
        ];
    }

    /**
     * @param null|callable(): void $inTransaction
     * @return array{charged: float, balance: float, currency: string}
     */
    private function chargeOnce(
        User $user,
        float $amount,
        string $reason,
        string $once,
        BalanceHistoryMeta $meta,
        ?callable $inTransaction,
    ): array {
        try {
            Purchase::run(
                $user,
                $amount,
                self::SOURCE,
                $once,
                $inTransaction ?? static fn(): null => null,
                $meta,
                mb_substr($reason, 0, 250) ?: null,
            );
        } catch (WalletException $e) {
            throw ApiException::purchasesBlocked($e->getMessage());
        } catch (BalanceNotEnoughException $e) {
            throw ApiException::insufficientFunds($e->getNeededSum());
        }

        return [
            'charged' => $amount,
            'balance' => round($user->balance, 2),
            'currency' => (string) config('lk.currency_view', ''),
        ];
    }
}
