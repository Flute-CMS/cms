<?php

declare(strict_types = 1);

namespace Flute\Core\Events;

use Illuminate\View\View;
use Symfony\Contracts\EventDispatcher\Event;

class AfterRenderEvent extends Event
{
    public const NAME = 'view.after_render';

    private View $view;

    public function __construct(View $view)
    {
        $this->view = $view;
    }

    public function getView(): View
    {
        return $this->view;
    }

    public function setView(View $view): void
    {
        $this->view = $view;
    }
}
