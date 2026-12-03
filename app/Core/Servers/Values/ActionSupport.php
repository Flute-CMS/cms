<?php

declare(strict_types = 1);

namespace Flute\Core\Servers\Values;

/** Whether a server can run an action right now. Unknown = its plugin is silent, the queue will hold the action. */
enum ActionSupport: string
{
    case Yes = 'yes';
    case No = 'no';
    case Unknown = 'unknown';
}
