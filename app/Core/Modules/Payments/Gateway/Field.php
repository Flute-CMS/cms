<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Gateway;

use InvalidArgumentException;

/** One gateway setting or payer field. Immutable: every modifier returns a copy. */
final class Field
{
    public const TEXT = 'text';
    public const SECRET = 'secret';
    public const NUMBER = 'number';
    public const TOGGLE = 'toggle';
    public const SELECT = 'select';
    public const ROWS = 'rows';

    /** A payer field holding the payer's SteamID64: typed as an id or a profile link, filled from the account. */
    public const STEAM_ID = 'steam';

    /**
     * @param array<int|string, string> $options value => i18n key of its label (a numeric code stays an int key)
     * @param list<string> $rules
     * @param list<array<string, mixed>> $columns
     */
    private function __construct(
        public readonly string $key,
        public readonly string $type,
        public readonly array $options = [],
        public readonly bool $required = false,
        public readonly mixed $default = null,
        public readonly array $rules = [],
        public readonly ?string $shownWith = null,
        public readonly array $columns = [],
        public readonly ?string $prefill = null,
    ) {
        if (preg_match('/^[A-Za-z0-9_]{1,64}$/', $key) !== 1) {
            throw new InvalidArgumentException("Invalid field key [{$key}]");
        }
    }

    public static function text(string $key): self
    {
        return new self($key, self::TEXT);
    }

    /** Rendered as a password input, never sent back to the form, masked wherever it is recorded. */
    public static function secret(string $key): self
    {
        return new self($key, self::SECRET);
    }

    public static function number(string $key): self
    {
        return new self($key, self::NUMBER);
    }

    public static function toggle(string $key): self
    {
        return new self($key, self::TOGGLE);
    }

    /** @param array<int|string, string> $options value => i18n key of its label (a numeric code stays an int key) */
    public static function select(string $key, array $options): self
    {
        return new self($key, self::SELECT, $options);
    }

    /**
     * A table of rows edited by the admin repeater; stored as a list of arrays, read with
     * {@see GatewaySettings::rows()}. A setting only, never a payer field.
     *
     * @param list<array<string, mixed>> $columns repeater columns: `key`, `label` (i18n key), `type`
     *                                             (text, number, select, switch), `required`, `options`, `maxlength`…
     */
    public static function rows(string $key, array $columns): self
    {
        return new self($key, self::ROWS, columns: $columns);
    }

    public function required(bool $required = true): self
    {
        return $this->with(['required' => $required]);
    }

    public function default(mixed $value): self
    {
        return $this->with(['default' => $value]);
    }

    /** Core validator rules applied on top of the type. */
    public function rules(string ...$rules): self
    {
        return $this->with(['rules' => array_values($rules)]);
    }

    /** Shown in the form only while the toggle `$toggleKey` is on (receipt details under «send a receipt»). */
    public function shownWith(string $toggleKey): self
    {
        return $this->with(['shownWith' => $toggleKey]);
    }

    /**
     * A payer field core fills from the account (only {@see self::STEAM_ID} so far): a filled one is
     * not asked, and the payment page is skipped when no required field is left empty.
     */
    public function prefill(string $source): self
    {
        if ($source !== self::STEAM_ID) {
            throw new InvalidArgumentException("Unknown payer prefill [{$source}]");
        }

        return $this->with(['prefill' => $source]);
    }

    /** @param array<string, mixed> $changes */
    private function with(array $changes): self
    {
        return new self(...array_merge(get_object_vars($this), $changes));
    }
}
