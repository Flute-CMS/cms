<?php

declare(strict_types = 1);

namespace Flute\Core\Api\Envelope;

use Flute\Core\Api\Exceptions\ApiException;

final class ApiResponse
{
    private function __construct(
        public readonly mixed $data,
        /** @var array<string, mixed> */
        public readonly array $meta,
        /** @var list<array{code: string, message: string, details?: array<string, mixed>}> */
        public readonly array $errors,
        public readonly int $status,
    ) {
    }

    /**
     * @param array<string, mixed> $meta
     */
    public static function ok(mixed $data, array $meta = [], int $status = 200): self
    {
        return new self($data, $meta, [], $status);
    }

    public static function fromException(ApiException $exception): self
    {
        return new self(
            null,
            [],
            [[
                'code' => $exception->errorCode,
                'message' => $exception->getMessage(),
                'details' => $exception->details,
            ]],
            $exception->httpStatus,
        );
    }

    /** @param array<string, mixed> $details */
    public static function error(string $code, string $message, int $status = 400, array $details = []): self
    {
        return new self(
            null,
            [],
            [[
                'code' => $code,
                'message' => $message,
                'details' => $details,
            ]],
            $status,
        );
    }

    /**
     * Empty `meta` is a JSON object, as the contract shows (`"meta":{}`): a typed client parses it as a map.
     *
     * @return array{data: mixed, meta: array<string, mixed>|\stdClass, errors: list<array<string, mixed>>}
     */
    public function toArray(): array
    {
        return [
            'data' => $this->data,
            'meta' => $this->meta === [] ? new \stdClass() : $this->meta,
            'errors' => $this->errors,
        ];
    }

    public function isOk(): bool
    {
        return $this->errors === [];
    }
}
