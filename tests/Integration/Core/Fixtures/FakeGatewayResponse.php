<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Fixtures;

use Omnipay\Common\Message\ResponseInterface;

final class FakeGatewayResponse implements ResponseInterface
{
    public function __construct(
        private array $input,
    ) {
    }

    public function getData(): array
    {
        return [
            'invoice_id' => $this->input['invoice_id'] ?? null,
            'amount' => $this->input['amount'] ?? null,
        ];
    }

    public function getRequest()
    {
        return null;
    }

    public function isSuccessful(): bool
    {
        return true;
    }

    public function isRedirect(): bool
    {
        return false;
    }

    public function isCancelled(): bool
    {
        return false;
    }

    public function getMessage(): ?string
    {
        return null;
    }

    public function getCode(): ?string
    {
        return null;
    }

    public function getTransactionReference(): ?string
    {
        return null;
    }

    public function getTransactionId(): string
    {
        return empty($this->input['unsigned_id']) ? (string) ( $this->input['invoice_id'] ?? '' ) : '';
    }

    /**
     * Simulates a driver that never returns a signature-verified amount: the processor falls back to raw payload fields or refuses.
     */
    public function getAmount(): ?string
    {
        if (!empty($this->input['unsigned_only'])) {
            return null;
        }

        return isset($this->input['amount']) ? (string) $this->input['amount'] : null;
    }
}
