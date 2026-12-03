<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Payment\Support;

use DateTimeImmutable;
use Flute\Core\Database\Entities\PromoCode;

/**
 * Pure status and value derivations for promo codes, returning plain scalars so list rows stay markup-free.
 */
final class PromoStatus
{
    public const ACTIVE = 'active';
    public const EXPIRED = 'expired';
    public const DEPLETED = 'depleted';

    public static function token(PromoCode $code, int $used): string
    {
        if ($code->expires_at !== null && $code->expires_at < new DateTimeImmutable()) {
            return self::EXPIRED;
        }

        $remaining = self::remainingUsages($code, $used);
        if ($remaining !== null && $remaining <= 0) {
            return self::DEPLETED;
        }

        return self::ACTIVE;
    }

    /**
     * Remaining global usages, or null when unlimited.
     */
    public static function remainingUsages(PromoCode $code, int $used): ?int
    {
        if ($code->max_usages === null) {
            return null;
        }

        return $code->max_usages - $used;
    }

    /**
     * Human value: "+10%" for percentage, "+500 FC" (the site balance unit) for a fixed bonus.
     */
    public static function formatValue(PromoCode $code): string
    {
        $number = rtrim(rtrim(number_format($code->value, 2, '.', ' '), '0'), '.');

        return '+' . $number . ( $code->type === 'percentage' ? '%' : ' ' . config('lk.currency_view') );
    }
}
