<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Currency\Handlers;

use Flute\Admin\Packages\Currency\Services\CurrencyRateService;
use Flute\Admin\Support\ContentAuditRecorder;
use Flute\Admin\Support\SelectedIdNormalizer;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Authorization\AdminAuthorization;
use Flute\Core\Database\Entities\Currency;
use Throwable;

/**
 * Each id is authorized per record via the shared gate; one forbidden or missing row never fails the batch.
 */
final class BulkDeleteCurrenciesAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $ids = SelectedIdNormalizer::normalize($ctx->input('selected'));
        if ($ids === []) {
            return ActionResult::make()->toast(__('admin.bulk.nothing_selected'), 'info');
        }

        $auth = app(AdminAuthorization::class);
        $auditor = new ContentAuditRecorder();
        $done = 0;
        $skipped = 0;
        $anchor = CurrencyRateService::anchorState();

        foreach ($ids as $id) {
            $currency = Currency::findByPK($id);
            if ($currency === null) {
                $skipped++;
                continue;
            }

            try {
                $auth->authorizeRecord($currency, 'currency.delete', 'admin.currency');
            } catch (Throwable) {
                $skipped++;
                continue;
            }

            if ($currency->invoiced()) {
                $skipped++;
                continue;
            }

            $currency->clearPayments();
            $currency->save();
            $currency->delete();
            $auditor->currency('admin.currency.deleted', $currency);
            $done++;
        }

        $moved = app(CurrencyRateService::class)->followAnchor($anchor);
        cache()->delete('flute.currencies');

        $message = sprintf('%s: %d (skipped %d)', __('admin-currency.messages.delete_success'), $done, $skipped);

        return SaveCurrencyAction::anchorNotice(
            ActionResult::make()->toast($message, $done > 0 ? 'success' : 'info'),
            $moved,
        )
            ->reload('currencies-table')
            ->withDedicatedAudit();
    }
}
