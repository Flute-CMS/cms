<?php

declare(strict_types = 1);

namespace Flute\Core\Platform\Exceptions;

class PlatformException extends \RuntimeException
{
    private string $envelopeCode;
    private ?string $requestId;
    private array $details;
    private int $httpStatus;

    public function __construct(
        string $message,
        string $envelopeCode = '',
        ?string $requestId = null,
        array $details = [],
        int $httpStatus = 0,
    ) {
        parent::__construct($message);

        $this->envelopeCode = $envelopeCode;
        $this->requestId = $requestId;
        $this->details = $details;
        $this->httpStatus = $httpStatus;
    }

    public function envelopeCode(): string
    {
        return $this->envelopeCode;
    }

    public function requestId(): ?string
    {
        return $this->requestId;
    }

    public function details(): array
    {
        return $this->details;
    }

    public function httpStatus(): int
    {
        return $this->httpStatus;
    }

    /** What the admin reads: a known platform code in their language, any other code a general line. */
    public function reason(): string
    {
        $key = 'admin-marketplace.errors.' . str_replace('.', '_', $this->envelopeCode);
        $text = $this->envelopeCode === '' ? $key : __($key, $this->reasonParameters());
        if ($text !== $key) {
            return $text;
        }

        return (
            $this->httpStatus > 0
                ? __('admin-marketplace.errors.platform_status', ['status' => $this->httpStatus])
                : __('admin-marketplace.errors.unknown')
        );
    }

    /** @return array<string, string> */
    private function reasonParameters(): array
    {
        $parameters = [];
        foreach ($this->details as $name => $value) {
            $values = array_filter(is_array($value) ? $value : [$value], is_scalar(...));
            $parameters[(string) $name] = mb_substr(implode(', ', array_map(strval(...), $values)), 0, 80);
        }

        return $parameters;
    }

    public static function fromResponse(int $httpStatus, string $body, ?string $requestId): self
    {
        $decoded = json_decode($body, true);
        $decoded = is_array($decoded) ? $decoded : [];

        $code = is_string($decoded['code'] ?? null) ? $decoded['code'] : '';
        $message = is_string($decoded['message'] ?? null) && $decoded['message'] !== ''
            ? $decoded['message']
            : ( $code !== '' ? $code : 'Platform request failed with status ' . $httpStatus );
        $resolvedRequestId = is_string($decoded['request_id'] ?? null) ? $decoded['request_id'] : $requestId;
        $details = is_array($decoded['details'] ?? null) ? $decoded['details'] : [];

        if ($httpStatus === 429) {
            return new PlatformRateLimitException($message, $code, $resolvedRequestId, $details, $httpStatus);
        }

        if ($httpStatus === 401 || $httpStatus === 403) {
            return new PlatformAuthException($message, $code, $resolvedRequestId, $details, $httpStatus);
        }

        return new self($message, $code, $resolvedRequestId, $details, $httpStatus);
    }
}
