<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Reports;

use Flute\Core\Database\Entities\ContentReport;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\WriteRestriction;
use Flute\Core\Moderation\ContentReports;
use Flute\Core\Moderation\Contracts\ReportableSubject;
use Flute\Core\Moderation\Exceptions\ModerationDenied;
use Flute\Core\Moderation\InboxDenied;
use Flute\Core\Moderation\InboxRefused;
use Flute\Core\Moderation\ReportableRegistry;
use Flute\Core\Moderation\Restrictions\RestrictionForm;
use Flute\Core\Moderation\Values\ModerationAction;
use Flute\Core\Moderation\WriteRestrictions;
use Flute\Core\Support\FluteRequest;
use Throwable;

/**
 * Carries a moderator's decision on a reported object out. The module acts on its object
 * first; the reports are closed only when that worked, so a failed action leaves them open.
 */
final class ReportDecisions
{
    public function __construct(
        private readonly ContentReports $reports,
        private readonly ReportableRegistry $registry,
        private readonly WriteRestrictions $restrictions,
        private readonly RestrictionForm $form,
    ) {
    }

    /**
     * @return string what was done, for the toast
     * @throws InboxDenied the action is not offered
     * @throws InboxRefused it could not be carried out; the message is for the moderator
     */
    public function run(ContentReport $lead, string $action, User $moderator, FluteRequest $request): string
    {
        $subject = $this->registry->get($lead->subjectType);

        if ($action === ReportsQueue::REJECT) {
            $this->reports->resolve($lead, $moderator, ContentReport::REJECTED, (string) $request->input('note', ''));

            return __('moderation.done.rejected');
        }

        if ($action === ReportsQueue::PUNISH) {
            return $this->punish($lead, $subject, $moderator, $request);
        }

        if (!str_starts_with($action, ReportsQueue::SUBJECT)) {
            throw new InboxDenied('Unknown report action.');
        }
        $done = $this->perform($subject, substr($action, strlen(ReportsQueue::SUBJECT)), $lead, $moderator);
        $this->reports->resolve($lead, $moderator, ContentReport::RESOLVED, __($done->label));

        return __('moderation.done.resolved');
    }

    private function punish(
        ContentReport $lead,
        ?ReportableSubject $subject,
        User $moderator,
        FluteRequest $request,
    ): string {
        $owner = $lead->subjectOwnerId === null ? null : User::findByPK($lead->subjectOwnerId);
        if (!$owner instanceof User || !WriteRestrictions::outranks($moderator, $owner)) {
            throw new InboxDenied('The author cannot be restricted by this moderator.');
        }

        $asked = $this->form->read((array) $request->input(), $subject?->scope() ?? WriteRestriction::ANY_SCOPE);
        if ($asked['error'] !== null) {
            throw new InboxRefused(__('moderation.errors.term'));
        }

        $object = (string) $request->input('object', ReportRecord::KEEP);
        if ($object !== ReportRecord::KEEP && $object !== '') {
            $this->perform($subject, $object, $lead, $moderator);
        }

        try {
            $row = $this->restrictions->restrict(
                $owner,
                $asked['scope'],
                $asked['until'],
                $asked['reason'],
                $moderator,
                'report:' . $lead->id,
                $asked['url'],
            );
        } catch (ModerationDenied) {
            throw new InboxRefused(__('moderation.errors.denied'));
        }
        $this->reports->resolve($lead, $moderator, ContentReport::RESOLVED, $asked['reason']);

        return __('moderation.done.restricted_' . ( $row->until === null ? 'forever' : 'until' ), [
            'name' => $owner->name,
            'until' => WriteRestrictions::untilText($row->until),
        ]);
    }

    private function perform(
        ?ReportableSubject $subject,
        string $key,
        ContentReport $lead,
        User $moderator,
    ): ModerationAction {
        foreach (ReportRecord::subjectActions($subject, $lead->subjectId, $moderator) as $offered) {
            if ($offered->key !== $key || $subject === null) {
                continue;
            }

            try {
                $subject->perform($key, $lead->subjectId, $moderator);
            } catch (Throwable $e) {
                logs()->warning('Report action failed: ' . $e->getMessage(), [
                    'type' => $lead->subjectType,
                    'action' => $key,
                ]);

                throw new InboxRefused(__('moderation.errors.perform'));
            }

            return $offered;
        }

        throw new InboxDenied('The object does not offer this action.');
    }
}
