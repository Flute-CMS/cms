<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Gateway\Support;

use Flute\Core\Modules\Payments\Gateway\Field;
use Flute\Core\Modules\Payments\Gateway\GatewayDefinition;
use Flute\Core\Modules\Payments\Gateway\GatewaySettings;
use Flute\Core\Modules\Payments\Gateway\Notification;

/**
 * Turns a gateway notification into what the journal may keep. Removed: the gateway's
 * secret settings (by value, in every common encoding), anything under a key or header
 * that names a credential or a signature, card numbers beyond the last four digits,
 * CVV, and most of every e-mail address and phone number.
 */
final class NotificationMasker
{
    public const MAX_BODY = 16384;

    private const MAX_HEADERS = 50;
    private const MAX_HEADER_VALUE = 512;
    private const MASK = '***';

    /** A switch or a choice (`signAlgo` = `sha256`) is named like a secret but holds none: by value it would wipe the body. */
    private const NEVER_SECRET = [Field::TOGGLE, Field::SELECT];

    private const NAMED_SECRET_MIN = 4;

    public const SECRET_NAME = 'secret|pass|pwd|salt|token|sig|private|key|cvv|cvc|cvn|csc|hash|hmac|md5|sha\d|crc|checksum|auth|cookie|digest|credential';
    private const CARD_KEY = '/pan$|card(?:_?(?:number|num|no|pan|mask))?$/i';
    private const PHONE_KEY = '/phone|msisdn|mobile|(?:^|_)tel(?:$|_)/i';

    /** @var list<string> */
    private readonly array $needles;

    /** @param list<string> $secrets values that must never be stored */
    public function __construct(array $secrets = [])
    {
        $needles = [];

        foreach ($secrets as $secret) {
            if ($secret === '') {
                continue;
            }

            array_push(
                $needles,
                $secret,
                urlencode($secret),
                rawurlencode($secret),
                base64_encode($secret),
                htmlspecialchars($secret, ENT_QUOTES),
                trim((string) json_encode($secret), '"'),
                trim((string) json_encode($secret, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), '"'),
            );
        }

        $needles = array_values(array_unique(array_filter(
            $needles,
            static fn(string $needle): bool => $needle !== '',
        )));
        // Longest first: a short secret must not cut a longer one into unmasked halves.
        usort($needles, static fn(string $a, string $b): int => strlen($b) <=> strlen($a));

        $this->needles = $needles;
    }

    public static function for(GatewayDefinition $definition, GatewaySettings $settings): self
    {
        $secrets = [];

        foreach ($definition->fields as $field) {
            $value = $settings->string($field->key);
            // A secret the driver declared as plain text is still caught by its name.
            if (
                $field->type === Field::SECRET
                || !in_array($field->type, self::NEVER_SECRET, true) && self::namedSecret($field->key, $value)
            ) {
                $secrets[] = $value;
            }
        }

        return new self($secrets);
    }

    /**
     * A legacy driver has no definition: its secrets are the settings named like one.
     *
     * @param array<array-key, mixed> $settings
     */
    public static function forLegacy(array $settings): self
    {
        $secrets = [];

        foreach ($settings as $key => $value) {
            if (
                is_scalar($value)
                && !is_bool($value)
                && self::namedSecret((string) $key, (string) $value)
                && stripos((string) $key, 'public') === false
            ) {
                $secrets[] = (string) $value;
            }
        }

        return new self($secrets);
    }

    /** @return array{http_method: string, ip: string, headers: string, body: string} journal columns */
    public function snapshot(Notification $notification): array
    {
        $body = $this->body($notification->payload());

        if ($notification->raw() !== '' && $notification->queryString() !== '') {
            $body = self::cut($body . "\n?" . $this->body($notification->queryString()), self::MAX_BODY);
        }

        return [
            'http_method' => substr($notification->method, 0, 4),
            'ip' => substr($notification->ip(), 0, 45),
            'headers' => $this->headers($notification->headers()),
            'body' => $body,
        ];
    }

    public function body(string $body): string
    {
        // By value first, on the bytes as they came: parsing below may split a secret.
        $body = $this->withoutSecrets(mb_scrub($body, 'UTF-8'));
        $trimmed = ltrim($body);
        $json = $trimmed !== '' && ( $trimmed[0] === '{' || $trimmed[0] === '[' ) ? json_decode($body, true) : null;

        if (is_array($json)) {
            $masked = (string) json_encode(
                $this->walk($json),
                JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE,
            );
        } elseif (preg_match('/^[^=&\s<]+=\S*$/', $body) === 1) {
            $masked = $this->form($body);
        } else {
            $masked = $this->text($this->markup($body));
        }

        // Masked in full, cut afterwards: cutting first could leave half a secret at the edge.
        return self::cut($this->withoutSecrets($masked), self::MAX_BODY);
    }

