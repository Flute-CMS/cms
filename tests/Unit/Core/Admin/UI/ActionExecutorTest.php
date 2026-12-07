<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin\UI;

use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionExecutor;
use Flute\Admin\UI\Action\ActionNotFoundException;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\Action\ActionUnauthorizedException;
use Flute\Admin\UI\PageContext;
use Flute\Core\Exceptions\ElevationRequiredException;
use Flute\Core\Http\WriteGuard;
use Flute\Tests\Support\FluteTestCase;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

final class ActionExecutorTest extends FluteTestCase
{
    private function registry(): ActionRegistry
    {
        return ( new ActionRegistry() )->register(ActionDescriptor::make('ban')
            ->authorize('admin.users.ban')
            ->handler(static fn(PageContext $ctx) => ActionResult::make()->toast(
                'Banned user ' . $ctx->routeParam('id'),
            )));
    }

    public function test_unknown_action_throws_not_found(): void
    {
        $this->expectException(ActionNotFoundException::class);

        ( new ActionExecutor() )->execute($this->registry(), 'nope', PageContext::permissive());
    }

    public function test_unauthorized_action_throws(): void
    {
        $ctx = new PageContext([], ['id' => 5], static fn(array $perms) => false);

        $this->expectException(ActionUnauthorizedException::class);

        ( new ActionExecutor() )->execute($this->registry(), 'ban', $ctx);
    }

    public function test_authorized_inline_handler_runs(): void
    {
        $ctx = new PageContext([], ['id' => 5], static fn(array $perms) => in_array('admin.users.ban', $perms, true));

        $result = ( new ActionExecutor() )->execute($this->registry(), 'ban', $ctx);

        self::assertSame('Banned user 5', $result->operations()[0]['payload']['message']);
    }

    public function test_class_string_handler_resolved_via_resolver(): void
    {
        $registry = ( new ActionRegistry() )->register(ActionDescriptor::make(
            'noop',
        )->handler(FakeActionHandler::class));

        $executor = new ActionExecutor(static fn(string $class): callable => new $class());

        $result = $executor->execute($registry, 'noop', PageContext::permissive());

        self::assertSame('handled', $result->operations()[0]['payload']['message']);
    }

    public function test_no_permissions_means_allowed(): void
    {
        $registry = ( new ActionRegistry() )->register(ActionDescriptor::make('open')->handler(
            static fn() => ActionResult::make()->toast('ok'),
        ));

        // Authorizer denies everything, but action declares no permission.
        $ctx = new PageContext([], [], static fn() => false);

        $result = ( new ActionExecutor() )->execute($registry, 'open', $ctx);
        self::assertTrue($result->isOk());
    }

    public function test_elevation_guard_runs_for_action_marked_requires_elevation(): void
    {
        $registry = ( new ActionRegistry() )->register(ActionDescriptor::make('delete')
            ->requiresElevation()
            ->handler(static fn() => ActionResult::make()->toast('deleted')));

        $guard = static function (): void {
            throw new ElevationRequiredException();
        };

        $this->expectException(ElevationRequiredException::class);

        ( new ActionExecutor(null, $guard) )->execute($registry, 'delete', PageContext::permissive());
    }

    public function test_elevation_guard_not_called_for_normal_action(): void
    {
        $registry = ( new ActionRegistry() )->register(ActionDescriptor::make('open')->handler(
            static fn() => ActionResult::make()->toast('ok'),
        ));

        $called = false;
        $guard = static function () use (&$called): void {
            $called = true;
        };

        $result = ( new ActionExecutor(null, $guard) )->execute($registry, 'open', PageContext::permissive());

        self::assertFalse($called);
        self::assertTrue($result->isOk());
    }

    public function test_elevation_guard_absent_means_no_enforcement(): void
    {
        $registry = ( new ActionRegistry() )->register(ActionDescriptor::make('delete')
            ->requiresElevation()
            ->handler(static fn() => ActionResult::make()->toast('deleted')));

        // No guard injected (default wiring absent) => action still runs.
        $result = ( new ActionExecutor() )->execute($registry, 'delete', PageContext::permissive());

        self::assertTrue($result->isOk());
    }

    public function test_requires_elevation_predicate_is_evaluated_against_context(): void
    {
        $registry = ( new ActionRegistry() )->register(ActionDescriptor::make('delete')
            ->requiresElevation(static fn(PageContext $ctx): bool => $ctx->routeParam('id') === 'critical')
            ->handler(static fn() => ActionResult::make()->toast('deleted')));

        $guard = static function (): void {
            throw new ElevationRequiredException();
        };

        // Non-critical id => predicate false => guard skipped => runs.
        $safe = ( new ActionExecutor(null, $guard) )->execute(
            $registry,
            'delete',
            PageContext::permissive([], ['id' => 'safe']),
        );
        self::assertTrue($safe->isOk());

        // Critical id => predicate true => guard enforced.
        $this->expectException(ElevationRequiredException::class);
        ( new ActionExecutor(null, $guard) )->execute(
            $registry,
            'delete',
            PageContext::permissive([], ['id' => 'critical']),
        );
    }

