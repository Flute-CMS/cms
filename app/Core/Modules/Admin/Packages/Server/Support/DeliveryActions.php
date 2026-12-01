<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Support;

use Flute\Admin\Support\AdminAuditRecorder;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Table\BulkAction;
use Flute\Admin\UI\Table\RowAction;
use Flute\Core\Authorization\AdminAuthorization;
use Flute\Core\Database\Entities\CommandDelivery;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Servers\CommandDeliveryQueue;
use Throwable;

/**
 * Retry and cancel on deliveries; each id is checked against the right to manage its server and skipped otherwise.
 */
final class DeliveryActions
{
    public const RETRY = 'retryDelivery';
    public const CANCEL = 'cancelDelivery';
    public const BULK_RETRY = 'bulkRetryDeliveries';
    public const BULK_CANCEL = 'bulkCancelDeliveries';

    /**
     * @param string $refresh what to show afterwards: a table id of the page schema, or a
     *                        URL when the table is not addressable (a server-page tab body)
     */
    public static function register(ActionRegistry $registry, string $refresh): ActionRegistry
    {
        foreach ([
            self::RETRY => 'retry',
            self::BULK_RETRY => 'retry',
            self::CANCEL => 'cancel',
            self::BULK_CANCEL => 'cancel',
        ] as $name => $verb) {
            $registry->register(ActionDescriptor::make($name)
                ->authorize('admin.servers')
                ->handler(static fn(PageContext $ctx): ActionResult => self::run($ctx, $verb, $refresh)));
        }

        return $registry;
    }

    /** @return list<RowAction> */
    public static function rowActions(): array
    {
        return [
            RowAction::make(self::RETRY, __('admin-server.deliveries.retry'))
                ->icon('sl.linear.restart')
                ->permission('admin.servers')
                ->visibleWhen(static fn(array $row): bool => in_array(
                    $row['status'] ?? '',
                    [CommandDelivery::STATUS_FAILED, CommandDelivery::STATUS_EXPIRED],
                    true,
                )),
            RowAction::make(self::CANCEL, __('admin-server.deliveries.cancel'))
                ->icon('sl.linear.close-circle')
                ->color('danger')
                ->permission('admin.servers')
                ->confirmText(__('admin-server.deliveries.confirm_cancel'))
                ->visibleWhen(
                    static fn(array $row): bool => ( $row['status'] ?? '' ) === CommandDelivery::STATUS_PENDING,
                ),
        ];
    }

    /** @return list<BulkAction> */
    public static function bulkActions(): array
    {
        return [
            BulkAction::make(self::BULK_RETRY, __('admin-server.deliveries.retry_selected'))->icon('sl.linear.restart'),
            BulkAction::make(self::BULK_CANCEL, __('admin-server.deliveries.cancel_selected'))
                ->icon('sl.linear.close-circle')
                ->color('danger')
                ->confirmText(__('admin-server.deliveries.confirm_cancel_selected')),
        ];
    }

    /** @param 'retry'|'cancel' $verb */
    public static function run(PageContext $ctx, string $verb, string $refresh): ActionResult
    {
        $selected = $ctx->input('selected');
        $ids = is_array($selected) ? $selected : [$ctx->input('id')];

        $queue = app(CommandDeliveryQueue::class);
        $auth = app(AdminAuthorization::class);
        $audit = new AdminAuditRecorder();
        $done = 0;
        $skipped = 0;

        foreach ($ids as $raw) {
            $delivery = CommandDelivery::findByPK((int) $raw);
            $server = $delivery !== null ? Server::findByPK($delivery->server_id) : null;

            try {
                if ($server === null) {
                    throw new \RuntimeException('The delivery or its server is gone.');
                }
                $auth->authorizeRecord($server, 'servers.update', 'admin.servers');
                $applied = $verb === 'retry' ? $queue->retry($delivery->id) : $queue->cancel($delivery->id);
            } catch (Throwable) {
                $applied = false;
            }

            if (!$applied) {
                $skipped++;

                continue;
            }

            $done++;
            $audit->record(
                $verb === 'retry' ? 'admin.server.delivery_retried' : 'admin.server.delivery_cancelled',
                'command_delivery',
                $delivery->id,
                [
                    'server_id' => $server->id,
                    'server' => $server->name,
                    'source' => $delivery->source_module,
                    'command' => mb_substr($delivery->command, 0, 200),
                    'dedupe_key' => $delivery->dedupe_key,
                ],
            );
        }

        $result = ActionResult::make()
            ->toast(__('admin-server.deliveries.' . ( $verb === 'retry' ? 'retried' : 'cancelled' ), [
                'done' => $done,
                'skipped' => $skipped,
            ]), $done > 0 ? 'success' : 'info')
            ->withDedicatedAudit();

        return str_contains($refresh, '/') ? $result->location($refresh) : $result->reload($refresh);
    }
}
