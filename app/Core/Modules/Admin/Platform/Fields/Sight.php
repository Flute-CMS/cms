<?php

declare(strict_types = 1);

namespace Flute\Admin\Platform\Fields;

use Illuminate\View\View;

class Sight extends Cell
{
    /** @return \Illuminate\Contracts\View\View */
    public function buildDt()
    {
        return view('admin::partials.layouts.dt', [
            'column' => $this->column,
            'title' => $this->title,
            'popover' => $this->popover,
        ]);
    }

    /** @return mixed */
    public function buildDd(mixed $repository)
    {
        $value = $this->render ? $this->handler($repository) : $repository->getContent($this->name);

        return $this->render === null ? e($value) : $value;
    }
}
