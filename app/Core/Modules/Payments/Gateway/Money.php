<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Gateway;

use InvalidArgumentException;

/**
 * An amount in the currency's ISO 4217 minor units. This is the gateway's view of
 * money; the wallet ledger keeps its own x100 scale and is reached through decimal().
 */
final class Money
{
    private const ZERO_DECIMAL = [
        'BIF',
        'CLP',
        'DJF',
        'GNF',
        'ISK',
        'JPY',
        'KMF',
        'KRW',
        'PYG',
        'RWF',
        'UGX',
        'UYI',
        'VND',
        'VUV',
        'XAF',
        'XOF',
        'XPF',
    ];

    private const THREE_DECIMAL = ['BHD', 'IQD', 'JOD', 'KWD', 'LYD', 'OMR', 'TND'];

    private function __construct(
        public readonly int $minor,
        public readonly string $currency,
    ) {
    }

    public static function ofMinor(int|string $minor, string $currency): self
    {
        $currency = self::currency($currency);

        if (is_string($minor)) {
            $minor = trim($minor);
            if (preg_match('/^\d{1,18}$/', $minor) !== 1) {
                throw new InvalidArgumentException('Minor amount must be a non-negative integer');
            }
            $minor = (int) $minor;
        }

        if ($minor < 0) {
            throw new InvalidArgumentException('Amount must not be negative');
        }

        return new self($minor, $currency);
    }

    /** A string is parsed digit by digit, never through float. */
    public static function ofMajor(int|float|string $major, string $currency): self
    {
        $currency = self::currency($currency);
        $exponent = self::exponent($currency);

        if (is_float($major)) {
            if (!is_finite($major) || $major < 0) {
                throw new InvalidArgumentException('Amount must be a finite non-negative number');
            }
            $major = sprintf('%.' . $exponent . 'F', $major);
        }

        $major = str_replace(',', '.', trim((string) $major));
        if (preg_match('/^(\d{1,15})(?:\.(\d+))?$/', $major, $m) !== 1) {
            throw new InvalidArgumentException('Amount must be a non-negative decimal number');
        }

        $fraction = $m[2] ?? '';
        if (rtrim(substr($fraction, $exponent), '0') !== '') {
            throw new InvalidArgumentException("Amount is more precise than {$currency} allows");
        }

        return new self((int) ( $m[1] . str_pad(substr($fraction, 0, $exponent), $exponent, '0') ), $currency);
    }

    public function decimal(): string
    {
        $exponent = self::exponent($this->currency);
        if ($exponent === 0) {
            return (string) $this->minor;
        }

        $digits = str_pad((string) $this->minor, $exponent + 1, '0', STR_PAD_LEFT);

        return substr($digits, 0, -$exponent) . '.' . substr($digits, -$exponent);
    }

    /** Decimals of a currency's minor unit; anything that is not a listed ISO code counts as two. */
    public static function places(?string $currency): int
    {
        return self::exponent(strtoupper(trim((string) $currency)));
    }

    public function equals(self $other): bool
    {
        return $this->minor === $other->minor && $this->currency === $other->currency;
    }

    private static function currency(string $currency): string
    {
        $currency = strtoupper(trim($currency));
        if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            throw new InvalidArgumentException('Currency must be a three-letter ISO 4217 code');
        }

        return $currency;
    }

    private static function exponent(string $currency): int
    {
        return match (true) {
            in_array($currency, self::ZERO_DECIMAL, true) => 0,
            in_array($currency, self::THREE_DECIMAL, true) => 3,
            default => 2,
        };
    }
}
