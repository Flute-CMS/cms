<?php

declare(strict_types = 1);

namespace Flute\Core\Enums;

enum RoleChangeCause: string
{
    case Admin = 'admin';
    case Grant = 'grant';
    case Expired = 'expired';
}
