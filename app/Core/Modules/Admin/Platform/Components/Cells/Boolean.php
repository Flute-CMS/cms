<?php

declare(strict_types = 1);

namespace Flute\Admin\Platform\Components\Cells;

use Illuminate\Support\HtmlString;
use Illuminate\View\Component;

class Boolean extends Component
{
    public ?bool $value;

    public ?string $false;

    public ?string $true;

    public function __construct(?bool $value, ?string $true = null, ?string $false = null)
    {
        $this->value = $value;
        $this->true = $true;
        $this->false = $false;
    }

    public function render()
    {
        $class = 'me-1 ' . ( $this->value ? 'text-success' : 'text-danger' );
        $label = $this->value ? $this->true : $this->false;

        return new HtmlString("<span class='{$class}'>●</span>" . $label);
    }
}
