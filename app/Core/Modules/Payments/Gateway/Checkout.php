<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Gateway;

use DateTimeImmutable;
use InvalidArgumentException;

/**
 * What the payer sees next: redirect, form, payment details, widget or the gateway's own script.
 */
final class Checkout
{
    public const REDIRECT = 'redirect';
    public const FORM = 'form';
    public const INSTRUCTIONS = 'instructions';
    public const IFRAME = 'iframe';
    public const SCRIPT = 'script';
    public const WIDGET = 'widget';

    /**
     * @param array<string, scalar> $fields
     * @param list<array{label: string, value: string, copy?: bool}> $lines
     * @param array<string, mixed> $argument
     * @param list<string> $origins
     */
    private function __construct(
        public readonly string $kind,
        public readonly ?string $url = null,
        public readonly array $fields = [],
        public readonly string $method = 'GET',
        public readonly array $lines = [],
        public readonly ?string $qr = null,
        public readonly ?DateTimeImmutable $expiresAt = null,
        public readonly ?string $externalId = null,
        public readonly ?string $call = null,
        public readonly array $argument = [],
        public readonly ?ProofReview $review = null,
        public readonly string $glue = '',
        public readonly array $origins = [],
    ) {
    }

    public static function redirect(string $url): self
    {
        return new self(self::REDIRECT, self::httpUrl($url));
    }

    /** @param array<string, scalar> $fields */
    public static function form(string $action, array $fields, string $method = 'POST'): self
    {
        $method = strtoupper($method);
        if ($method !== 'POST' && $method !== 'GET') {
            throw new InvalidArgumentException('Checkout form method must be GET or POST');
        }

        foreach ($fields as $name => $value) {
            if (!is_scalar($value)) {
                throw new InvalidArgumentException("Checkout form field [{$name}] must be scalar");
            }
        }

        return new self(self::FORM, self::httpUrl($action), $fields, $method);
    }

    /**
     * @param list<array{label: string, value: string, copy?: bool}> $lines
     * @param ?string $qr payload the page renders as a QR code
     */
    public static function instructions(array $lines, ?string $qr = null, ?DateTimeImmutable $expiresAt = null): self
    {
        if ($lines === [] && ( $qr === null || $qr === '' )) {
            throw new InvalidArgumentException('Checkout instructions need at least one line or a QR payload');
        }

        foreach ($lines as $line) {
            if (!is_array($line) || !is_string($line['label'] ?? null) || !is_string($line['value'] ?? null)) {
                throw new InvalidArgumentException('A checkout line needs a text label and a text value');
            }
        }

        return new self(self::INSTRUCTIONS, lines: array_values($lines), qr: $qr, expiresAt: $expiresAt);
    }

    public static function iframe(string $url): self
    {
        return new self(self::IFRAME, self::httpUrl($url));
    }

    /**
     * Load the gateway's library from `$src` and call the global `$call` (dotted: `pay.start`) with
     * `$argument` (JSON). The page lets scripts come only from the library's host.
     *
     * @param array<string, mixed> $argument
     */
    public static function script(string $src, string $call, array $argument): self
    {
        if (preg_match('/^[A-Za-z_$][\w$]*(\.[A-Za-z_$][\w$]*)*$/', $call) !== 1) {
            throw new InvalidArgumentException('Checkout script call must be a dotted global name');
        }

        if (json_encode($argument) === false) {
            throw new InvalidArgumentException('Checkout script argument must be JSON');
        }

        return new self(self::SCRIPT, self::httpUrl($src), call: $call, argument: $argument);
    }

    /**
     * The gateway's widget in a frame: loads `$src`, runs the driver's `$glue` with `$config`.
     * `$glue` defines `FluteWidget.start = function (config, ui) {…}`, `ui` = {mount, ready, paid, closed, failed}.
     * Only `$src` and `$origins` are reachable; a token may go into the config, a secret never.
     *
     * @param array<string, mixed> $config
     * @param list<string> $origins further https origins the widget loads from or talks to
     * @param array<string, string> $data `data-*` attributes the library reads from its own tag (a public key)
     */
    public static function widget(
        string $src,
        string $glue,
        array $config,
        array $origins = [],
        array $data = [],
    ): self {
        foreach ($data as $name => $value) {
            if (preg_match('/^[a-z][a-z0-9-]{0,40}$/', (string) $name) !== 1 || !is_string($value)) {
                throw new InvalidArgumentException('Checkout widget data attributes are lower-case names with text');
            }
        }

        if (trim($glue) === '') {
            throw new InvalidArgumentException('Checkout widget needs its glue script');
        }

        if (json_encode($config) === false) {
            throw new InvalidArgumentException('Checkout widget config must be JSON');
        }

        return new self(
            self::WIDGET,
            self::httpUrl($src),
            fields: $data,
            argument: $config,
            glue: $glue,
            origins: array_values(array_unique(array_map(ScriptCheckoutPage::origin(...), [$src, ...$origins]))),
        );
    }

    /** The gateway's own id of this payment. */
    public function externalId(string $id): self
    {
        return new self(...array_merge(get_object_vars($this), ['externalId' => $id]));
    }

    public function until(DateTimeImmutable $expiresAt): self
    {
        return new self(...array_merge(get_object_vars($this), ['expiresAt' => $expiresAt]));
    }

    /** @param array{label: string, value: string, copy?: bool} $line */
    public function firstLine(array $line): self
    {
        return new self(...array_merge(get_object_vars($this), ['lines' => [$line, ...$this->lines]]));
    }

    /** The payer transfers by these details and sends a proof; staff credit the invoice. */
    public function review(ProofReview $review): self
    {
        return new self(...array_merge(get_object_vars($this), ['review' => $review]));
    }

    /**
     * A GET form as one address: the fields go after the address's query and before its fragment.
     */
    public function getFormUrl(): string
    {
        [$address, $fragment] = array_pad(explode('#', (string) $this->url, 2), 2, null);

        if ($this->fields !== []) {
            $address .= ( str_contains($address, '?') ? '&' : '?' ) . http_build_query($this->fields);
        }

        return $address . ( $fragment !== null ? '#' . $fragment : '' );
    }

    private static function httpUrl(string $url): string
    {
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        if ($scheme !== 'https' && $scheme !== 'http') {
            throw new InvalidArgumentException('Checkout URL must be an absolute http(s) URL');
        }

        return $url;
    }
}