    private function recordGuardRegistry(): ActionRegistry
    {
        return ( new ActionRegistry() )->register(ActionDescriptor::make('delete-role')
            // String-permission gate passes for both actors below; the record
            // gate is what differentiates them.
            ->authorize('admin.roles')
            ->authorizeRecord(
                static fn(PageContext $ctx): object => new FakeRoleRecord((int) $ctx->routeParam('priority')),
                'roles.delete',
                'admin.roles',
            )
            ->handler(static fn(PageContext $ctx) => ActionResult::make()->toast(
                'Deleted role ' . $ctx->routeParam('id'),
            )));
    }

    /**
     * Record authorizer: an actor may delete only records at or below their own priority.
     */
    private function priorityAuthorizer(int $actorPriority): callable
    {
        return static function (object $record, string $ability, ?string $fallback) use ($actorPriority): void {
            if ($record instanceof FakeRoleRecord && $record->priority > $actorPriority) {
                throw new AccessDeniedHttpException(sprintf(
                    'Not authorized to perform "%s" on %s.',
                    $ability,
                    $record::class,
                ));
            }
        };
    }

    public function test_record_gate_blocks_lower_privileged_actor(): void
    {
        $registry = $this->recordGuardRegistry();
        // Actor priority 5 tries to delete a role of priority 9 (higher).
        $ctx = new PageContext([], ['id' => 7, 'priority' => 9], static fn() => true);

        $executor = new ActionExecutor(null, null, $this->priorityAuthorizer(5));

        $this->expectException(AccessDeniedHttpException::class);

        $executor->execute($registry, 'delete-role', $ctx);
    }

    public function test_record_gate_allows_permitted_actor_success_path_intact(): void
    {
        $registry = $this->recordGuardRegistry();
        // Actor priority 9 deletes a role of priority 5 (at/below) — allowed.
        $ctx = new PageContext([], ['id' => 7, 'priority' => 5], static fn() => true);

        $executor = new ActionExecutor(null, null, $this->priorityAuthorizer(9));

        $result = $executor->execute($registry, 'delete-role', $ctx);

        self::assertSame('Deleted role 7', $result->operations()[0]['payload']['message']);
    }

    public function test_record_gate_inert_when_no_record_authorizer_wired(): void
    {
        $registry = $this->recordGuardRegistry();
        // Lower-privileged actor, but NO record authorizer injected => current
        // behaviour (string gate only) preserved, no over-blocking.
        $ctx = new PageContext([], ['id' => 7, 'priority' => 9], static fn() => true);

        $result = ( new ActionExecutor() )->execute($registry, 'delete-role', $ctx);

        self::assertSame('Deleted role 7', $result->operations()[0]['payload']['message']);
    }

    public function test_record_gate_skipped_when_resolver_yields_no_record(): void
    {
        $registry = ( new ActionRegistry() )->register(ActionDescriptor::make('delete-role')
            ->authorize('admin.roles')
            ->authorizeRecord(static fn(): ?object => null, 'roles.delete', 'admin.roles')
            ->handler(static fn() => ActionResult::make()->toast('ok')));

        // Authorizer would deny any record, but resolver returns null => skipped.
        $denyAll = static function (object $r, string $a, ?string $f): void {
            throw new AccessDeniedHttpException('nope');
        };

        $result = ( new ActionExecutor(null, null, $denyAll) )->execute(
            $registry,
            'delete-role',
            new PageContext([], [], static fn() => true),
        );

        self::assertTrue($result->isOk());
    }

    public function test_record_gate_not_triggered_for_action_without_record_guard(): void
    {
        // A plain action (no authorizeRecord) must never invoke the record
        // authorizer, even when one is wired.
        $registry = ( new ActionRegistry() )->register(ActionDescriptor::make('open')->handler(
            static fn() => ActionResult::make()->toast('ok'),
        ));

        $called = false;
        $authorizer = static function () use (&$called): void {
            $called = true;
        };

        $result = ( new ActionExecutor(null, null, $authorizer) )->execute(
            $registry,
            'open',
            PageContext::permissive(),
        );

        self::assertFalse($called);
        self::assertTrue($result->isOk());
    }

