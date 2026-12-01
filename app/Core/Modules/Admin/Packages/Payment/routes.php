<?php

declare(strict_types = 1);

use Flute\Admin\Packages\Payment\Pages\ChargebackListPage;
use Flute\Admin\Packages\Payment\Pages\GatewayAddPage;
use Flute\Admin\Packages\Payment\Pages\GatewayEditPage;
use Flute\Admin\Packages\Payment\Pages\InvoiceListPage;
use Flute\Admin\Packages\Payment\Pages\InvoiceViewPage;
use Flute\Admin\Packages\Payment\Pages\PaymentListPage;
use Flute\Admin\Packages\Payment\Pages\PromoListPage;
use Flute\Admin\Packages\Payment\Pages\WebhookEventListPage;
use Flute\Core\Router\Router;

Router::page('/admin/payment/gateways', PaymentListPage::class);
Router::page('/admin/payment/gateways/add', GatewayAddPage::class)->name('admin.payment.gateways.add'); // before the {id} catch-all
Router::page('/admin/payment/gateways/{id}', GatewayEditPage::class);

Router::page('/admin/payment/invoices', InvoiceListPage::class);
Router::page('/admin/payment/invoices/{id}', InvoiceViewPage::class);
Router::page('/admin/payment/promo-codes', PromoListPage::class)->name('admin.payment.promo-codes');
Router::page('/admin/payment/chargebacks', ChargebackListPage::class);
Router::page('/admin/payment/events', WebhookEventListPage::class);
