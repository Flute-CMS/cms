<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Components\Forms;

use Flute\Core\Modules\Notifications\Contracts\NotificationTemplateProviderInterface;

/** «A visitor sent a form on the site» — editable in Admin → Notifications like any template. */
final class FormNotifications implements NotificationTemplateProviderInterface
{
    public function getModuleName(): string
    {
        return 'studio';
    }

    public function getNotificationTemplates(): array
    {
        return [
            [
                'key' => FormDelivery::TEMPLATE,
                'title' => 'studio.forms.notify.title',
                'content' => 'studio.forms.notify.content',
                'icon' => 'sl.linear.letter',
                'channels' => ['inapp', 'telegram'],
                'variables' => [
                    'form' => 'studio.forms.notify.vars.form',
                    'page' => 'studio.forms.notify.vars.page',
                    'lines' => 'studio.forms.notify.vars.lines',
                    'url' => 'studio.forms.notify.vars.url',
                ],
                'components' => [
                    [
                        'type' => 'actions',
                        'buttons' => [
                            ['label' => 'studio.forms.notify.open', 'type' => 'primary', 'url' => '{url}'],
                        ],
                    ],
                ],
                'priority' => 50,
            ],
        ];
    }
}