    public function test_dedicated_audit_flag_survives_execution(): void
    {
        $registry = ( new ActionRegistry() )->register(ActionDescriptor::make('deleteUser')->handler(
            static fn() => ActionResult::make()->toast('deleted')->withDedicatedAudit(),
        ));

        $result = ( new ActionExecutor() )->execute($registry, 'deleteUser', PageContext::permissive());

        self::assertTrue($result->isOk());
        self::assertTrue($result->hasDedicatedAudit());
    }

    public function test_validation_failure_result_is_not_ok(): void
    {
        $registry = ( new ActionRegistry() )->register(ActionDescriptor::make(
            'saveUser',
        )->handler(static fn() => ActionResult::make()->validationErrors(['name' => 'required'])));

        $result = ( new ActionExecutor() )->execute($registry, 'saveUser', PageContext::permissive());

        self::assertFalse($result->isOk());
        self::assertFalse($result->hasDedicatedAudit());
    }

    public function test_a_write_guard_refusal_answers_with_an_error_toast_and_never_runs_the_handler(): void
    {
        $ran = false;
        $registry = ( new ActionRegistry() )->register(ActionDescriptor::make('save')->handler(static function () use (
            &$ran,
        ): ActionResult {
            $ran = true;

            return ActionResult::make()->toast('saved');
        }));
        $asked = [];
        $guard = new WriteGuard();
        $guard->refuseWith(static function (string $action) use (&$asked): string {
            $asked[] = $action;

            return 'read only';
        });

        $result = ( new ActionExecutor(writeGuard: $guard) )->execute($registry, 'save', PageContext::permissive());

        self::assertFalse($ran);
        self::assertSame(['save'], $asked);
        self::assertSame('flute:toast', $result->operations()[0]['event']);
        self::assertSame(
            ['message' => 'read only', 'type' => 'error'],
            array_intersect_key($result->operations()[0]['payload'], ['message' => true, 'type' => true]),
        );
    }

    public function test_a_read_only_action_runs_past_a_refusing_write_guard(): void
    {
        $registry = ( new ActionRegistry() )->register(ActionDescriptor::make('page')
            ->readOnly()
            ->handler(static fn() => ActionResult::make()->toast('page 2')));
        $guard = new WriteGuard();
        $guard->refuseWith(static fn(): string => 'read only');

        $result = ( new ActionExecutor(writeGuard: $guard) )->execute($registry, 'page', PageContext::permissive());

        self::assertSame('page 2', $result->operations()[0]['payload']['message']);
    }

    public function test_a_refused_background_action_is_skipped_without_a_toast(): void
    {
        $ran = false;
        $registry = ( new ActionRegistry() )->register(ActionDescriptor::make('view')
            ->background()
            ->handler(static function () use (&$ran): ActionResult {
                $ran = true;

                return ActionResult::make();
            }));
        $guard = new WriteGuard();
        $guard->refuseWith(static fn(): string => 'read only');

        $result = ( new ActionExecutor(writeGuard: $guard) )->execute($registry, 'view', PageContext::permissive());

        self::assertFalse($ran);
        self::assertSame([], $result->operations());
    }

    public function test_a_guard_that_lets_the_action_through_changes_nothing(): void
    {
        $guard = new WriteGuard();
        $guard->refuseWith(static fn(): ?string => null);

        $result = ( new ActionExecutor(writeGuard: $guard) )->execute(
            $this->registry(),
            'ban',
            new PageContext([], ['id' => 5], static fn() => true),
        );

        self::assertSame('Banned user 5', $result->operations()[0]['payload']['message']);
    }

    public function test_a_refused_write_is_not_first_sent_to_the_step_up(): void
    {
        $registry = ( new ActionRegistry() )->register(ActionDescriptor::make('wipe')
            ->requiresElevation()
            ->handler(static fn() => ActionResult::make()->toast('wiped')));
        $guard = new WriteGuard();
        $guard->refuseWith(static fn(): string => 'read only');
        $elevation = static function (): void {
            throw new ElevationRequiredException();
        };

        $result = ( new ActionExecutor(elevationGuard: $elevation, writeGuard: $guard) )->execute(
            $registry,
            'wipe',
            PageContext::permissive(),
        );

        self::assertSame('read only', $result->operations()[0]['payload']['message']);
    }

    public function test_an_unauthorized_write_stays_a_403_under_the_write_guard(): void
    {
        $guard = new WriteGuard();
        $guard->refuseWith(static fn(): string => 'read only');

        $this->expectException(ActionUnauthorizedException::class);

        ( new ActionExecutor(writeGuard: $guard) )->execute(
            $this->registry(),
            'ban',
            new PageContext([], ['id' => 5], static fn() => false),
        );
    }
}

final class FakeActionHandler
{
    public function __invoke(PageContext $context): ActionResult
    {
        return ActionResult::make()->toast('handled');
    }
}

final class FakeRoleRecord
{
    public function __construct(
        public int $priority,
    ) {
    }
}
