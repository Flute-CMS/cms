<?php

declare(strict_types = 1);

namespace Flute\Core\Toast;

enum ToastType: string
{
    case SUCCESS = 'success';
    case ERROR = 'error';
    case WARNING = 'warning';
    case INFO = 'info';
}
