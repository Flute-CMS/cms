<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Payment\Support;

/**
 * Which site currencies a gateway may be offered in: a binding it cannot charge in is refused here, with the reason.
 */
final class GatewayCurrencies
{
    /** Why the gateway cannot charge in this currency; null when it can. */
    public static function refusal(string $adapter, string $code): ?string
    {
        $definition = DriverFields::definition($adapter);
        if ($definition === null) {
            return null;
        }

        $code = strtoupper(trim($code));

        if (preg_match('/^[A-Z]{3}$/', $code) !== 1) {
            return __('admin-payment.currencies.not_iso', [':code' => $code, ':gateway' => $definition->name]);
        }

        if (!$definition->supportsCurrency($code)) {
            return __('admin-payment.currencies.unsupported', [
                ':code' => $code,
                ':gateway' => $definition->name,
                ':supported' => implode(', ', $definition->currencies),
            ]);
        }

        return null;
    }

    /**
     * The first refusal among several codes.
     *
     * @param iterable<string> $codes
     */
    public static function firstRefusal(string $adapter, iterable $codes): ?string
    {
        foreach ($codes as $code) {
            $refusal = self::refusal($adapter, $code);
            if ($refusal !== null) {
                return $refusal;
            }
        }

        return null;
    }
}
