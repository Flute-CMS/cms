<?php

declare(strict_types = 1);

namespace Flute\Admin\Platform\Components\Cells;

use Illuminate\Support\HtmlString;
use Illuminate\View\Component;

class Number extends Component
{
    public function __construct(
        protected float $value,
        protected int $decimals = 0,
        protected ?string $decimal_separator = '.',
        protected ?string $thousands_separator = ',',
    ) {
    }

    public function render()
    {
        return new HtmlString(number_format(
            $this->value,
            $this->decimals,
            $this->decimal_separator,
            $this->thousands_separator,
        ));
    }
}
