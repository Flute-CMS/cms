<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Payment\Handlers;

use Flute\Admin\Packages\Payment\Support\BulkOutcome;
use Flute\Admin\Packages\Payment\Support\PaymentAuditor;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Authorization\AdminAuthorization;
use Flute\Core\Database\Entities\PaymentGateway;
use Throwable;

/**
 * Shared spine for the bulk gateway actions (enable / disable / delete).
 * Each id is authorized per record (IDOR gate); a denied row is skipped, never fails the batch.
 */
abstract class AbstractBulkGatewayAction
{
    abstract protected function ability(): string;

    abstract protected function apply(PaymentGateway $gateway): void;

    abstract protected function message(): string;

    abstract protected function auditAction(): string;

    /**
     * When true, audit runs before {@see apply()} (e.g. delete captures row metadata).
     */
    protected function auditBeforeApply(): bool
    {
        return false;
    }

    public function __invoke(PageContext $ctx): ActionResult
    {
        $ids = $ctx->input('selected', []);
        if (!is_array($ids) || $ids === []) {
            return ActionResult::make()->toast(__('admin-payment.messages.nothing_selected'), 'info');
        }

        $auth = app(AdminAuthorization::class);
        $auditor = new PaymentAuditor();
        $done = 0;

        foreach ($ids as $raw) {
            $id = (int) $raw;
            if ($id <= 0) {
                continue;
            }

            $gateway = PaymentGateway::findByPK($id);
            if ($gateway === null) {
                continue;
            }

            try {
                $auth->authorizeRecord($gateway, $this->ability(), 'admin.payments');
            } catch (Throwable) {
                continue;
            }

            try {
                if ($this->auditBeforeApply()) {
                    $auditor->gatewayEvent($gateway, $this->auditAction());
                }

                $this->apply($gateway);

                if (!$this->auditBeforeApply()) {
                    $auditor->gatewayEvent($gateway, $this->auditAction());
                }

                $done++;
            } catch (Throwable $e) {
                logs()->warning($e);
            }
        }

        cache()->delete('flute.payment_gateways');
        cache()->delete('flute.currencies');

        return BulkOutcome::toast(ActionResult::make(), __($this->message()), $done, count($ids) - $done)
            ->reload('gateways-table')
            ->withDedicatedAudit();
    }
}
