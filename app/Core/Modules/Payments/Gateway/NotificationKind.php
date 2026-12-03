<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Gateway;

enum NotificationKind: string
{
    case Webhook = 'webhook';
    case Return = 'return';
}
