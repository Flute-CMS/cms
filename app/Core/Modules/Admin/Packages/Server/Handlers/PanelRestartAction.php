<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Handlers;

final class PanelRestartAction extends AbstractPanelPowerAction
{
    protected function signal(): string
    {
        return 'restart';
    }
}
