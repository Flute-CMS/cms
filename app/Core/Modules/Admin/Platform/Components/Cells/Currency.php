<?php

declare(strict_types = 1);

namespace Flute\Admin\Platform\Components\Cells;

use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Illuminate\View\Component;

class Currency extends Component
{
    public function __construct(
        protected ?float $value,
        protected int $decimals = 2,
        protected ?string $decimal_separator = '.',
        protected ?string $thousands_separator = ',',
        protected ?string $before = '',
        protected ?string $after = '',
    ) {
    }

    public function render()
    {
        $value = number_format(
            (float) $this->value,
            $this->decimals,
            $this->decimal_separator,
            $this->thousands_separator,
        );

        return new HtmlString(
            Str::of($value)
                ->prepend($this->before . ' ')
                ->append(' ' . $this->after)
                ->trim()
                ->toString(),
        );
    }
}
