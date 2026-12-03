<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Comments;

use Flute\Core\Modules\Notifications\Contracts\NotificationTemplateProviderInterface;

/** «You were mentioned in a Studio comment» — editable in Admin → Notifications like any template. */
final class CommentNotifications implements NotificationTemplateProviderInterface
{
    public function getModuleName(): string
    {
        return 'studio';
    }

    public function getNotificationTemplates(): array
    {
        return [
            [
                'key' => CommentStore::NOTIFY,
                'title' => 'studio-editing.comments.notify.title',
                'content' => 'studio-editing.comments.notify.content',
                'icon' => 'sl.linear.chat-round-line',
                'channels' => ['inapp'],
                'variables' => [
                    'name' => 'studio-editing.comments.notify.vars.name',
                    'page' => 'studio-editing.comments.notify.vars.page',
                    'text' => 'studio-editing.comments.notify.vars.text',
                    'url' => 'studio-editing.comments.notify.vars.url',
                ],
                'components' => [
                    [
                        'type' => 'actions',
                        'buttons' => [
                            ['label' => 'studio-editing.comments.notify.open', 'type' => 'primary', 'url' => '{url}'],
                        ],
                    ],
                ],
                'priority' => 50,
            ],
        ];
    }
}
