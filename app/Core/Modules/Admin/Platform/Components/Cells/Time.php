<?php

declare(strict_types = 1);

namespace Flute\Admin\Platform\Components\Cells;

use DateTimeZone;
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;
use Illuminate\View\Component;

class Time extends Component
{
    public function __construct(
        protected mixed $value,
        protected DateTimeZone|string|null $tz = null,
        protected string $unitPrecision = 'minute',
    ) {
    }

    public function render()
    {
        return new HtmlString(Carbon::parse($this->value, $this->tz)->toTimeString($this->unitPrecision));
    }
}
