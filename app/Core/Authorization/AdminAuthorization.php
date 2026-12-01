<?php

declare(strict_types = 1);

namespace Flute\Core\Authorization;

use Flute\Core\Authorization\Contracts\GateSession;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Throwable;

/**
 * Shared record-level authorization gate for admin mutating actions.
 *
 * Default deny: a registered policy decides; without one, the caller's fallback permission does; with neither, deny.
 */
final class AdminAuthorization
{
    public function __construct(
        private readonly GateSession $users,
        private readonly PolicyRegistry $policies,
    ) {
    }

    /**
     * Authorizes a mutating admin action against a single record, throwing 403
     * on deny.
     *
     * @param object      $record             the entity about to be mutated
     * @param string      $ability            the per-record ability (e.g. "roles.update")
     * @param string|null $fallbackPermission the string permission to fall back to
     *                                         when no policy covers $record
     *                                         (null = deny: an unauthorized record
     *                                         action is never permitted implicitly).
     *                                         Required on purpose — a caller that
     *                                         omitted it under the old allow-default
     *                                         must fail loudly, not silently 403.
     *
     * @throws AccessDeniedHttpException when the action is not permitted
     */
    public function authorizeRecord(object $record, string $ability, ?string $fallbackPermission): void
    {
        if (!$this->allowsRecord($record, $ability, $fallbackPermission)) {
            throw new AccessDeniedHttpException(sprintf(
                'Not authorized to perform "%s" on %s.',
                $ability,
                $record::class,
            ));
        }
    }

    /**
     * Non-throwing variant of authorizeRecord(), for bulk loops and command-bar visibility.
     */
    public function allowsRecord(object $record, string $ability, ?string $fallbackPermission): bool
    {
        if (!$this->users->isLoggedIn()) {
            return false;
        }

        try {
            $covered = $this->policyCovers($record, $ability);
        } catch (Throwable) {
            // A policy that cannot be resolved must not hand the decision to the weaker page permission.
            return false;
        }

        if ($covered) {
            // A policy owns this record/ability — let it (and its audit hook) decide.
            return $this->users->canOn($ability, $record);
        }

        $this->logFallback($record, $ability, $fallbackPermission);

        if ($fallbackPermission === null) {
            return false;
        }

        return $this->users->can($fallbackPermission);
    }

    private function policyCovers(object $record, string $ability): bool
    {
        $policy = $this->policies->policyFor($record);

        return $policy !== null && method_exists($policy, PolicyRegistry::abilityMethod($ability));
    }

    private function logFallback(object $record, string $ability, ?string $fallbackPermission): void
    {
        try {
            logs()->debug(sprintf(
                'AdminAuthorization: no policy for %s ability "%s"; %s',
                $record::class,
                $ability,
                $fallbackPermission === null
                    ? 'no fallback permission given — denying'
                    : sprintf('falling back to string permission "%s"', $fallbackPermission),
            ));
        } catch (Throwable) {
            // @mago-expect lint:no-empty-catch-clause Logging unavailable (early bootstrap / tests) — fallback decision already made.
        }
    }
}
