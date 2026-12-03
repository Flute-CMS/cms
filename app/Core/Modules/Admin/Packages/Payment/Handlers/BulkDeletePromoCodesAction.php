<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Payment\Handlers;

use Flute\Admin\Packages\Payment\Support\BulkOutcome;
use Flute\Admin\Packages\Payment\Support\PaymentAuditor;
use Flute\Admin\Support\SelectedIdNormalizer;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Authorization\AdminAuthorization;
use Flute\Core\Database\Entities\PromoCode;
use Throwable;

/**
 * Bulk-delete the selected promo codes; a forbidden or failing row never aborts the batch.
 */
final class BulkDeletePromoCodesAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $ids = SelectedIdNormalizer::normalize($ctx->input('selected'));
        if ($ids === []) {
            return ActionResult::make()->toast(__('admin-payment.messages.nothing_selected'), 'info');
        }

        $auth = app(AdminAuthorization::class);
        $auditor = new PaymentAuditor();
        $done = 0;

        foreach ($ids as $id) {
            $code = PromoCode::findByPK($id);
            if ($code === null) {
                continue;
            }

            try {
                $auth->authorizeRecord($code, 'promo-codes.delete', 'admin.payments');
            } catch (Throwable) {
                continue;
            }

            try {
                $auditor->promoDeleted($code);
                $code->delete();
                $done++;
            } catch (Throwable $e) {
                logs()->warning($e);
            }
        }

        return BulkOutcome::toast(
            ActionResult::make(),
            __('admin-payment.messages.promo_deleted'),
            $done,
            count($ids) - $done,
        )
            ->reload('promo-table')
            ->withDedicatedAudit();
    }
}
