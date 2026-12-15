<?php

declare(strict_types = 1);

namespace Flute\Core\Services;

use Flute\Core\Database\Entities\AuditLog;
use Flute\Core\Database\Entities\User;
use Throwable;

class AuditLogService
{
    private int $written = 0;

    /** Rows this instance has written: compared around a step, it tells whether the step left a record of its own. */
    public function written(): int
    {
        return $this->written;
    }

    /**
     * @param array<string,mixed>|null $payload
     *
     * @return ?AuditLog null = the row was not written (logged to `security`); "no audit, no action" checks this
     */
    public function record(
        string $action,
        string $entity,
        string|int|null $entityId = null,
        ?array $payload = null,
        ?User $actor = null,
        ?string $ip = null,
    ): ?AuditLog {
        try {
            $entry = new AuditLog();
            $entry->action = mb_substr($action, 0, 255, 'UTF-8');
            $entry->entity = mb_substr($entity, 0, 255, 'UTF-8');
            $entry->entityId = $entityId === null ? null : mb_substr((string) $entityId, 0, 255, 'UTF-8');
            $entry->actor = $this->attached($actor ?? $this->currentActor());
            $entry->ip = $ip ?? $this->currentIp();
            $entry->setPayload($this->sanitizePayload($payload));

            // save() answers false for a refused row instead of throwing; inside an open transaction
            // the write is only queued and a refusal surfaces at its commit.
            $entry->saveOrFail();
            $this->written++;

            return $entry;
        } catch (Throwable $e) {
            if (function_exists('logs')) {
                logs('security')->error('AuditLogService failed: ' . $e->getMessage());
            }

            return null;
        }
    }

    /**
     * @param array<array-key,mixed>|null $payload
     *
     * @return array<array-key,mixed>|null
     */
    private function sanitizePayload(?array $payload): ?array
    {
        if (!$payload) {
            return null;
        }

        $sanitized = [];
        foreach ($payload as $key => $value) { // @mago-expect analysis:mixed-assignment
            if (is_scalar($value) || $value === null) {
                $sanitized[$key] = $value;

                continue;
            }

            if (is_array($value)) {
                $sanitized[$key] = $this->sanitizePayload($value);
            }
        }

        return $sanitized === [] ? null : $sanitized;
    }

    /** A schema refresh or an emptied heap detaches the viewer; saving a row that points at it would insert the user again. */
    private function attached(?User $actor): ?User
    {
        if ($actor === null || !isset($actor->id) || orm()->getHeap()->has($actor)) {
            return $actor;
        }

        return User::findByPK($actor->id);
    }

    private function currentActor(): ?User
    {
        if (!function_exists('user')) {
            return null;
        }

        try {
            $current = user()->getCurrentUser();

            return $current instanceof User ? $current : null;
        } catch (Throwable) {
            return null;
        }
    }

    private function currentIp(): ?string
    {
        if (!function_exists('request')) {
            return null;
        }

        try {
            $ip = request()->ip();

            // The request's stand-in for "no client address" (a console run, a queue job) is not an address.
            return $ip === '0.0.0.0' ? null : $ip;
        } catch (Throwable) {
            return null;
        }
    }
}
