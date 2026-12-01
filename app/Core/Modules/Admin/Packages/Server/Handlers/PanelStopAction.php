<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Handlers;

final class PanelStopAction extends AbstractPanelPowerAction
{
    protected function signal(): string
    {
        return 'stop';
    }
}
