<?php

declare(strict_types = 1);

namespace Flute\Admin\Platform\Layouts;

use Flute\Admin\Platform\Fields\Sight;
use Flute\Admin\Platform\Layout;
use Flute\Admin\Platform\Repository;

abstract class Legend extends Layout
{
    /**
     * @var string
     */
    protected $template = 'admin::partials.layouts.legend';

    /**
     * @var string|null
     */
    protected $title;

    /**
     * @var Repository
     */
    protected $query;

    /**
     * Query result key whose rows become the legend items.
     *
     * @var string
     */
    protected $target;

    /**
     * @return \Illuminate\View\View|null
     */
    public function build(Repository $repository)
    {
        $this->query = $repository;

        if (!$this->isVisible()) {
            return null;
        }

        $columns = collect($this->columns())->filter(static fn(Sight $sight) => $sight->isVisible());

        $repository = $this->target ? $repository->getContent($this->target) : $repository;

        return view($this->template, [
            'repository' => $repository,
            'columns' => $columns,
            'title' => $this->title,
        ]);
    }

    public function title(?string $title = null): self
    {
        $this->title = $title;

        return $this;
    }

    /**
     * @return array
     */
    abstract protected function columns(): iterable;
}
