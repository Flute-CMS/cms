<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Gateway;

use InvalidArgumentException;

/**
 * A gateway's static description: plain data, no I/O; immutable, every modifier returns a copy.
 */
final class GatewayDefinition
{
    /**
     * @param list<string> $currencies ISO 4217 codes; empty = any currency
     * @param list<string> $methods kinds for the connect wizard (card|sbp|wallet|crypto|bank|cash|skins)
     * @param list<PaymentMethod> $paymentMethods ways to pay the site may preselect, see {@see methods()}
     * @param list<Field> $fields
     * @param list<Field> $payerFields
     */
    private function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly string $i18nDomain,
        public readonly ?string $logo = null,
        public readonly ?string $docs = null,
        public readonly array $currencies = [],
        public readonly array $methods = [],
        public readonly array $fields = [],
        public readonly bool $testMode = true,
        public readonly array $payerFields = [],
        public readonly string $ackBody = 'OK',
        public readonly int $ackStatus = 200,
        public readonly string $ackContentType = 'text/plain',
        public readonly bool $allowsGet = false,
        public readonly bool $parsesReturn = false,
        public readonly ?int $invoiceTtlMinutes = null,
        public readonly int $pollMinutes = 5,
        public readonly int $reversalPollDays = 0,
        public readonly ?string $trustedRoots = null,
        public readonly bool $keyedTestMode = false,
        public readonly int $uniqueIdTail = 0,
        public readonly bool $staffReview = false,
        public readonly bool $openAmount = false,
        public readonly array $paymentMethods = [],
        public readonly bool $widget = false,
        public readonly bool $startCurrency = false,
        public readonly bool $paymentIdChanges = false,
    ) {
    }

    /** @param string $id equals PaymentGateway.adapter */
    public static function make(string $id): self
    {
        if (preg_match('/^[A-Za-z0-9_]{1,32}$/', $id) !== 1) {
            throw new InvalidArgumentException("Invalid gateway id [{$id}]");
        }

        return new self($id, $id, strtolower($id));
    }

    public function name(string $name): self
    {
        return $this->with(['name' => $name]);
    }

    /** @param string $modulePath path inside the module */
    public function logo(string $modulePath): self
    {
        return $this->with(['logo' => $modulePath]);
    }

    /**
     * Root certificates the gateway's API is signed by when the system set lacks them.
     * They are added to the system set for this gateway's own requests only.
     *
     * @param string $modulePath PEM file inside the module
     */
    public function trustedRoots(string $modulePath): self
    {
        return $this->with(['trustedRoots' => $modulePath]);
    }

    public function docs(string $url): self
    {
        return $this->with(['docs' => $url]);
    }

    public function currencies(string ...$iso): self
    {
        $codes = [];
        foreach ($iso as $code) {
            $code = strtoupper(trim($code));
            if (preg_match('/^[A-Z]{3}$/', $code) !== 1) {
                throw new InvalidArgumentException("Invalid currency code [{$code}]");
            }
            $codes[] = $code;
        }

        return $this->with(['currencies' => array_values(array_unique($codes))]);
    }

    public function anyCurrency(): self
    {
        return $this->with(['currencies' => []]);
    }

    /**
     * A string is a wizard kind; a PaymentMethod is a way to pay that start() can preselect at the gateway.
     * Each one the owner turns on is its own button in the top-up window.
     */
    public function methods(string|PaymentMethod ...$methods): self
    {
        $kinds = [];
        $declared = [];
        foreach ($methods as $method) {
            if (is_string($method)) {
                $kinds[] = $method;
            } elseif (isset($declared[$method->id])) {
                throw new InvalidArgumentException("Payment method [{$method->id}] is declared twice");
            } else {
                $declared[$method->id] = $method;
            }
        }

        return $this->with(['methods' => $kinds, 'paymentMethods' => array_values($declared)]);
    }

    public function paymentMethod(string $id): ?PaymentMethod
    {
        foreach ($this->paymentMethods as $method) {
            if ($method->id === $id) {
                return $method;
            }
        }

        return null;
    }

    public function fields(Field ...$fields): self
    {
        return $this->with(['fields' => self::unique($fields)]);
    }

    public function withoutTestMode(): self
    {
        return $this->with(['testMode' => false]);
    }

    /** No switch: the gateway's test keys (a test shop, sk_test_…) are what makes a payment a test one. */
    public function testModeByKeys(): self
    {
        return $this->with(['testMode' => false, 'keyedTestMode' => true]);
    }

    public function payerFields(Field ...$fields): self
    {
        return $this->with(['payerFields' => self::unique($fields)]);
    }

    public function ack(string $body, int $status = 200, string $contentType = 'text/plain'): self
    {
        return $this->with(['ackBody' => $body, 'ackStatus' => $status, 'ackContentType' => $contentType]);
    }

    public function acceptsGet(): self
    {
        return $this->with(['allowsGet' => true]);
    }

    /** parse() also runs when the payer comes back to the success page. */
    public function handlesReturn(): self
    {
        return $this->with(['parsesReturn' => true]);
    }

    public function invoiceTtl(int $minutes): self
    {
        return $this->with(['invoiceTtlMinutes' => max(1, $minutes)]);
    }

    public function pollEvery(int $minutes, int $reversalDays = 0): self
    {
        return $this->with(['pollMinutes' => max(1, $minutes), 'reversalPollDays' => max(0, $reversalDays)]);
    }

    /**
     * The gateway requires the last `$digits` digits of our invoice number to be unique among
     * its invoices: a new invoice of this gateway draws its number again until they are.
     */
    public function uniqueIdTail(int $digits): self
    {
        return $this->with(['uniqueIdTail' => max(0, min(11, $digits))]);
    }

    /**
     * No notification ever comes: the payer sends a proof of the transfer from the payment page
     * and staff credit the invoice by hand (queue `payments.review`). `start()` only shows details.
     */
    public function reviewedByStaff(): self
    {
        return $this->with(['staffReview' => true]);
    }

    /**
     * The sum is known only after the payment (e.g. game items): the invoice amount is a hint; the credit takes what the gateway reports,
     * held to the site's minimum and lk.max_single_amount.
     */
    public function openAmount(): self
    {
        return $this->with(['openAmount' => true]);
    }

    /**
     * The gateway has an official widget over the site ({@see Checkout::widget()}); start() gets the widget flag when the owner chose it.
     */
    public function widget(): self
    {
        return $this->with(['widget' => true]);
    }

    /**
     * Of several currencies, the gateway charges the one start() asked for and its signed notification names our
     * order without one: a bare amount is then in the invoice currency.
     */
    public function chargesStartCurrency(): self
    {
        return $this->with(['startCurrency' => true]);
    }

    /**
     * start() records a checkout or link id, the events name the payment's own id. Only for notifications our own
     * secret authenticates: a key the gateway shares between merchants needs GatewayEvent::startedAs() instead.
     */
    public function paymentIdChanges(): self
    {
        return $this->with(['paymentIdChanges' => true]);
    }

    public function i18n(string $domain): self
    {
        return $this->with(['i18nDomain' => $domain]);
    }

    public function supportsCurrency(string $iso): bool
    {
        return $this->currencies === [] || in_array(strtoupper($iso), $this->currencies, true);
    }

    /**
     * @param array<array-key, Field> $fields
     * @return list<Field>
     */
    private static function unique(array $fields): array
    {
        $keys = array_map(static fn(Field $field): string => $field->key, $fields);
        if (count($keys) !== count(array_unique($keys))) {
            throw new InvalidArgumentException('Field keys must be unique');
        }

        return array_values($fields);
    }

    /** @param array<string, mixed> $changes */
    private function with(array $changes): self
    {
        return new self(...array_merge(get_object_vars($this), $changes));
    }
}
