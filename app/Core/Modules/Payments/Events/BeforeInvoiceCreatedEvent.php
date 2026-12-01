<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Events;

use Symfony\Contracts\EventDispatcher\Event;

class BeforeInvoiceCreatedEvent extends Event
{
    public const NAME = 'payment.before_invoice_created';

    protected string $gatewayName;

    protected int|float|string $amount;

    protected ?string $promo;

    protected ?string $currencyCode;

    protected array $additionalData = [];

    public function __construct(
        string $gatewayName,
        int|float|string $amount,
        ?string $promo = null,
        ?string $currencyCode = null,
        array $additionalData = [],
    ) {
        $this->gatewayName = $gatewayName;
        $this->amount = $amount;
        $this->promo = $promo;
        $this->currencyCode = $currencyCode;
        $this->additionalData = $additionalData;
    }

    public function getGatewayName(): string
    {
        return $this->gatewayName;
    }

    public function getAmount(): int|float|string
    {
        return $this->amount;
    }

    public function setAmount(int|float|string $amount): void
    {
        $this->amount = $amount;
    }

    public function getPromo(): ?string
    {
        return $this->promo;
    }

    public function setPromo(?string $promo): void
    {
        $this->promo = $promo;
    }

    public function getCurrencyCode(): ?string
    {
        return $this->currencyCode;
    }

    public function setCurrencyCode(?string $currencyCode): void
    {
        $this->currencyCode = $currencyCode;
    }

    public function getAdditionalData(): array
    {
        return $this->additionalData;
    }

    public function setAdditionalData(array $data): void
    {
        $this->additionalData = $data;
    }
}
