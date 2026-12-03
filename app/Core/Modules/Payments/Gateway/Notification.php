<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Gateway;

use Flute\Core\Modules\Payments\Exceptions\InvalidNotification;
use Flute\Core\Modules\Payments\Gateway\Support\Sign;
use SimpleXMLElement;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Request;

/**
 * An incoming gateway request. The body is kept byte for byte: signatures are
 * computed over raw(), never over a re-encoded copy.
 */
final class Notification
{
    /** @var array<string, string> */
    private readonly array $headers;

    /**
     * @param array<string, mixed> $headers
     * @param array<string, mixed> $query
     * @param array<string, mixed> $form
     */
    public function __construct(
        public readonly NotificationKind $kind,
        public readonly string $method,
        private readonly string $raw = '',
        array $headers = [],
        private readonly array $query = [],
        private readonly array $form = [],
        private readonly string $ip = '',
        public readonly string $action = '',
        private readonly string $rawQuery = '',
    ) {
        $normalized = [];
        foreach ($headers as $name => $value) {
            $value = is_array($value) ? reset($value) : $value;
            if (is_scalar($value)) {
                $normalized[strtolower((string) $name)] = (string) $value;
            }
        }
        $this->headers = $normalized;
    }

    public static function fromRequest(Request $request, NotificationKind $kind): self
    {
        return new self(
            $kind,
            strtoupper($request->getMethod()),
            (string) $request->getContent(),
            $request->headers->all(),
            $request->query->all(),
            $request->request->all(),
            (string) $request->getClientIp(),
            self::actionOf($request),
            (string) $request->server->get('QUERY_STRING', ''),
        );
    }

    /** Request attribute of the webhook address that carries the gateway's own path tail. */
    public const ACTION = '_gateway_action';

    private static function actionOf(Request $request): string
    {
        $action = $request->attributes->get(self::ACTION);

        return is_string($action) && preg_match('/^[a-z0-9_-]{1,32}$/', $action) === 1 ? $action : '';
    }

    public function raw(): string
    {
        return $this->raw;
    }

    /** The body, or — when the request has none — its form and query fields, for the journal. */
    public function payload(): string
    {
        return $this->raw !== '' ? $this->raw : http_build_query($this->form + $this->query);
    }

    /**
     * The query string byte for byte as it arrived — for a gateway that signs its own encoding of the query,
     * where queryString() (rebuilt from the parsed array) would hide repeated keys.
     */
    public function rawQuery(): string
    {
        return $this->rawQuery;
    }

    public function queryString(): string
    {
        return http_build_query($this->query);
    }

    /** @return array<string, string> lower-case name => value */
    public function headers(): array
    {
        return $this->headers;
    }

    /** A form field, else a query parameter. Arrays are not returned. */
    public function input(string $key, ?string $default = null): ?string
    {
        $value = $this->form[$key] ?? $this->query[$key] ?? null;

        return is_scalar($value) ? (string) $value : $default;
    }

    public function query(string $key): ?string
    {
        $value = $this->query[$key] ?? null;

        return is_scalar($value) ? (string) $value : null;
    }

    /**
     * @throws InvalidNotification the body is not a JSON object or array
     *
     * @return array<array-key, mixed>
     */
    public function json(): array
    {
        $decoded = json_decode($this->raw, true);
        if (!is_array($decoded)) {
            throw new InvalidNotification('Notification body is not JSON');
        }

        return $decoded;
    }

    /** @throws InvalidNotification the body is not XML, or carries a DOCTYPE */
    public function xml(): SimpleXMLElement
    {
        // A DOCTYPE is the only way to declare entities; no gateway needs one.
        if (stripos($this->raw, '<!DOCTYPE') !== false) {
            throw new InvalidNotification('Notification XML must not carry a DOCTYPE');
        }

        $previous = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($this->raw, SimpleXMLElement::class, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (!$xml instanceof SimpleXMLElement) {
            throw new InvalidNotification('Notification body is not XML');
        }

        // The byte search above does not see a DOCTYPE written in UTF-16; the parsed document does.
        if (dom_import_simplexml($xml)->ownerDocument?->doctype !== null) {
            throw new InvalidNotification('Notification XML must not carry a DOCTYPE');
        }

        return $xml;
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    /**
     * 't=1,v1=ab' => ['t' => '1', 'v1' => 'ab'].
     *
     * @return array<string, string>
     */
    public function headerPairs(string $name): array
    {
        $pairs = [];
        foreach (explode(',', (string) $this->header($name)) as $part) {
            [$key, $value] = array_pad(explode('=', $part, 2), 2, null);
            if ($value !== null && trim($key) !== '') {
                $pairs[trim($key)] = trim($value);
            }
        }

        return $pairs;
    }

    /** Client address as core resolves it (trusted proxies applied). */
    public function ip(): string
    {
        return $this->ip;
    }

    /**
     * Constant-time comparison. Hex digests compare case-insensitively.
     *
     * @throws InvalidNotification
     */
    public function requireSignature(string $expected, ?string $actual): void
    {
        if (!Sign::equals($expected, $actual)) {
            throw new InvalidNotification('Notification signature mismatch');
        }
    }

    /**
     * @param list<string> $cidrs single addresses or CIDR ranges, IPv4 and IPv6
     *
     * @throws InvalidNotification
     */
    public function requireIp(array $cidrs): void
    {
        if ($this->ip === '' || !IpUtils::checkIp($this->ip, $cidrs)) {
            throw new InvalidNotification('Notification came from an address outside the allowlist');
        }
    }

    /** @throws InvalidNotification */
    public function requireFresh(int $timestamp, int $windowSeconds = 300): void
    {
        if (abs(time() - $timestamp) > $windowSeconds) {
            throw new InvalidNotification('Notification timestamp is outside the accepted window');
        }
    }
}
