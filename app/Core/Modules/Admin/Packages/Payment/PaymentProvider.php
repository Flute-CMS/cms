<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Payment;

use Flute\Admin\Packages\Payment\Listeners\InvoiceSearchListener;
use Flute\Admin\Packages\Payment\Surfaces\InvoiceChargebackSurface;
use Flute\Admin\Packages\Payment\Surfaces\InvoiceMarkPaidSurface;
use Flute\Admin\Packages\Payment\Surfaces\InvoiceRefundSurface;
use Flute\Admin\Packages\Payment\Surfaces\PromoCreateSurface;
use Flute\Admin\Packages\Payment\Surfaces\PromoEditSurface;
use Flute\Admin\Packages\Payment\Surfaces\WebhookEventSurface;
use Flute\Admin\Packages\Search\Events\AdminSearchEvent;
use Flute\Admin\Support\AbstractAdminPackage;
use Flute\Admin\UI\Surface\AdminSurfaceRegistry;

class PaymentProvider extends AbstractAdminPackage
{
    /**
     * {@inheritdoc}
     */
    public function initialize(): void
    {
        parent::initialize();

        $this->loadRoutesFromFile('routes.php');

        $this->loadViews('Resources/views', 'admin-payment');

        $this->loadTranslations('Resources/lang');

        Support\PaymentCharts::register();
        app(\Flute\Admin\UI\Home\HomeProviderRegistry::class)->register(new Home\PaymentHomeProvider());

        events()->addListener(AdminSearchEvent::NAME, [InvoiceSearchListener::class, 'handle']);

        $this->registerScss('Resources/assets/sass/payment.scss');

        $registry = app(AdminSurfaceRegistry::class);
        $registry->register(new PromoCreateSurface());
        $registry->register(new PromoEditSurface());
        $registry->register(new InvoiceChargebackSurface());
        $registry->register(new InvoiceRefundSurface());
        $registry->register(new InvoiceMarkPaidSurface());
        $registry->register(new WebhookEventSurface());
    }

    /**
     * {@inheritdoc}
     */
    public function getPermissions(): array
    {
        return ['admin', 'admin.gateways'];
    }

    public function getPriority(): int
    {
        return 17;
    }
}
