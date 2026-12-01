<?php

declare(strict_types = 1);

namespace Flute\Admin\Platform\Layouts;

use Flute\Admin\Platform\Commander;
use Flute\Admin\Platform\Layout;
use Flute\Admin\Platform\Repository;
use Illuminate\Support\Arr;

abstract class Block extends Layout
{
    use Commander;

    /**
     * @var string
     */
    protected $template = 'admin::partials.layouts.block';

    protected $variables = [
        'vertical' => true,
        'class' => '',
        'popover' => null,
        'morph' => null,
    ];

    /**
     * @var array
     */
    protected $commandBar = [];

    /**
     * @param Layout[] $layouts
     */
    public function __construct(array $layouts = [])
    {
        $this->layouts = $layouts;
    }

    public function skeletonDescriptor(): array
    {
        return [
            'type' => 'block',
            'title' => $this->variables['title'] ?? null,
            'description' => $this->variables['description'] ?? null,
            'children' => $this->childrenSkeletonDescriptors(),
        ];
    }

    /**
     * @return mixed
     */
    public function build(Repository $repository)
    {
        $this->variables['commandBar'] = $this->buildCommandBar($repository);

        return $this->buildAsDeep($repository);
    }

    public function title(string $title): self
    {
        $this->variables['title'] = $title;

        return $this;
    }

    /**
     * @param string|\Illuminate\View\View $description
     */
    public function description($description): self
    {
        $this->variables['description'] = $description;

        return $this;
    }

    /**
     * @param bool $vertical
     */
    public function vertical($vertical = true): self
    {
        $this->variables['vertical'] = $vertical;

        return $this;
    }

    public function addClass(string $class): self
    {
        $this->variables['class'] .= ' ' . $class;

        return $this;
    }

    public function popover(string $popover): self
    {
        $this->variables['popover'] = $popover;

        return $this;
    }

    public function commands(mixed $commands): self
    {
        $this->commandBar = Arr::wrap($commands);

        return $this;
    }

    public function morph(bool $morph = false): self
    {
        $this->variables['morph'] = $morph;

        return $this;
    }

    protected function commandBar(): array
    {
        return $this->commandBar;
    }
}
