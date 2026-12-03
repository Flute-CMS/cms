<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Surface;

final class Modal extends Surface
{
    public function surfaceType(): string
    {
        return 'modal';
    }
}