    /**
     * @param array<string, string> $headers
     *
     * @return string JSON object
     */
    public function headers(array $headers): string
    {
        $masked = [];

        foreach (array_slice($headers, 0, self::MAX_HEADERS, true) as $name => $value) {
            $masked[(string) $name] = self::namesSecret((string) $name)
                ? self::MASK
                : self::cut($this->text(mb_scrub($value, 'UTF-8')), self::MAX_HEADER_VALUE);
        }

        return (string) json_encode($masked, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_FORCE_OBJECT);
    }

    /** A flag or mode under a secret-looking name (`hash_mode` = `1`) would otherwise wipe every `1` of the body. */
    private static function namedSecret(string $name, string $value): bool
    {
        return strlen($value) >= self::NAMED_SECRET_MIN && self::namesSecret($name);
    }

    private static function namesSecret(string $name): bool
    {
        return preg_match('/' . self::SECRET_NAME . '/i', $name) === 1;
    }

    private static function cut(string $value, int $bytes): string
    {
        return strlen($value) <= $bytes ? $value : mb_strcut($value, 0, $bytes, 'UTF-8');
    }

    private static function tail(string $value, int $digits): string
    {
        $all = (string) preg_replace('/\D/', '', $value);

        return self::MASK . ( strlen($all) > $digits ? substr($all, -$digits) : '' );
    }

    private function withoutSecrets(string $value): string
    {
        return $this->needles === [] ? $value : str_replace($this->needles, self::MASK, $value);
    }

    /**
     * @param array<array-key, mixed> $data
     *
     * @return array<array-key, mixed>
     */
    private function walk(array $data): array
    {
        foreach ($data as $key => $value) {
            $data[$key] = $this->value((string) $key, $value);
        }

        return $data;
    }

    private function value(string $key, mixed $value): mixed
    {
        if (self::namesSecret($key)) {
            return self::MASK;
        }

        if (is_array($value)) {
            return $this->walk($value);
        }

        if (!is_string($value) && !is_int($value) && !is_float($value)) {
            return $value;
        }

        if (preg_match(self::CARD_KEY, $key) === 1) {
            return self::tail((string) $value, 4);
        }

        if (preg_match(self::PHONE_KEY, $key) === 1) {
            return self::tail((string) $value, 2);
        }

        // A string may carry its own JSON or form (`data` of a signed envelope): its keys are masked too.
        $masked = $this->text($this->markup((string) $value));

        return $masked === (string) $value ? $value : $masked;
    }

    private function form(string $body): string
    {
        $pairs = [];

        foreach (explode('&', $body) as $pair) {
            [$key, $value] = array_pad(explode('=', $pair, 2), 2, null);
            $key = urldecode($key);

            $pairs[] = $value === null
                ? rawurlencode($this->text($key))
                : rawurlencode($key) . '=' . rawurlencode((string) $this->value($key, urldecode($value)));
        }

        return implode('&', $pairs);
    }

    /** XML elements, attributes and `key=value` / `key: value` pairs named like a secret. */
    private function markup(string $body): string
    {
        $name = '[\w:.\-]*(?:' . self::SECRET_NAME . ')[\w:.\-]*';

        $body = (string) preg_replace(
            '/<(' . $name . ')(\s[^>]*)?>[^<]*<\/\1>/i',
            '<$1$2>' . self::MASK . '</$1>',
            $body,
        );

        return (string) preg_replace(
            '/(' . $name . ')(["\']?\s*[=:]\s*)("[^"]*"|\'[^\']*\'|[^\s&,;<>"\']+)/i',
            '$1$2' . self::MASK,
            $body,
        );
    }

    /** Rules that need no key: secrets by value, card numbers, e-mail addresses, phone numbers. */
    private function text(string $value): string
    {
        $value = $this->withoutSecrets($value);

        $value = (string) preg_replace_callback(
            '/(?<![\d*])(?:\d[ -]?){12,18}\d(?!\d)/',
            static function (array $match): string {
                $digits = (string) preg_replace('/\D/', '', $match[0]);

                return str_repeat('*', strlen($digits) - 4) . substr($digits, -4);
            },
            $value,
        );

        $value = (string) preg_replace(
            '/([A-Za-z0-9._%+\-])[A-Za-z0-9._%+\-]*@((?:[A-Za-z0-9\-]+\.)+[A-Za-z]{2,})/',
            '$1' . self::MASK . '@$2',
            $value,
        );

        return (string) preg_replace_callback(
            '/\+\d[\d ()\-.]{7,17}\d/',
            static fn(array $match): string => '+' . self::tail($match[0], 2),
            $value,
        );
    }
}
