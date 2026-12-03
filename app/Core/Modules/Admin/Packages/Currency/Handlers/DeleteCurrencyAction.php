<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Currency\Handlers;

use Flute\Admin\Packages\Currency\Services\CurrencyRateService;
use Flute\Admin\Support\ContentAuditRecorder;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\Currency;

/**
 * The per-record IDOR gate runs upstream via authorizeRecord; this handler clears M2M links, deletes and busts the cache.
 */
final class DeleteCurrencyAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = (int) $ctx->input('id');
        $currency = $id > 0 ? Currency::findByPK($id) : null;

        if ($currency === null) {
            return ActionResult::make()->toast(__('admin-currency.messages.currency_not_found'), 'error');
        }

        if ($currency->invoiced()) {
            return ActionResult::make()->toast(__('admin-currency.messages.currency_in_use'), 'error');
        }

        $anchor = CurrencyRateService::anchorState();
        $currency->clearPayments();
        $currency->save();
        $currency->delete();

        ( new ContentAuditRecorder() )->currency('admin.currency.deleted', $currency);

        $moved = app(CurrencyRateService::class)->followAnchor($anchor);
        cache()->delete('flute.currencies');

        return SaveCurrencyAction::anchorNotice(
            ActionResult::make()->toast(__('admin-currency.messages.delete_success'), 'success'),
            $moved,
        )
            ->reload('currencies-table')
            ->withDedicatedAudit();
    }
}
