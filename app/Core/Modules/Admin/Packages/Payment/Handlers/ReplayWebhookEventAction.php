<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Payment\Handlers;

use Flute\Admin\Packages\Payment\Pages\InvoiceViewPage;
use Flute\Admin\Packages\Payment\Pages\WebhookEventListPage;
use Flute\Admin\Packages\Payment\Queries\WebhookEventListQuery;
use Flute\Admin\Packages\Payment\Surfaces\WebhookEventSurface;
use Flute\Admin\Support\AdminAuditRecorder;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Modules\Payments\Gateway\EventJournal;
use Flute\Core\Modules\Payments\Gateway\GatewayIntake;
use Flute\Core\Modules\Payments\Gateway\OutcomeStatus;

/**
 * Applies again a notification that failed on our side. It was verified on arrival; rebuilt from the journal row, it
 * goes through the same intake as a gateway delivery, so it claims the same row and the credit and reversal guards
 * decide: a second press changes nothing.
 */
final class ReplayWebhookEventAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $row = WebhookEventListQuery::find((int) $ctx->input('id'));
        $event = $row !== null && WebhookEventListQuery::replayable($row) ? EventJournal::restore($row) : null;

        if ($row === null || $event === null) {
            return ActionResult::make()->toast(__('admin-payment.events.replay_unavailable'), 'error');
        }

        $gateway = (string) $row['gateway'];
        $outcome = app(GatewayIntake::class)->apply($event, $gateway, 'replay');

        ( new AdminAuditRecorder() )->record('admin.payment.event_replayed', 'payment.event', (int) $row['id'], [
            'gateway' => $gateway,
            'type' => $event->type->value,
            'transaction_id' => $event->transactionId,
            'external_id' => $event->externalId,
            'outcome' => $outcome->status->value,
            'reason' => $outcome->reason,
        ]);

        [$message, $tone] = match ($outcome->status) {
            OutcomeStatus::Accepted => ['replay_accepted', 'success'],
            OutcomeStatus::Duplicate, OutcomeStatus::Ignored => ['replay_duplicate', 'info'],
            OutcomeStatus::Rejected => ['replay_rejected', 'error'],
            OutcomeStatus::Retry => ['replay_failed', 'error'],
        };

        return ActionResult::make()
            ->toast(__('admin-payment.events.' . $message), $tone)
            ->closeSurface(WebhookEventSurface::ID)
            ->reload(WebhookEventListPage::TABLE)
            ->reload(InvoiceViewPage::HEADER)
            ->reload(InvoiceViewPage::BODY)
            ->withDedicatedAudit();
    }
}
