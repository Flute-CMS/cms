<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Review;

use Cycle\Database\Driver\DriverInterface;
use Cycle\Database\Injection\Parameter;
use DateTimeImmutable;
use Flute\Core\Database\Entities\PaymentInvoice;
use Flute\Core\Modules\Payments\Exceptions\PaymentException;
use Flute\Core\Modules\Payments\Gateway\Money;
use Flute\Core\Modules\Payments\Services\InvoiceStates;
use Throwable;

/**
 * The exact sum of a transfer: the amount plus 1–99 minor units that no other open request of the gateway uses.
 * Drawn once per invoice under the gateway row's lock and kept in `additional.due_minor`.
 */
final class TransferTails
{
    private const MAX = 99;

    private const OPEN = [
        InvoiceStates::CREATED,
        InvoiceStates::PENDING,
        InvoiceStates::REVIEW,
        InvoiceStates::DECIDING,
    ];

    /** @throws PaymentException every tail of this amount is taken */
    public function reserve(PaymentInvoice $invoice, Money $base): Money
    {
        if (Money::places($base->currency) === 0) {
            return $base;
        }

        $database = db();
        $database->begin(DriverInterface::ISOLATION_READ_COMMITTED);

        try {
            $database
                ->select('id')
                ->from('payment_gateways')
                ->where('adapter', $invoice->gateway)
                ->forUpdate()
                ->fetchAll();

            $own = self::additional(
                $database
                    ->select('additional')
                    ->from('payment_invoices')
                    ->where('id', $invoice->id)
                    ->fetchAll()[0]['additional'] ?? null,
            );
            if (is_int($own['due_minor'] ?? null) && ( $own['due_currency'] ?? null ) === $base->currency) {
                $database->commit();

                return Money::ofMinor($own['due_minor'], $base->currency);
            }

            $taken = [];
            $rows = $database
                ->select('additional')
                ->from('payment_invoices')
                ->where('gateway', $invoice->gateway)
                ->where('is_paid', false)
                ->where('status', 'IN', new Parameter(self::OPEN))
                ->where('id', '!=', $invoice->id)
                ->where(static fn($q) => $q->where('expires_at', null)->orWhere(
                    'expires_at',
                    '>',
                    new DateTimeImmutable(),
                ))
                ->fetchAll();
            foreach ($rows as $row) {
                $other = self::additional($row['additional'] ?? null);
                if (is_int($other['due_minor'] ?? null) && ( $other['due_currency'] ?? null ) === $base->currency) {
                    $taken[$other['due_minor']] = true;
                }
            }

            $free = array_values(array_filter(
                range(1, self::MAX),
                static fn(int $tail): bool => !isset($taken[$base->minor + $tail]),
            ));
            if ($free === []) {
                throw new PaymentException(__('lk.transfer.tails_busy'));
            }

            $due = Money::ofMinor($base->minor + $free[random_int(0, count($free) - 1)], $base->currency);
            $database
                ->update('payment_invoices')
                ->values(['additional' => json_encode(['due_minor' => $due->minor, 'due_currency' => $due->currency]
                + $own, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)])
                ->where('id', $invoice->id)
                ->where('is_paid', false)
                ->run();
            $database->commit();
        } catch (Throwable $e) {
            $database->rollback();

            throw $e;
        }

        $invoice->additional = ['due_minor' => $due->minor, 'due_currency' => $due->currency] + $own;

        return $due;
    }

    /** @return array<string, mixed> */
    private static function additional(mixed $raw): array
    {
        $decoded = is_string($raw) ? json_decode($raw, true) : $raw;

        return is_array($decoded) ? $decoded : [];
    }
}
