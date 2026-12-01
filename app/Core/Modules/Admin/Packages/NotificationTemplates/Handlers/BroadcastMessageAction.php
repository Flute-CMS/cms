<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\NotificationTemplates\Handlers;

use DateTimeImmutable;
use Flute\Admin\Packages\NotificationTemplates\Pages\NotificationBroadcastPage;
use Flute\Admin\Packages\NotificationTemplates\Support\BroadcastDraft;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Throwable;

final class BroadcastMessageAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $title = trim((string) $ctx->input('title', ''));
        $content = trim((string) $ctx->input('content', ''));
        $url = BroadcastDraft::normalizeUrl($ctx->input('url'));

        $errors = [];
        if ($title === '') {
            $errors['title'] = __('admin-notifications.wizard.need_title');
        }
        if ($content === '') {
            $errors['content'] = __('admin-notifications.wizard.need_content');
        }
        if ($url === false) {
            $errors['url'] = __('admin-notifications.broadcast.invalid_url');
        }
        $later = $ctx->input('when') === 'later';
        $at = $later ? self::date((string) $ctx->input('at', '')) : null;
        if ($later && ( $at === null || $at <= new DateTimeImmutable() )) {
            $errors['at'] = __('admin-notifications.wizard.message.at_future');
        }
        $rate = trim((string) $ctx->input('rate', ''));
        if ($rate !== '' && ( !ctype_digit($rate) || (int) $rate < 1 )) {
            $errors['rate'] = __('admin-notifications.wizard.message.rate_invalid');
        }
        if ($errors !== []) {
            return ActionResult::make()->validationErrors($errors);
        }

        BroadcastDraft::merge([
            'title' => $title,
            'content' => $content,
            'icon' => trim((string) $ctx->input('icon', '')) ?: 'sl.linear.bell',
            'url' => $url,
            'at' => $at?->format('Y-m-d H:i'),
            'rate' => $rate === '' ? 0 : (int) $rate,
        ]);

        return ActionResult::make()->location(NotificationBroadcastPage::url('review'));
    }

    private static function date(string $raw): ?DateTimeImmutable
    {
        try {
            return DateTimeImmutable::createFromFormat('!Y-m-d H:i', trim($raw)) ?: new DateTimeImmutable(trim($raw));
        } catch (Throwable) {
            return null;
        }
    }
}
