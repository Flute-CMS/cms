<?php

declare(strict_types = 1);

namespace Flute\Core\Update\Runner;

enum IssueSeverity: string
{
    case Blocking = 'blocking';
    case Warning = 'warning';
}
