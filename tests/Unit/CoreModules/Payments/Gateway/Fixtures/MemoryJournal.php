<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Payments\Gateway\Fixtures;

use Flute\Core\Database\Entities\PaymentWebhookEvent;
use Flute\Core\Modules\Payments\Gateway\EventJournal;
use Flute\Core\Modules\Payments\Gateway\GatewayEvent;
use Flute\Core\Modules\Payments\Gateway\OutcomeStatus;
use Flute\Core\Modules\Payments\Gateway\WebhookOutcome;
use RuntimeException;

/** The journal's claim rules without a database. */
final class MemoryJournal extends EventJournal
{
    /** @var list<array{key: string, state: string, reason: ?string, attempts: int, origin: string, http: array<string, string>, cumulative: bool, event_reason: string}> */
    public array $rows = [];

    /** @var list<array{gateway: string, origin: string, state: string, reason: ?string, http: array<string, string>}> */
    public array $notes = [];

    public bool $down = false;

    /** Another delivery of the same event closed the row first. */
    public bool $settledElsewhere = false;

    public function capture(string $gatewayId, GatewayEvent $event, string $origin, array $http = []): array
    {
        if ($this->down) {
            throw new RuntimeException('database is gone');
        }

        $key = $gatewayId . '|' . self::key($event);

        foreach ($this->rows as $id => $row) {
            if ($row['key'] === $key) {
                $this->rows[$id]['attempts']++;

                return ['id' => $id, 'processed' => $row['state'] === PaymentWebhookEvent::STATE_PROCESSED];
            }
        }

        $this->rows[] = [
            'key' => $key,
            'state' => PaymentWebhookEvent::STATE_PROCESSING,
            'reason' => null,
            'attempts' => 1,
            'origin' => $origin,
            'http' => $http,
            'cumulative' => $event->cumulative,
            'event_reason' => $event->reason,
        ];

        return ['id' => array_key_last($this->rows), 'processed' => false];
    }

    public function settle(int $id, string $reason): bool
    {
        if ($this->settledElsewhere || $this->rows[$id]['state'] === PaymentWebhookEvent::STATE_PROCESSED) {
            return false;
        }

        $this->rows[$id]['state'] = PaymentWebhookEvent::STATE_PROCESSED;
        $this->rows[$id]['reason'] = $reason;

        return true;
    }

    public function finish(int $id, WebhookOutcome $outcome): void
    {
        $this->rows[$id]['state'] = match ($outcome->status) {
            OutcomeStatus::Rejected => PaymentWebhookEvent::STATE_REJECTED,
            OutcomeStatus::Retry => PaymentWebhookEvent::STATE_FAILED,
            default => PaymentWebhookEvent::STATE_PROCESSED,
        };
        $this->rows[$id]['reason'] = $outcome->reason;
    }

    public function note(string $gatewayId, string $origin, string $state, ?string $reason, array $http = []): void
    {
        $this->notes[] = [
            'gateway' => $gatewayId,
            'origin' => $origin,
            'state' => $state,
            'reason' => $reason,
            'http' => $http,
        ];
    }
}
