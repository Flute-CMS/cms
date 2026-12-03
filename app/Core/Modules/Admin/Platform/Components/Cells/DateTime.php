<?php

declare(strict_types = 1);

namespace Flute\Admin\Platform\Components\Cells;

use DateTimeZone;
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;
use Illuminate\View\Component;

class DateTime extends Component
{
    public function __construct(
        protected mixed $value,
        protected string $format = 'd.m.Y H:i',
        protected DateTimeZone|string|null $tz = null,
    ) {
    }

    public function render()
    {
        return new HtmlString(Carbon::parse($this->value, $this->tz)->translatedFormat($this->format));
    }
}
