<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation;

use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Moderation\Values\InboxItem;
use Flute\Core\Players\Actor;
use Flute\Core\Players\Values\QuickAction;
use Flute\Core\Support\FluteRequest;
use Flute\Core\Surfaces\QuickActionSurface;

/**
 * What a site request may run over the record, the selection or the list record it
 * addresses, as this viewer may run it now: the source's own actions and, for a queue
 * record, taking and releasing it.
 */
final class InboxActions
{
    private const SELECTION_MAX = 100;

    public function __construct(
        private readonly Inbox $inbox,
        private readonly StaffLists $lists,
        private readonly InboxClaims $claims,
    ) {
    }

    /** @return list<array{action: QuickAction, run: callable(FluteRequest): mixed}> */
    public function entries(PageContext $context): array
    {
        $actor = Actor::fromUser(user()->getCurrentUser());
        $source = (string) $context->input('source', '');
        $id = (string) $context->input('item', '');
        $selection = array_slice(
            array_values(array_unique(array_filter(explode(',', (string) $context->input('items', ''))))),
            0,
            self::SELECTION_MAX,
        );
        if ($selection !== []) {
            return $this->lists->source($source, $actor) === null
                ? $this->selection($source, $selection, $actor)
                : $this->listSelection($source, $selection, $actor);
        }

        $item = $this->inbox->item($source, $id, $actor);
        if ($item === null) {
            return $this->listed($source, $id, $actor);
        }

        $entries = [];
        if ($actor->id() !== null) {
            foreach ([InboxClaims::TAKE, InboxClaims::RELEASE, InboxClaims::TAKE_OVER] as $name) {
                $entries[] = [
                    'action' => InboxClaims::action($name),
                    'run' => fn(): ActionResult => $this->claim($name, $source, $id, (int) $actor->id()),
                ];
            }
        }
        foreach (self::actions($item) as $action) {
            $entries[] = [
                'action' => $action,
                'run' => function (FluteRequest $request) use ($actor, $source, $id, $action): mixed {
                    try {
                        $outcome = $this->inbox->run($source, $id, $action->id, $actor, $request);
                    } catch (InboxDenied) {
                        return ActionResult::make()->toast(__('staff.gone'), 'error');
                    } catch (InboxRefused $refused) {
                        return ActionResult::make()->toast($refused->getMessage(), 'error');
                    }

                    return self::onward(
                        $outcome,
                        $request,
                        $this->inbox->item($source, $id, $actor) === null ? null : [$source, $id],
                    );
                },
            ];
        }

        return $entries;
    }

    /**
     * One action over several records of a queue: the first record still there names what
     * a selection may run, {@see Inbox::bulk()} decides record by record.
     *
     * @param list<string> $ids
     * @return list<array{action: QuickAction, run: callable(FluteRequest): mixed}>
     */
    private function selection(string $source, array $ids, Actor $actor): array
    {
        $first = null;
        foreach ($ids as $id) {
            $first ??= $this->inbox->item($source, $id, $actor);
        }

        $entries = [];
        foreach ($first === null ? [] : self::actions($first) as $action) {
            if (!$action->bulk || $action->elevated) {
                continue;
            }
            $entries[] = [
                'action' => $action,
                'run' => fn(FluteRequest $request): ActionResult => self::reported(
                    $this->inbox->bulk($source, $ids, $action->id, $actor, $request),
                    count($ids),
                    ['view' => StaffRequest::QUEUE, 'source' => $source],
                ),
            ];
        }

        return $entries;
    }

    /**
     * One action over several records of a list. Unlike a queue, an action asking for the login
     * is offered too: the request runs once, so the login is confirmed once for the batch.
     *
     * @param list<string> $ids
     * @return list<array{action: QuickAction, run: callable(FluteRequest): mixed}>
     */
    private function listSelection(string $source, array $ids, Actor $actor): array
    {
        $first = null;
        foreach ($ids as $id) {
            $first ??= $this->lists->item($source, $id, $actor);
        }

        $entries = [];
        foreach ($first === null ? [] : self::actions($first) as $action) {
            if (!$action->bulk) {
                continue;
            }
            $entries[] = [
                'action' => $action,
                'run' => fn(FluteRequest $request): ActionResult => self::reported(
                    $this->lists->bulk($source, $ids, $action->id, $actor, $request),
                    count($ids),
                ),
            ];
        }

        return $entries;
    }

