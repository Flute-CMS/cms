<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Enums;

use Flute\Core\Modules\Payments\Services\Minor;

/**
 * Promo-code types; the string values are the DB and payload strings.
 */
enum PromoType: string
{
    case Amount = 'amount';
    case Percentage = 'percentage';

    public static function tryFromValue(mixed $type): ?self
    {
        if (!is_string($type)) {
            return null;
        }

        return self::tryFrom($type);
    }

    /**
     * The bonus a validated promo adds to an invoice of `$amount`: one calculation for the credit and the preview.
     * Anything malformed or non-positive is no bonus.
     *
     * @param array<string, mixed> $promo `type` and `value`, as PaymentPromo::validate() returns them
     */
    public static function bonusOf(array $promo, mixed $amount): float
    {
        $value = $promo['value'] ?? null;
        $type = self::tryFromValue($promo['type'] ?? null);

        if ($type === null || !is_numeric($value) || (float) $value <= 0 || (float) $amount <= 0) {
            return 0.0;
        }

        return $type->bonus((float) $amount, (float) $value);
    }

    /**
     * Percentage gives 0 when value > 100, else value per cent of the amount; Amount is the flat value, both to the cent.
     *
     * The caller guards $amount and $value (see bonusOf()).
     *
     * @param float|int $amount Original purchase amount.
     * @param float|int $value  Configured promo value (percent or flat amount).
     *
     * @return float Calculated bonus.
     */
    public function bonus(float|int $amount, float|int $value): float
    {
        return match ($this) {
            self::Percentage => $value > 100 ? 0.0 : Minor::major(Minor::percent(Minor::of($amount), $value)),
            self::Amount => Minor::major(Minor::of($value)),
        };
    }
}
