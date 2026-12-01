<?php

declare(strict_types = 1);

namespace Flute\Admin\Platform\Layouts;

use Flute\Admin\Platform\Commander;
use Flute\Admin\Platform\Layout;
use Flute\Admin\Platform\Repository;
use Flute\Core\Charts\FluteChart;

/**
 * @phpstan-consistent-constructor
 */
class Chart extends Layout
{
    use Commander;

    /** @var string */
    protected $template = 'admin::partials.layouts.chart';

    /** @var FluteChart|null */
    protected $chart = null;

    protected ?string $title = null;

    protected ?string $description = null;

    protected string $target = '';

    protected string $type = 'line';

    protected array $dataset = [];

    protected array $labels = [];

    protected int $height = 320;

    protected string|int $width = '100%';

    /** @var string[]|null */
    protected ?array $colors = null;

    protected ?string $background = null;

    protected ?string $popover = null;

    public static function make(string $target, ?string $title = null): static
    {
        $instance = new static();
        $instance->target($target);

        if (!is_null($title)) {
            $instance->title($title);
        }

        return $instance;
    }

    public function target(string $target): static
    {
        $this->target = $target;

        return $this;
    }

    public function popover(?string $popover = null): self
    {
        $this->popover = $popover;

        return $this;
    }

    public function title(?string $title): static
    {
        $this->title = $title;

        return $this;
    }

    public function description(?string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function type(string $type): static
    {
        $this->type = $type;

        return $this;
    }

    public function height(int $height): static
    {
        $this->height = $height;

        return $this;
    }

    public function width(string|int $width): static
    {
        $this->width = $width;

        return $this;
    }

    public function colors(array $colors): static
    {
        $this->colors = $colors;

        return $this;
    }

    public function background(string $background): static
    {
        $this->background = $background;

        return $this;
    }

    public function dataset(array $dataset): static
    {
        $this->dataset = $dataset;

        return $this;
    }

    public function labels(array $labels): static
    {
        $this->labels = $labels;

        return $this;
    }

    public function from(FluteChart $chart): self
    {
        $this->chart = $chart;

        return $this;
    }

    public function skeletonDescriptor(): array
    {
        return [
            'type' => 'chart',
            'height' => $this->height,
            'title' => $this->title,
        ];
    }

    public function build(Repository $repository)
    {
        $this->query = $repository;

        if (!$this->isVisible()) {
            return;
        }

        if ($this->chart) {
            $chart = $this->chart;
        } else {
            $chart = new FluteChart();
            $chart->setType($this->type);
        }

        if ($this->background) {
            $chart->setBackground($this->background);
        }

        if ($this->height) {
            $chart->setHeight($this->height);
        }

        if ($this->width) {
            $chart->setWidth($this->width);
        }

        if (!empty($this->colors)) {
            $chart->setColors($this->colors);
        }

        $content = $repository->getContent($this->target);

        $finalDataset = !empty($this->dataset) ? $this->dataset : (array) $content;

        $chart->setDataset($finalDataset);

        if (!empty($this->labels)) {
            $chart->setLabels($this->labels);
        }

        $commandBar = $this->buildCommandBar($repository);

        return view($this->template, [
            'repository' => $repository,
            'title' => $this->title,
            'description' => $this->description,
            'popover' => $this->popover,
            'commandBar' => $commandBar,
            'chart' => $chart,
        ]);
    }
}
