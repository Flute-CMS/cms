<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Action;

use Flute\Admin\Support\AdminAuditRecorder;
use Flute\Admin\UI\Home\Setup\SetupChecklist;
use Flute\Admin\UI\PageContext;
use Flute\Core\Authorization\ElevationClass;
use Flute\Core\Http\WriteGuard;
use RuntimeException;

/**
 * Resolves a named action against a registry. Only names a Page registered can run; unknown or unauthorized ones map to 404 / 403.
 */
final class ActionExecutor
{
    /**
     * @param (callable(class-string): callable)|null $resolver
     * @param (callable(?string, ElevationClass, ?int): void)|null $elevationGuard invoked before a step-up
     *                                                                 action runs; throws
     *                                                                 ElevationRequiredException when
     *                                                                 the session is not elevated.
     *                                                                 Null => step-up not wired (inert).
     * @param (callable(object, string, ?string): void)|null $recordAuthorizer enforces per-record
     *                                                                 authorization (record, ability,
     *                                                                 fallback permission) for actions
     *                                                                 that declare a record guard;
     *                                                                 throws AccessDeniedHttpException
     *                                                                 (403) on deny. Null => per-record
     *                                                                 gate not wired (inert), so the
     *                                                                 existing string-permission gate
     *                                                                 alone applies (current behaviour).
     * @param bool $auditsOpenActions false where visitors act too: only an action that asks for a right
     *                                or a confirmed login then leaves a generic audit row.
     * @param WriteGuard|null $writeGuard asked before any action that is not read-only; a refusal answers with an
     *                                    error toast (none for a background action) and the handler never runs.
     */
    public function __construct(
        private $resolver = null,
        private $elevationGuard = null,
        private $recordAuthorizer = null,
        private bool $auditsOpenActions = true,
        private ?WriteGuard $writeGuard = null,
    ) {
    }

    public function execute(ActionRegistry $registry, string $name, PageContext $context): ActionResult
    {
        $action = $registry->get($name);

        if ($action === null) {
            throw new ActionNotFoundException($name);
        }

        if (!$action->isAuthorized($context)) {
            throw new ActionUnauthorizedException($name);
        }

        // Before the step-up: a refused write must not first ask for the password.
        $refusal = $action->isReadOnly() ? null : $this->writeGuard?->refusal($name, $context);
        if ($refusal !== null) {
            return $action->isBackground() ? ActionResult::make() : ActionResult::make()->toast($refusal, 'error');
        }

        if ($this->elevationGuard !== null && $action->needsElevation($context)) {
            ( $this->elevationGuard )(
                $action->elevationReason($context),
                $action->elevationClass(),
                $action->elevationAccount($context),
            );
        }

        $this->authorizeRecord($action, $context);

        $recorder = new AdminAuditRecorder();
        $written = $recorder->written();
        $audited =
            !$action->isReadOnly()
            && ( $this->auditsOpenActions || $action->permissions() !== [] || $action->needsElevation($context) );

        $result = $action->run(
            $context,
            $this->resolver ?? static function (string $class): callable {
                throw new RuntimeException(sprintf(
                    'Cannot resolve admin UI action "%s" without an action resolver.',
                    $class,
                ));
            },
        );

        // A handler that recorded what it did needs no generic row beside its own.
        if ($audited && $recorder->written() === $written) {
            $this->auditAction($recorder, $name, $context, $result);
        }

        if ($result->isOk()) {
            SetupChecklist::forgetPending();
            // A read (a pager, a lookup) changes no setup step: the checklist is not asked again.
            if (!$action->isReadOnly()) {
                $result->event('flute:setup.changed');
            }
        }

        return $result;
    }

    private function auditAction(
        AdminAuditRecorder $recorder,
        string $name,
        PageContext $context,
        ActionResult $result,
    ): void {
        if (!$result->isOk() || $result->hasDedicatedAudit()) {
            return;
        }

        $recorder->recordAction($name, $context);
    }

    /**
     * Per-record gate: skipped when no authorizer is wired, the action declares no guard, or no record resolves; a deny throws 403.
     */
    private function authorizeRecord(ActionDescriptor $action, PageContext $context): void
    {
        if ($this->recordAuthorizer === null || !$action->hasRecordGuard()) {
            return;
        }

        /** @var array{resolver: callable(PageContext): ?object, ability: string, fallback: ?string} $guard */
        $guard = $action->recordGuard();
        $record = $guard['resolver']($context);

        if (!is_object($record)) {
            return;
        }

        ( $this->recordAuthorizer )($record, $guard['ability'], $guard['fallback']);
    }
}
