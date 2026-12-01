<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Payment\Queries;

use Cycle\Database\Query\SelectQuery;
use DateTimeImmutable;
use DateTimeInterface;
use Flute\Admin\UI\Table\TableState;
use Flute\Core\Database\Entities\PaymentWebhookEvent;
use Flute\Core\Modules\Payments\Gateway\EventJournal;
use Flute\Core\Modules\Payments\Gateway\Money;
use Flute\Core\Modules\Payments\Services\Minor;
use Throwable;

/**
 * Read model of the gateway notification journal. List rows never carry the stored request: only find() reads it.
 */
final class WebhookEventListQuery
{
    public const STATES = [
        PaymentWebhookEvent::STATE_PROCESSED,
        PaymentWebhookEvent::STATE_FAILED,
        PaymentWebhookEvent::STATE_REJECTED,
        PaymentWebhookEvent::STATE_IGNORED,
        PaymentWebhookEvent::STATE_PROCESSING,
    ];

    private const TABLE = 'payment_webhook_events';

    private const LIST_COLUMNS = [
        'id',
        'gateway',
        'event_key',
        'event_id',
        'origin',
        'type',
        'transaction_id',
        'external_id',
        'amount_minor',
        'currency',
        'cumulative',
        'event_reason',
        'state',
        'reason',
        'attempts',
        'received_at',
    ];

    private const PERIODS = ['7d' => 7, '30d' => 30, '90d' => 90];

    /**
     * @return array{rows: list<array<string, mixed>>, total: int}
     */
    public function paginate(TableState $state): array
    {
        $total = $this->build($state)->count();

        $rows = $this
            ->build($state)
            ->columns(self::LIST_COLUMNS)
            ->orderBy('id', $state->sort() !== null && strtoupper($state->direction()) === 'ASC' ? 'ASC' : 'DESC')
            ->limit($state->perPage())
            ->offset($state->offset())
            ->fetchAll();

        return ['rows' => array_map(self::toRow(...), array_values($rows)), 'total' => $total];
    }

    /**
     * The latest notifications about one invoice, newest first.
     *
     * @return list<array<string, mixed>>
     */
    public function forInvoice(string $transactionId, int $limit = 20): array
    {
        if ($transactionId === '') {
            return [];
        }

        $rows = db()
            ->select(self::LIST_COLUMNS)
            ->from(self::TABLE)
            ->where('transaction_id', $transactionId)
            ->orderBy('id', 'DESC')
            ->limit($limit)
            ->fetchAll();

        return array_map(self::toRow(...), array_values($rows));
    }

    /** @return ?array<string, mixed> every column of one row, the masked request included */
    public static function find(int $id): ?array
    {
        $row = $id > 0 ? db()->select()->from(self::TABLE)->where('id', $id)->run()->fetch() : null;

        return is_array($row) ? $row : null;
    }

    /** @return array<string, string> gateways present in the journal */
    public static function gatewayOptions(): array
    {
        $options = [];
        foreach (db()->select('gateway')->distinct()->from(self::TABLE)->orderBy('gateway')->fetchAll() as $row) {
            $options[(string) $row['gateway']] = (string) $row['gateway'];
        }

        return $options;
    }

    /**
     * Only our own failure with a rebuildable event may be applied again: the event
     * was verified when it arrived. A refused or keyless row has nothing verified.
     *
     * @param array<string, mixed> $row
     */
    public static function replayable(array $row): bool
    {
        return ( $row['state'] ?? '' ) === PaymentWebhookEvent::STATE_FAILED && EventJournal::restore($row) !== null;
    }

    /**
     * Display fields shared by the list and the detail.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function toRow(array $row): array
    {
        $type = (string) ( $row['type'] ?? '' );
        $state = (string) $row['state'];
        $origin = (string) $row['origin'];
        $reason = (string) ( $row['reason'] ?? '' );
        $reasonKey = 'admin-payment.events.reasons.' . $reason;
        $reasonText = $reason !== '' ? (string) __($reasonKey) : '';

        return [
            'id' => (int) $row['id'],
            'receivedAt' => self::date($row['received_at'] ?? null),
            'gateway' => (string) $row['gateway'],
            'origin' => (string) __('admin-payment.events.origins.' . $origin),
            'type' => $type !== '' ? (string) __('admin-payment.events.types.' . $type) : '—',
            'transaction' => (string) ( $row['transaction_id'] ?? '' ),
            'amount' => self::amount($row),
            'state' => $state,
            'stateLabel' => (string) __('admin-payment.events.states.' . $state),
            'reason' => $reasonText === $reasonKey ? $reason : $reasonText,
            'attempts' => (int) ( $row['attempts'] ?? 1 ),
            'replayable' => self::replayable($row),
        ];
    }

    private function build(TableState $state): SelectQuery
    {
        $select = db()->select()->from(self::TABLE);
        $filters = $state->filters();

        $gateway = (string) ( $filters['gateway'] ?? '' );
        if ($gateway !== '') {
            $select->where('gateway', $gateway);
        }

        $status = (string) ( $filters['state'] ?? '' );
        if (in_array($status, self::STATES, true)) {
            $select->where('state', $status);
        }

        $days = self::PERIODS[(string) ( $filters['period'] ?? '' )] ?? null;
        if ($days !== null) {
            $select->where('received_at', '>=', ( new DateTimeImmutable() )->modify("-{$days} days"));
        }

        $q = trim($state->search());
        if ($q !== '') {
            // The index on transaction_id serves a prefix match; an invoice number is pasted whole.
            $like = addcslashes($q, '%_\\') . '%';
            $select->where(static function ($w) use ($like): void {
                $w->where('transaction_id', 'like', $like)->orWhere('external_id', 'like', $like);
            });
        }

        return $select;
    }

    /** @param array<string, mixed> $row */
    private static function amount(array $row): string
    {
        if (!isset($row['amount_minor'])) {
            return '—';
        }

        $minor = (int) $row['amount_minor'];
        $currency = isset($row['currency']) ? (string) $row['currency'] : null;

        try {
            // With a currency the column is ISO minor units; without one, a bare number x100.
            return $currency !== null
                ? Money::ofMinor($minor, $currency)->decimal() . ' ' . $currency
                : number_format(Minor::major($minor), 2, '.', ' ');
        } catch (Throwable) {
            return '—';
        }
    }

    private static function date(mixed $value): string
    {
        try {
            $at = $value instanceof DateTimeInterface ? $value : new DateTimeImmutable((string) $value);
        } catch (Throwable) {
            return '';
        }

        return $at->format(default_date_format());
    }
}
