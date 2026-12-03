<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Events;

use Symfony\Contracts\EventDispatcher\Event;

class BeforePaymentEvent extends Event
{
    public const NAME = 'payment.before';

    protected int|float|string $amount;

    protected ?string $promo;

    public function __construct(int|float|string $amount, ?string $promo = null)
    {
        $this->amount = $amount;
        $this->promo = $promo;
    }

    public function getAmount(): int|float|string
    {
        return $this->amount;
    }

    public function getPromo(): ?string
    {
        return $this->promo;
    }
}
