<?php

declare(strict_types = 1);

namespace Flute\Core\Services\Concerns\UserService;

use Flute\Core\Authorization\PolicyRegistry;
use Flute\Core\Services\AuditLogService;
use Throwable;

/**
 * Per-record (policy) authorization, split out of HandlesUserPermissions; a trait so tests can override its protected seams.
 */
trait HandlesRecordAuthorization
{
    /**
     * Per-record ability check: `canOn('users.edit', $userEntity)`.
     *
     * When a policy is registered for the record class, the policy decides;
     * a record without a registered policy is denied.
     */
    public function canOn(string $ability, object $record): bool
    {
        return $this->can($ability, $record);
    }

    /**
     * Dispatches a per-record ability check into the policy layer.
     *
     * Default deny: no policy registered for the record class (or the
     * PolicyRegistry cannot be resolved) -> deny. A registered policy without
     * the ability method -> deny (secure-by-default).
     */
    protected function checkRecordPermission(string $ability, object $record): bool
    {
        try {
            if (!$this->isLoggedIn()) {
                return false;
            }

            $policy = $this->policyRegistry()?->policyFor($record);

            if ($policy === null) {
                $this->logMissingPolicyDenial($ability, $record);
                $this->auditRecordDenied($ability, $record);

                return false;
            }

            $method = PolicyRegistry::abilityMethod($ability);

            if (!method_exists($policy, $method)) {
                $this->auditRecordDenied($ability, $record);

                return false;
            }

            $allowed = (bool) $policy->{$method}($this->currentUser, $record);

            if (!$allowed) {
                $this->auditRecordDenied($ability, $record);
            }

            return $allowed;
        } catch (Throwable $e) {
            if (!$this->permissionFailureLogged) {
                logs('database')->warning('Record permission check failed: ' . $e->getMessage(), [
                    'ability' => $ability,
                    'record' => $record::class,
                ]);

                $this->permissionFailureLogged = true;
            }

            return false;
        }
    }

    protected function policyRegistry(): ?PolicyRegistry
    {
        try {
            return app(PolicyRegistry::class);
        } catch (Throwable) {
            return null;
        }
    }

    protected function logMissingPolicyDenial(string $ability, object $record): void
    {
        try {
            logs()->warning(sprintf(
                'Record authorization for %s denied: no policy registered for ability "%s" (default deny, docs/11 §12.2)',
                $record::class,
                $ability,
            ));
        } catch (Throwable) {
            // @mago-expect lint:no-empty-catch-clause Logging is unavailable (early bootstrap / tests) — the denial is already chosen.
        }
    }

    /**
     * Audit hook: a per-record ability check denied (potential IDOR probe).
     * Rate-limited per actor+ability+entityClass so a probe
     * loop cannot flood the audit table — at most one row per 60s window.
     *
     * The dedupe key deliberately OMITS the entity id: the canonical IDOR
     * probe iterates ids (1,2,3,…,N) against one ability/class, so keying on
     * the id would mint a fresh row per id and defeat the anti-flood bound.
     * Collapsing per actor+ability+class means a burst leaves a single row
     * (the first denied id is still captured in that row's payload).
     *
     * Strictly additive and fail-soft: every step is wrapped so a hook failure
     * can never change the deny outcome already chosen by the caller.
     */
    protected function auditRecordDenied(string $ability, object $record): void
    {
        try {
            $actorId = $this->currentUser->id ?? 'guest';
            $entityClass = $record::class;
            $entityId = $this->recordEntityId($record);

            $dedupeKey = sprintf(
                'authz.record_denied.%s.%s.%s',
                $actorId,
                preg_replace('/[^A-Za-z0-9_.-]/', '_', $ability),
                preg_replace('/[^A-Za-z0-9_]/', '_', $entityClass),
            );

            // Only record once per window; subsequent denies in the window are
            // deduped so a probe burst leaves a single audit row.
            if ($this->recordDeniedAlreadySeen($dedupeKey)) {
                return;
            }

            $this->writeRecordDeniedAudit($ability, $entityClass, $entityId);
        } catch (Throwable $e) {
            try {
                logs('security')->warning('authz.record_denied audit hook failed: ' . $e->getMessage());
            } catch (Throwable) {
                // @mago-expect lint:no-empty-catch-clause Logging unavailable (early bootstrap / tests) — deny already chosen.
            }
        }
    }

    /**
     * Rate-limit seam: returns true if the dedupe key was seen within the
     * window (and so this deny must NOT be re-recorded); otherwise marks the
     * key for 60s and returns false. Overridable in tests.
     */
    protected function recordDeniedAlreadySeen(string $dedupeKey): bool
    {
        $cache = cache();

        if ($cache->has($dedupeKey)) {
            return true;
        }

        $cache->set($dedupeKey, 1, 60);

        return false;
    }

    /**
     * Persistence seam: writes the audit row. Overridable in tests.
     */
    protected function writeRecordDeniedAudit(string $ability, string $entityClass, string|int|null $entityId): void
    {
        app(AuditLogService::class)->record('authz.record_denied', $entityClass, $entityId, ['ability' => $ability]);
    }

    private function recordEntityId(object $record): string|int|null
    {
        try {
            $id = $record->id ?? null;

            return is_int($id) || is_string($id) ? $id : null;
        } catch (Throwable) {
            return null;
        }
    }
}
