<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\NotificationTemplates\Handlers;

use Flute\Admin\Packages\NotificationTemplates\Pages\NotificationBroadcastPage;
use Flute\Admin\Packages\NotificationTemplates\Support\BroadcastDraft;
use Flute\Admin\Packages\NotificationTemplates\Support\BroadcastRecipientResolver;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;

final class BroadcastAudienceAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $target = (string) $ctx->input('target', 'all');
        $target = in_array($target, BroadcastRecipientResolver::TARGETS, true) ? $target : 'all';

        $resolver = new BroadcastRecipientResolver();
        $roles = $resolver->normalizeIdList($ctx->input('roles', []));
        $users = $resolver->normalizeIdList(self::splitIds($ctx->input('users')));

        if ($target === 'roles' && $roles === []) {
            return ActionResult::make()->validationErrors(['roles' => __('admin-notifications.wizard.pick_roles')]);
        }
        if ($target === 'users' && $users === []) {
            return ActionResult::make()->validationErrors(['users' => __('admin-notifications.wizard.pick_users')]);
        }

        $channels = [];
        foreach (array_keys(BroadcastDraft::availableChannels()) as $key) {
            if (in_array($ctx->input('channel_' . $key), [true, 1, '1', 'true', 'on'], true)) {
                $channels[] = $key;
            }
        }
        if ($channels === []) {
            return ActionResult::make()->validationErrors(['_form' => __('admin-notifications.wizard.pick_channel')]);
        }

        BroadcastDraft::merge([
            'target' => $target,
            'roles' => $roles,
            'users' => $users,
            'days' => BroadcastRecipientResolver::days(['days' => $ctx->input('days')]),
            'server' => max(0, (int) $ctx->input('server', 0)),
            'channels' => $channels,
        ]);

        return ActionResult::make()->location(NotificationBroadcastPage::url('message'));
    }

    /** "1, 2 3" → ['1', '2', '3']. @return list<string> */
    public static function splitIds(mixed $value): array
    {
        if (is_array($value)) {
            return array_values(array_map('strval', array_filter($value, 'is_scalar')));
        }

        if (!is_scalar($value)) {
            return [];
        }

        return array_values(array_filter(
            preg_split('/[\s,]+/', trim((string) $value)) ?: [],
            static fn(string $p): bool => $p !== '',
        ));
    }
}
