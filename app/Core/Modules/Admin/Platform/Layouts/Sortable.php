<?php

declare(strict_types = 1);

namespace Flute\Admin\Platform\Layouts;

use Flute\Admin\Platform\Fields\Sight;
use Flute\Admin\Platform\Layout;
use Flute\Admin\Platform\Repository;
use Illuminate\Contracts\View\Factory;

abstract class Sortable extends Layout
{
    /**
     * @var string
     */
    protected $template = 'admin::layouts.sortable';

    /**
     * @var string|null
     */
    protected $title;

    /**
     * @var Repository
     */
    protected $query;

    protected bool $showBlockHeaders = false;

    /**
     * Query result key whose rows become the list elements.
     *
     * @var string
     */
    protected $target;

    /**
     * @var string
     */
    protected $onSortEnd;

    /**
     * @var array
     */
    protected $commands = [];

    /**
     * @var string
     */
    protected $description;

    /**
     * @var string
     */
    protected $popover;

    protected int $maxLevels = 1;

    protected ?string $emptyIcon = null;

    protected ?string $emptyText = null;

    protected ?string $emptySub = null;

    public function skeletonDescriptor(): array
    {
        return [
            'type' => 'sortable',
            'items' => 4,
            'title' => $this->title,
        ];
    }

    /**
     * @return Factory|\Illuminate\View\View|null
     */
    public function build(Repository $repository)
    {
        $this->query = $repository;

        if (!$this->isVisible()) {
            return null;
        }

        $columns = collect($this->columns())->filter(static fn(Sight $sight) => $sight->isVisible());

        $content = $repository->getContent($this->target);
        $rows = collect(is_iterable($content) ? $content : []);

        return view($this->template, [
            'rows' => $rows,
            'columns' => $columns,
            'slug' => $repository->get('slug'),
            'title' => $this->title,
            'commands' => $this->commands,
            'description' => $this->description,
            'popover' => $this->popover,
            'onSortEnd' => $this->onSortEnd,
            'showBlockHeaders' => $this->showBlockHeaders,
            'maxLevels' => $this->maxLevels,
            'iconNotFound' => $this->iconNotFound(),
            'textNotFound' => $this->textNotFound(),
            'subNotFound' => $this->subNotFound(),
        ]);
    }

    public function popover(string $popover): self
    {
        $this->popover = $popover;

        return $this;
    }

    public function commands(array $commands): self
    {
        $this->commands = $commands;

        return $this;
    }

    public function description(?string $description = null): self
    {
        $this->description = $description;

        return $this;
    }

    public function onSortEnd(string $method): self
    {
        $this->onSortEnd = $method;

        return $this;
    }

    public function title(?string $title = null): self
    {
        $this->title = $title;

        return $this;
    }

    /**
     * @param bool $showHeaders Whether to show block headers or not. Default is false.
     *
     * @return $this
     */
    public function showBlockHeaders(bool $showHeaders = true): self
    {
        $this->showBlockHeaders = $showHeaders;

        return $this;
    }

    /**
     * 1 = no nesting, 2 = one level of children, etc.
     */
    public function maxLevels(int $levels): self
    {
        $this->maxLevels = max(1, $levels);

        return $this;
    }

    public function empty(string $icon, string $text, string $sub = ''): self
    {
        $this->emptyIcon = $icon;
        $this->emptyText = $text;
        $this->emptySub = $sub;

        return $this;
    }

    /**
     * @return array
     */
    abstract protected function columns(): iterable;

    protected function iconNotFound(): string
    {
        return $this->emptyIcon ?? 'sl.linear.sad-circle';
    }

    protected function textNotFound(): string
    {
        return $this->emptyText ?? __('def.no_results_found');
    }

    protected function subNotFound(): string
    {
        return $this->emptySub ?? __('def.import_or_create');
    }
}
