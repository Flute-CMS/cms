<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Currency\Support;

use Flute\Admin\Packages\Payment\Support\GatewayAddDraft;
use Flute\Core\Database\Entities\Currency;
use Throwable;

/**
 * The currencies offered in the code picker: the ones game communities actually
 * charge in. Any other three-letter code is still accepted — the picker allows
 * free entry.
 */
final class CurrencyCodes
{
    public const CODES = [
        'USD',
        'EUR',
        'RUB',
        'UAH',
        'KZT',
        'BYN',
        'GBP',
        'PLN',
        'CZK',
        'TRY',
        'BRL',
        'UZS',
        'GEL',
        'AMD',
        'AZN',
        'KGS',
        'MDL',
        'RON',
        'BGN',
        'SEK',
        'NOK',
        'DKK',
        'CHF',
        'CAD',
        'AUD',
        'JPY',
        'CNY',
        'INR',
        'KRW',
        'ILS',
        'AED',
        'MXN',
    ];

    /**
     * @return array<string, array{label: string, desc: string}>
     */
    public static function options(): array
    {
        $options = [];
        foreach (self::CODES as $code) {
            $options[$code] = ['label' => $code, 'desc' => self::name($code)];
        }

        return $options;
    }

    /** What a new currency most likely is: the site language's own, else the first one not added yet. */
    public static function suggested(): string
    {
        $taken = [];
        foreach (Currency::findAll() as $currency) {
            $taken[strtoupper((string) $currency->code)] = true;
        }

        foreach ([GatewayAddDraft::defaultCurrency(), ...self::CODES] as $code) {
            if (!isset($taken[$code])) {
                return $code;
            }
        }

        return '';
    }

    /** "US Dollar" in the admin's language where the intl extension is present, '' otherwise. */
    private static function name(string $code): string
    {
        if (!class_exists(\ResourceBundle::class)) {
            return '';
        }

        try {
            $bundle = \ResourceBundle::create((string) app()->getLang(), 'ICUDATA-curr');
            $name = $bundle?->get('Currencies')?->get($code)?->get(1);

            return is_string($name) ? mb_strtoupper(mb_substr($name, 0, 1)) . mb_substr($name, 1) : '';
        } catch (Throwable) {
            return '';
        }
    }
}
