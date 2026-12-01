<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Gateway;

use Flute\Core\Modules\Payments\Services\Minor;
use InvalidArgumentException;

/**
 * One way to pay inside a gateway that the site may preselect (card, fast-payment system, wallet): its own top-up button.
 */
final class PaymentMethod
{
    /**
     * @param list<string> $currencies ISO 4217; empty — every currency of the gateway
     * @param list<string> $countries ISO 3166-1 alpha-2, informative
     * @param ?string $min least amount in major units of the invoice currency
     */
    private function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly ?string $icon = null,
        public readonly array $currencies = [],
        public readonly array $countries = [],
        public readonly ?string $min = null,
        public readonly ?string $max = null,
    ) {
    }

    /**
     * @param string $id the gateway's own code where it has one, `[a-z0-9_]{1,32}`
     * @param string $name shown as is, or an i18n key
     */
    public static function make(string $id, string $name): self
    {
        if (preg_match('/^[a-z0-9_]{1,32}$/', $id) !== 1) {
            throw new InvalidArgumentException("Invalid payment method id [{$id}]");
        }

        return new self($id, $name);
    }

    /** @param string $modulePath the mark inside the gateway's module, like `GatewayDefinition::logo()` */
    public function icon(string $modulePath): self
    {
        return $this->with(['icon' => $modulePath]);
    }

    public function currencies(string ...$iso): self
    {
        return $this->with(['currencies' => self::codes($iso, 3)]);
    }

    public function countries(string ...$iso): self
    {
        return $this->with(['countries' => self::codes($iso, 2)]);
    }

    public function limits(?string $min, ?string $max = null): self
    {
        foreach ([$min, $max] as $value) {
            if ($value !== null && preg_match('/^\d{1,12}(\.\d{1,2})?$/', $value) !== 1) {
                throw new InvalidArgumentException("Invalid payment method limit [{$value}]");
            }
        }

        return $this->with(['min' => $min, 'max' => $max]);
    }

    public function supportsCurrency(string $iso): bool
    {
        return $this->currencies === [] || in_array(strtoupper($iso), $this->currencies, true);
    }

    /** Whether `$amount` (major units) is within the limits. */
    public function admits(int|float|string $amount): bool
    {
        $minor = Minor::of($amount);

        return (
            ( $this->min === null || $minor >= Minor::of($this->min) )
            && ( $this->max === null || $minor <= Minor::of($this->max) )
        );
    }

    /**
     * @param array<array-key, string> $codes
     * @return list<string>
     */
    private static function codes(array $codes, int $length): array
    {
        $out = [];
        foreach ($codes as $code) {
            $code = strtoupper(trim($code));
            if (preg_match('/^[A-Z]{' . $length . '}$/', $code) !== 1) {
                throw new InvalidArgumentException("Invalid code [{$code}]");
            }
            $out[] = $code;
        }

        return array_values(array_unique($out));
    }

    /** @param array<string, mixed> $changes */
    private function with(array $changes): self
    {
        return new self(...array_merge(get_object_vars($this), $changes));
    }
}
