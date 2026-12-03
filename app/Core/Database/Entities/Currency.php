<?php

namespace Flute\Core\Database\Entities;

use Cycle\ActiveRecord\ActiveRecord;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Relation\ManyToMany;
use Cycle\Annotated\Annotation\Table;
use Cycle\Annotated\Annotation\Table\Index;
use Cycle\ORM\Entity\Behavior;

#[Entity]
#[Table(indexes: [new Index(columns: ['code'], unique: true)])]
#[Behavior\CreatedAt(field: 'createdAt', column: 'created_at')]
#[Behavior\UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class Currency extends ActiveRecord
{
    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'string')]
    public string $code;

    #[Column(type: 'decimal(10,2)')]
    public float $minimum_value;

    #[Column(type: 'decimal(18,8)')]
    public float $exchange_rate;

    /** @var array<int, float>|null Decoded transparently by the JSON typecast. */
    #[Column(type: 'string', nullable: true, typecast: 'json')]
    public ?array $preset_amounts = null;

    #[Column(type: 'boolean', default: false)]
    public bool $auto_rate = false;

    #[Column(type: 'decimal(5,2)', default: 0)]
    public float $rate_markup = 0;

    /** @var list<PaymentGateway> */
    #[ManyToMany(target: 'PaymentGateway', through: 'CurrencyPaymentGateway')]
    public array $paymentGateways = [];

    #[Column(type: 'datetime')]
    public \DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    public ?\DateTimeImmutable $updatedAt = null;

    public function addPayment(PaymentGateway $paymentGateway): void
    {
        if (!in_array($paymentGateway, $this->paymentGateways, true)) {
            $this->paymentGateways[] = $paymentGateway;
        }
    }

    public function clearPayments(): void
    {
        $this->paymentGateways = [];
    }

    public function hasPayment(PaymentGateway $paymentGateway): bool
    {
        // By id: a loose in_array compares every field and walks the related entities.
        foreach ($this->paymentGateways as $gateway) {
            if (
                $gateway === $paymentGateway
                || isset($gateway->id, $paymentGateway->id) && $gateway->id === $paymentGateway->id
            ) {
                return true;
            }
        }

        return false;
    }

    public function hasPaymentByKey(string $gateway): bool
    {
        foreach ($this->paymentGateways as $paymentGateway) {
            if (!$paymentGateway instanceof PaymentGateway) {
                continue;
            }

            if ($paymentGateway->name === $gateway) {
                return true;
            }
        }

        return false;
    }

    public function invoiced(): bool
    {
        return PaymentInvoice::query()->where('currency_id', $this->id)->count() > 0;
    }

    /** @return array<int, float> */
    public function getPresetAmounts(): array
    {
        return $this->preset_amounts ?? [];
    }

    /** @param array<int, float> $amounts */
    public function setPresetAmounts(array $amounts): void
    {
        $amounts = array_values(array_filter(array_map('floatval', $amounts), static fn($v) => $v > 0));
        sort($amounts);
        $this->preset_amounts = $amounts ?: null;
    }

    public function removePayment(PaymentGateway $paymentGateway): void
    {
        $this->paymentGateways = array_values(array_filter(
            $this->paymentGateways,
            static fn($pg) => $pg !== $paymentGateway,
        ));
    }
}
