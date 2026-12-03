<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Currency\Handlers;

use Flute\Admin\Packages\Currency\Services\CurrencyRateService;
use Flute\Admin\Support\ContentAuditRecorder;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Authorization\AdminAuthorization;
use Flute\Core\Database\Entities\Currency;

/**
 * Each auto-rate currency is gated per record before the bulk refresh; CurrencyRateService performs the fetch and save.
 */
final class UpdateAllRatesAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $auth = app(AdminAuthorization::class);
        foreach (Currency::query()->where('auto_rate', true)->fetchAll() as $currency) {
            $auth->authorizeRecord($currency, 'currency.update', 'admin.currency');
        }

        $updated = ( new CurrencyRateService() )->updateAutoRates();

        if ($updated === null) {
            return ActionResult::make()->toast(__('admin-currency.messages.rates_fetch_error'), 'warning');
        }
        if ($updated === 0) {
            return ActionResult::make()
                ->toast(__('admin-currency.messages.no_auto_currencies'), 'warning')
                ->reload('currencies-table');
        }

        ( new ContentAuditRecorder() )->currencyRatesUpdated(['updated' => $updated]);

        return ActionResult::make()
            ->toast(__('admin-currency.messages.rates_updated', ['count' => $updated]), 'success')
            ->reload('currencies-table')
            ->withDedicatedAudit();
    }
}
