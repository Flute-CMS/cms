<?php

declare(strict_types = 1);

namespace Flute\Core\Platform\Security;

enum EntitlementState: string
{
    case None = 'none';
    case Active = 'active';
    case Grace = 'grace';
    case Expired = 'expired';
}
