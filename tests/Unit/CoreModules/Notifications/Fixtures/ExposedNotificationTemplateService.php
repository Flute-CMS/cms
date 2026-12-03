<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Notifications\Fixtures;

use Flute\Core\Database\Entities\NotificationTemplate;
use Flute\Core\Modules\Notifications\Services\NotificationChannelDispatcher;
use Flute\Core\Modules\Notifications\Services\NotificationTemplateService;

final class ExposedNotificationTemplateService extends NotificationTemplateService
{
    /** @var list<NotificationTemplate> */
    public array $savedTemplates = [];

    public function getByKey(string $key): ?NotificationTemplate
    {
        return null;
    }

    public function containsButtons(array $components): bool
    {
        return ( new NotificationChannelDispatcher() )->hasButtons($components);
    }

    public function buttons(array $components): array
    {
        return ( new NotificationChannelDispatcher() )->extractButtons($components);
    }
}
