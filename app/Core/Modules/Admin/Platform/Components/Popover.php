<?php

declare(strict_types = 1);

namespace Flute\Admin\Platform\Components;

use Illuminate\View\Component;

class Popover extends Component
{
    /**
     * @var string|null
     */
    public $content;

    /**
     * Available options:
     * 'top', 'right', 'bottom',
     * 'left', 'auto'.
     *
     * @var string
     */
    public $placement;

    public function __construct(?string $content = null, string $placement = 'auto')
    {
        $this->content = $content;
        $this->placement = $placement;
    }

    public function render()
    {
        return view('admin::components.popover');
    }

    public function shouldRender()
    {
        return !empty($this->content);
    }
}
