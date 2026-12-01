<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\NotificationTemplates\Handlers;

use DateTimeImmutable;
use Flute\Admin\Packages\NotificationTemplates\Pages\NotificationBroadcastPage;
use Flute\Admin\Packages\NotificationTemplates\Support\BroadcastDraft;
use Flute\Admin\Packages\NotificationTemplates\Support\BroadcastRunner;
use Flute\Admin\Support\ContentAuditRecorder;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Authorization\AdminAuthorization;
use Flute\Core\Database\Entities\Notification;

final class SendBroadcastAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        app(AdminAuthorization::class)->authorizeRecord(
            new Notification(),
            'notification.create',
            'admin.notifications',
        );

        $draft = BroadcastDraft::get();
        if (trim((string) ( $draft['title'] ?? '' )) === '' || trim((string) ( $draft['content'] ?? '' )) === '') {
            return ActionResult::make()->location(NotificationBroadcastPage::url('message'));
        }

        $runner = new BroadcastRunner();
        $at = is_string($draft['at'] ?? null) ? new DateTimeImmutable($draft['at']) : null;
        $broadcast = $runner->create($draft, user()->getCurrentUser(), $at);

        if ($broadcast->total === 0) {
            $broadcast->delete();

            return ActionResult::make()->toast(__('admin-notifications.broadcast.no_recipients'), 'error');
        }

        $sent = $at === null ? $runner->step($broadcast->id) : 0;

        ( new ContentAuditRecorder() )->broadcastSent([
            'target' => (string) ( $draft['target'] ?? 'all' ),
            'recipient_count' => $broadcast->total,
            'channels' => $broadcast->channels,
            'scheduled_at' => $at?->format(DATE_ATOM),
            'rate' => $broadcast->rate,
        ]);

        BroadcastDraft::clear();

        return ActionResult::make()
            ->location(NotificationBroadcastPage::url('done') . '&id=' . $broadcast->id . '&sent=' . $sent)
            ->withDedicatedAudit();
    }
}
