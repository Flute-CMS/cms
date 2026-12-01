<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Notifications\Fixtures;

use Flute\Core\Modules\Notifications\Services\NotificationService;

final class ExposedNotificationService extends NotificationService
{
    public function userIds(array $userIds): array
    {
        return $this->normalizeUserIds($userIds);
    }
}
