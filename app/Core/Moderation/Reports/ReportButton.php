<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Reports;

use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\User;
use Flute\Core\Exceptions\TooManyRequestsException;
use Flute\Core\Moderation\ContentReports;
use Flute\Core\Moderation\Exceptions\ModerationDenied;
use Flute\Core\Moderation\ReportableRegistry;
use Flute\Core\Players\Values\Audience;
use Flute\Core\Players\Values\QuickAction;
use Flute\Core\Support\FluteRequest;
use Flute\Core\Surfaces\Values\Field;

/** "Report" beside any reportable object: the action, its form and the request that files it. */
final class ReportButton
{
    /** Wire surface the form posts to, with `type` and `id` of the object. */
    public const SURFACE = 'moderation.report';

    public const ACTION = 'report';

    private const PER_MINUTE = 5;

    public function __construct(
        private readonly ContentReports $reports,
        private readonly ReportableRegistry $registry,
    ) {
    }

    /** Null for a guest and for a kind nobody registered. */
    public function action(?User $viewer, string $type): ?QuickAction
    {
        if ($viewer === null || !$this->registry->has($type) || !config('moderation.reports_enabled', true)) {
            return null;
        }

        return new QuickAction(
            self::ACTION,
            'moderation.report.button',
            'sl.linear.flag',
            fields: [
                new Field(
                    'reason',
                    'moderation.report.reason',
                    Field::SELECT,
                    true,
                    array_key_first($this->reports->reasons()),
                    array_map(__(...), $this->reports->reasons()),
                ),
                new Field(
                    'comment',
                    'moderation.report.comment',
                    Field::TEXTAREA,
                    max: ContentReports::MAX_COMMENT,
                    description: 'moderation.report.comment_hint',
                ),
            ],
            visibility: Audience::PUBLIC,
        );
    }

    /** @return list<array{action: QuickAction, run: callable(FluteRequest): mixed}> */
    public function entries(PageContext $context): array
    {
        $viewer = user()->getCurrentUser();
        $type = (string) $context->input('type', '');
        $id = (string) $context->input('id', '');
        $action = $this->action($viewer, $type);

        return (
            $action === null || $viewer === null || $id === ''
                ? []
                : [[
                    'action' => $action,
                    'run' => fn(FluteRequest $request): mixed => $this->file($viewer, $type, $id, $request),
                ]]
        );
    }

    private function file(User $viewer, string $type, string $id, FluteRequest $request): ActionResult|string
    {
        try {
            throttler()->throttle(['action' => self::SURFACE, 'user' => (string) $viewer->id], self::PER_MINUTE, 60);
        } catch (TooManyRequestsException) {
            return ActionResult::make()->toast(__('moderation.report.too_fast'), 'error');
        }

        if ($this->reports->existing($viewer->id, $type, $id) !== null) {
            return __('moderation.report.already');
        }

        try {
            $this->reports->file(
                $viewer,
                $type,
                $id,
                (string) $request->input('reason', ''),
                (string) $request->input('comment', ''),
            );
        } catch (ModerationDenied $denied) {
            return (
                $denied->getMessage() === 'comment'
                    ? ActionResult::make()->validationErrors(['comment' => __('moderation.report.comment_required')])
                    : ActionResult::make()->toast(__('moderation.report.errors.' . $denied->getMessage()), 'error')
            );
        }

        return __('moderation.report.sent');
    }
}
