<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Payment\Support;

use Flute\Core\Modules\Payments\Gateway\GatewayDefinition;

/**
 * What a driver declares, as a provider card shows it: where it works and how players pay.
 */
final class DriverSummary
{
    private const P = 'admin-payment.wizard.provider.';

    /** Declared kind → `wizard.provider.methods.*`; kinds outside it are too rare to name on a card. */
    private const KINDS = [
        'card' => 'cards',
        'sbp' => 'sbp',
        'wallet' => 'wallets',
        'bank' => 'bank',
        'crypto' => 'crypto',
        'skins' => 'skins',
        'voucher' => 'vouchers',
    ];

    /** One line under the name: the country or currencies, then the ways to pay. */
    public static function line(GatewayDefinition $definition): string
    {
        return implode(' · ', array_filter([self::where($definition), ...self::methods($definition)]));
    }

    /** @return list<string> */
    public static function regions(GatewayDefinition $definition): array
    {
        $codes = $definition->currencies;
        if ($codes === []) {
            return [PaymentProviders::REGION_WORLD];
        }

        $cis = array_intersect($codes, PaymentProviders::CIS_CURRENCIES) !== [];
        $world = array_diff($codes, PaymentProviders::CIS_CURRENCIES) !== [];

        return array_keys(array_filter([
            PaymentProviders::REGION_CIS => $cis,
            PaymentProviders::REGION_WORLD => $world,
        ]));
    }

    /** Lower-case text the search box matches: name, countries, currencies and ways to pay. */
    public static function search(string $name, GatewayDefinition $definition): string
    {
        $countries = array_filter(array_map(self::country(...), $definition->currencies));
        $regions = array_map(
            static fn(string $region): string => (string) __(self::P . 'regions.' . $region),
            self::regions($definition),
        );

        return mb_strtolower(implode(' ', [
            $name,
            $definition->id,
            ...$definition->currencies,
            ...$countries,
            ...$regions,
            ...self::methods($definition),
        ]));
    }

    private static function where(GatewayDefinition $definition): string
    {
        $codes = $definition->currencies;

        return match (true) {
            $codes === [] => (string) __(self::P . 'any_currency'),
            count($codes) === 1 => self::country($codes[0]) ?? $codes[0],
            count($codes) <= 3 => implode(', ', $codes),
            default => (string) __(self::P . 'currencies_count', [':count' => count($codes)]),
        };
    }

    /** @return list<string> */
    private static function methods(GatewayDefinition $definition): array
    {
        $words = [];
        foreach ($definition->methods as $kind) {
            if (isset(self::KINDS[$kind])) {
                $words[self::KINDS[$kind]] = (string) __(self::P . 'methods.' . self::KINDS[$kind]);
            }
        }

        return array_values($words);
    }

    private static function country(string $code): ?string
    {
        $key = self::P . 'countries.' . $code;
        $name = (string) __($key);

        return $name !== $key ? $name : null;
    }
}
