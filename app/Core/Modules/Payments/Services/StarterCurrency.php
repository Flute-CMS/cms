<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Services;

use Flute\Core\Database\Entities\Currency;

/**
 * First-run money setup: the site currency at rate 1; a no-op once any currency exists.
 */
final class StarterCurrency
{
    /** Locale → [ISO code, balance name suggestion]. */
    private const BY_LOCALE = [
        'ru' => ['RUB', '₽'],
        'uk' => ['UAH', '₴'],
        'en' => ['USD', '$'],
        'de' => ['EUR', '€'],
        'fr' => ['EUR', '€'],
        'es' => ['EUR', '€'],
        'pt' => ['EUR', '€'],
        'br' => ['BRL', 'R$'],
        'pl' => ['PLN', 'zł'],
        'cs' => ['CZK', 'Kč'],
        'bg' => ['BGN', 'лв'],
        'sv' => ['SEK', 'kr'],
        'ja' => ['JPY', '¥'],
        'zh' => ['CNY', '¥'],
        'uz' => ['UZS', "so'm"],
    ];

    /** @return array{0: string, 1: string} [currency code, balance name] */
    public static function forLocale(string $locale): array
    {
        return self::BY_LOCALE[strtolower($locale)] ?? self::BY_LOCALE['en'];
    }

    /** Creates the currency when the site has none. Returns whether it did. */
    public static function seed(string $code): bool
    {
        if (Currency::query()->count() > 0) {
            return false;
        }

        $currency = new Currency();
        $currency->code = strtoupper($code);
        $currency->exchange_rate = 1;
        $currency->minimum_value = 1;
        $currency->save();
        cache()->delete('flute.currencies');

        return true;
    }
}