    /**
     * What is left undone stays ticked (`staff:bulk`); a queue also links to those records alone.
     *
     * @param array{done: int, skipped: int, failed: list<string>} $report
     * @param ?array<string, string> $failedView the `/staff` address the failed records are picked in
     */
    private static function reported(array $report, int $total, ?array $failedView = null): ActionResult
    {
        $result = ActionResult::make()
            ->closeSurface(QuickActionSurface::MODAL)
            ->event('staff:bulk', ['failed' => $report['failed']])
            ->event('flute:redirect', ['soft' => true]);
        if ($report['failed'] === []) {
            return $result->toast(__('staff.bulk.all_done', ['count' => $report['done']]));
        }
        $text = __('staff.bulk.done', ['done' => $report['done'], 'total' => $total]);

        if ($failedView === null) {
            return $result->toast($text, 'warning');
        }
        $failed = url('staff') . '?' . http_build_query($failedView + ['picked' => implode(',', $report['failed'])]);

        return $result->toastWithActions(
            $text,
            [['label' => __('staff.bulk.show_failed'), 'href' => $failed]],
            'warning',
        );
    }

    /**
     * Actions of a list record: nothing to take, and the page stays where it is afterwards.
     *
     * @return list<array{action: QuickAction, run: callable(FluteRequest): mixed}>
     */
    private function listed(string $source, string $id, Actor $actor): array
    {
        $entries = [];
        foreach (self::actions($this->lists->item($source, $id, $actor)) as $action) {
            $entries[] = [
                'action' => $action,
                'run' => function (FluteRequest $request) use ($actor, $source, $id, $action): mixed {
                    try {
                        return $this->lists->run($source, $id, $action->id, $actor, $request);
                    } catch (InboxDenied) {
                        return ActionResult::make()->toast(__('staff.gone'), 'error');
                    } catch (InboxRefused $refused) {
                        return ActionResult::make()->toast($refused->getMessage(), 'error');
                    }
                },
            ];
        }

        return $entries;
    }

    /** Taking and releasing a record: the core's own actions, open to whoever may see the record. */
    private function claim(string $name, string $source, string $id, int $userId): ActionResult
    {
        // The claim writes its own row to the record's history.
        $result = ActionResult::make()->withDedicatedAudit()->event('flute:redirect', ['soft' => true]);
        if ($name === InboxClaims::RELEASE) {
            $this->claims->release($source, $id, $userId);

            return $result->toast(__('staff.claim.released'));
        }

        try {
            $this->claims->take($source, $id, $userId, $name === InboxClaims::TAKE_OVER);
        } catch (ClaimTaken $taken) {
            $holder = $this->claims->people([$taken->holderId])[$taken->holderId]['name'] ?? '';

            return $result->toast(__('staff.claim.taken_by', ['name' => $holder]), 'warning');
        }

        return $result->toastWithActions(__('staff.claim.yours'), [
            ['label' => __('staff.claim.open_mine'), 'href' => url('staff') . '?view=mine'],
            [
                'label' => __('staff.claim.release'),
                'wire' => [
                    'surface' => Inbox::ACTIONS_SURFACE,
                    'action' => InboxClaims::RELEASE,
                    'params' => ['source' => $source, 'item' => $id],
                ],
            ],
        ]);
    }

    /**
     * On the staff page the button names the record to open next; the page moves there
     * instead of reloading onto the one just handled.
     *
     * @param ?array{0: string, 1: string} $still the record, when it is still in the queue after the action
     */
    private static function onward(mixed $outcome, FluteRequest $request, ?array $still): mixed
    {
        $next = $request->input('next');
        if ($outcome instanceof ActionResult || !is_string($next) || $next === '') {
            return $outcome;
        }

        $result = ActionResult::make()
            ->closeSurface(QuickActionSurface::MODAL)
            ->event('flute:redirect', ['soft' => true, 'url' => url('staff') . '?' . ltrim($next, '?')]);
        if (!is_string($outcome) || $outcome === '') {
            return $result;
        }

        // The record is still there after the action: the toast offers the way back to it.
        return $still === null
            ? $result->toast($outcome)
            : $result->toastWithAction(
                $outcome,
                __('staff.toast.back'),
                url('staff') . '?' . http_build_query(['view' => 'queue', 'source' => $still[0], 'item' => $still[1]]),
            );
    }

    /** @return list<QuickAction> */
    private static function actions(?InboxItem $item): array
    {
        return array_values(array_filter(
            $item->actions ?? [],
            static fn(mixed $action): bool => $action instanceof QuickAction,
        ));
    }
}
