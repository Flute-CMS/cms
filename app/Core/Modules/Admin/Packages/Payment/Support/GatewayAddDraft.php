<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Payment\Support;

use Flute\Core\Database\Entities\PaymentGateway;

/**
 * Wizard answers in the session: driver, currency ids and the gateway saved at the keys step. Keys never live here.
 *
 * ponytail: one draft per session, like ServerAddDraft.
 */
final class GatewayAddDraft
{
    private const KEY = 'admin.payment.gateway.add';

    /** Site locale → the currency a new shop most likely charges in. */
    private const LOCALE_CURRENCY = [
        'ru' => 'RUB',
        'uk' => 'UAH',
        'kk' => 'KZT',
        'uz' => 'UZS',
        'br' => 'BRL',
        'pt' => 'EUR',
        'de' => 'EUR',
        'fr' => 'EUR',
        'es' => 'EUR',
        'it' => 'EUR',
        'bg' => 'EUR',
        'cs' => 'CZK',
        'pl' => 'PLN',
        'sv' => 'SEK',
        'tr' => 'TRY',
        'ja' => 'JPY',
        'zh' => 'CNY',
    ];

    /** @return array<string, mixed> */
    public static function get(): array
    {
        $draft = session()->get(self::KEY, []);

        return is_array($draft) ? $draft : [];
    }

    /** @param array<string, mixed> $values */
    public static function merge(array $values): void
    {
        session()->set(self::KEY, array_merge(self::get(), $values));
    }

    public static function clear(): void
    {
        session()->remove(self::KEY);
    }

    /** The gateway this wizard already saved (keys step), if it still exists. */
    public static function gateway(): ?PaymentGateway
    {
        $id = (int) ( self::get()['gateway'] ?? 0 );

        return $id > 0 ? PaymentGateway::findByPK($id) : null;
    }

    /** Drivers the wizard may pick: unused ones, plus the one it already saved a gateway for. */
    public static function allowsDriver(string $driver): bool
    {
        return array_key_exists($driver, PaymentProviders::drivers()) || self::gateway()?->adapter === $driver;
    }

    public static function defaultCurrency(): string
    {
        return self::LOCALE_CURRENCY[strtolower(substr((string) config('lang.locale', 'en'), 0, 2))] ?? 'USD';
    }
}
