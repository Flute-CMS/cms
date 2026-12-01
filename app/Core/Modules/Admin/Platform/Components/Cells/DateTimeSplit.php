<?php

declare(strict_types = 1);

namespace Flute\Admin\Platform\Components\Cells;

use DateTimeZone;
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;
use Illuminate\View\Component;

class DateTimeSplit extends Component
{
    public function __construct(
        protected mixed $value,
        protected string $upperFormat = 'M j, Y',
        protected string $lowerFormat = 'D, h:i',
        protected DateTimeZone|string|null $tz = null,
    ) {
    }

    public function render()
    {
        $date = Carbon::parse($this->value, $this->tz);

        return new HtmlString(sprintf(
            '<time class="mb-0 text-capitalize">%s<span class="text-muted d-block">%s</span></time>',
            $date->translatedFormat($this->upperFormat),
            $date->translatedFormat($this->lowerFormat),
        ));
    }
}
