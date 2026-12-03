<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Recipients;

/**
 * Invoices a guest created in this browser session: the session is what lets them open their own /payment/{tx}.
 */
final class GuestInvoices
{
    private const KEY = 'lk.guest_invoices';
    private const LIMIT = 10;

    public static function remember(string $transactionId): void
    {
        $ids = array_values(array_diff(self::all(), [$transactionId]));
        $ids[] = $transactionId;

        session()->set(self::KEY, array_slice($ids, -self::LIMIT));
    }

    public static function owns(string $transactionId): bool
    {
        return $transactionId !== '' && in_array($transactionId, self::all(), true);
    }

    /** @return list<string> */
    public static function all(): array
    {
        $ids = session()->get(self::KEY, []);
        $out = [];
        foreach (is_array($ids) ? $ids : [] as $id) {
            if (is_string($id)) {
                $out[] = $id;
            }
        }

        return $out;
    }
}
