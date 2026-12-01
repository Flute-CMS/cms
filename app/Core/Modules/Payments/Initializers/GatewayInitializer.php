<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Initializers;

use Flute\Core\Database\Entities\PaymentGateway as PaymentGatewayEntity;
use Flute\Core\Modules\Payments\Events\RegisterPaymentFactoriesEvent;
use Flute\Core\Modules\Payments\Factories\GatewayFactory;
use Flute\Core\Modules\Payments\Gateway\GatewayRegistry;
use Flute\Core\Modules\Payments\Processors\PaymentProcessor;
use Flute\Core\Modules\Payments\Services\PaymentPromo;
use Omnipay\Common\Helper;
use Symfony\Component\EventDispatcher\EventDispatcher;

class GatewayInitializer
{
    private GatewayFactory $gatewayFactory;

    private PaymentProcessor $paymentProcessor;

    private PaymentPromo $promoValidator;

    /**
     * @param GatewayFactory   $gatewayFactory  Factory to create payment gateways.
     * @param PaymentPromo     $paymentPromo    Service to handle promo codes.
     * @param EventDispatcher  $eventDispatcher Event dispatcher for handling events.
     */
    public function __construct(
        GatewayFactory $gatewayFactory,
        PaymentPromo $paymentPromo,
        EventDispatcher $eventDispatcher,
    ) {
        $this->gatewayFactory = $gatewayFactory;
        $this->promoValidator = $paymentPromo;
        $this->paymentProcessor = new PaymentProcessor($this->gatewayFactory, $eventDispatcher);

        events()->dispatch(new RegisterPaymentFactoriesEvent(), RegisterPaymentFactoriesEvent::NAME);
    }

    /**
     * Whether a top-up is possible now: balance on and an enabled gateway row, not an installed adapter.
     */
    public function isTopUpAvailable(): bool
    {
        if (!config('app.balance_enabled', true)) {
            return false;
        }

        return $this->getAllGateways() !== [];
    }

    /**
     * Enabled gateway rows; the 1.x name stays for themes that still ask it.
     *
     * @return list<PaymentGatewayEntity>
     */
    public function getAllGateways(): array
    {
        return array_values(array_filter($this->stored(), static fn(object $g): bool => (bool) $g->enabled));
    }

    /**
     * Every gateway row, from the cache: asked on every page (is a top-up possible?), changed only in the admin.
     * Whatever writes a gateway deletes `flute.payment_gateways`.
     *
     * @return list<PaymentGatewayEntity>
     */
    public function stored(): array
    {
        return cache()->callback(
            'flute.payment_gateways',
            static fn(): array => PaymentGatewayEntity::query()->fetchAll(),
            3600,
        );
    }

    public function factory(): GatewayFactory
    {
        return $this->gatewayFactory;
    }

    public function processor(): PaymentProcessor
    {
        return $this->paymentProcessor;
    }

    public function promo(): PaymentPromo
    {
        return $this->promoValidator;
    }

    public function gateways(): GatewayRegistry
    {
        return app(GatewayRegistry::class);
    }

    public function gatewayExists(string $gateway): bool
    {
        return $this->gateways()->native($gateway) !== null || class_exists(Helper::getGatewayClassName($gateway));
    }
}
