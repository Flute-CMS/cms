<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Events;

use Flute\Core\Database\Entities\PaymentInvoice;
use Omnipay\Common\Message\ResponseInterface;
use Symfony\Contracts\EventDispatcher\Event;

class PaymentFailedEvent extends Event
{
    public const NAME = 'payment.failed';

    protected ?ResponseInterface $response;

    /**
     * @param ?ResponseInterface $response set only by legacy Omnipay drivers
     * @param ?PaymentInvoice $invoice set only by gateway drivers that name the invoice
     */
    public function __construct(
        ?ResponseInterface $response = null,
        protected ?PaymentInvoice $invoice = null,
        protected string $reason = '',
    ) {
        $this->response = $response;
    }

    public function getResponse(): ?ResponseInterface
    {
        return $this->response;
    }

    public function getInvoice(): ?PaymentInvoice
    {
        return $this->invoice;
    }

    public function getReason(): string
    {
        return $this->reason;
    }
}
