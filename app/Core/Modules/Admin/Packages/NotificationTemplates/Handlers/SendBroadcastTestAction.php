<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\NotificationTemplates\Handlers;

use Flute\Admin\Packages\NotificationTemplates\Pages\NotificationBroadcastPage;
use Flute\Admin\Packages\NotificationTemplates\Support\BroadcastDraft;
use Flute\Admin\Packages\NotificationTemplates\Support\BroadcastSender;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Modules\Notifications\Services\NotificationTemplateService;

/** Broadcast wizard, 'Review' step: delivers the draft to the signed-in admin only, through the same channels and sender as the real broadcast. */
final class SendBroadcastTestAction
{
    public const RESULT_ID = 'broadcast-test-result';

    public function __invoke(PageContext $ctx): ActionResult
    {
        $me = user()->getCurrentUser();
        if ($me === null) {
            return ActionResult::make()->toast(__('def.permission_denied'), 'error');
        }

        $draft = BroadcastDraft::get();
        if (trim((string) ( $draft['title'] ?? '' )) === '' || trim((string) ( $draft['content'] ?? '' )) === '') {
            return ActionResult::make()->location(NotificationBroadcastPage::url('message'));
        }

        $sender = new BroadcastSender();
        $sender->send($draft, [(int) $me->id]);
        $rows = self::rows($draft, $sender->trace());
        $sent = array_filter($rows, static fn(array $row): bool => $row['ok']) !== [];

        return ActionResult::make()
            ->replace(
                '[data-flute-component="' . self::RESULT_ID . '"]',
                (string) view('admin-emails::broadcast.test-result', ['rows' => $rows])->render(),
            )
            ->toast(
                __('admin-notifications.wizard.' . ( $sent ? 'test_sent' : 'test_failed' )),
                $sent ? 'success' : 'error',
            );
    }

    /**
     * @param array<string, mixed> $draft
     * @param array<string, string> $trace {@see BroadcastSender::trace()}
     * @return list<array{name: string, ok: bool, text: string}>
     */
    private static function rows(array $draft, array $trace): array
    {
        $names = app(NotificationTemplateService::class)->getChannels();
        $rows = [];
        foreach (array_filter((array) ( $draft['channels'] ?? ['inapp'] ), 'is_string') as $channel) {
            $outcome = $trace[$channel] ?? BroadcastSender::UNAVAILABLE;
            $specific = 'admin-notifications.wizard.test.' . $outcome . '_' . $channel;
            $rows[] = [
                'name' => (string) ( $names[$channel]['name'] ?? $channel ),
                'ok' => $outcome === BroadcastSender::SENT,
                'text' => (string) (
                    __($specific) !== $specific ? __($specific) : __('admin-notifications.wizard.test.' . $outcome)
                ),
            ];
        }

        return $rows;
    }
}
