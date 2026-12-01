<?php

declare(strict_types = 1);

namespace Flute\Admin\Platform;

use Flute\Admin\Platform\Contracts\LayoutInterface;
use Flute\Admin\Platform\Traits\IsVisible;
use Illuminate\Support\Arr;

abstract class Layout implements LayoutInterface
{
    use IsVisible;

    /**
     * @var string
     */
    protected $template;

    /**
     * @var Layout[]
     */
    protected $layouts = [];

    /**
     * @var array
     */
    protected $variables = [];

    /**
     * @var Repository
     */
    protected $query;

    /**
     * @return mixed
     */
    abstract public function build(Repository $repository);

    /**
     * Returns skeleton descriptor for lazy-loaded tab placeholders.
     *
     * @return array{type: string, ...}
     */
    public function skeletonDescriptor(): array
    {
        return ['type' => 'generic'];
    }

    /**
     * @return array[]
     */
    protected function childrenSkeletonDescriptors(): array
    {
        $descriptors = [];

        foreach ($this->layouts as $group) {
            foreach (Arr::wrap($group) as $layout) {
                $layout = is_object($layout) ? $layout : app()->get($layout);
                if ($layout instanceof self && $layout->isVisible()) {
                    $descriptors[] = $layout->skeletonDescriptor();
                }
            }
        }

        return $descriptors;
    }

    public function jsonSerialize(): array
    {
        $props = collect(get_object_vars($this));

        return $props->except(['query'])->toArray();
    }

    /**
     * @return mixed
     */
    protected function buildAsDeep(Repository $repository)
    {
        if (!$this->query) {
            $this->query = $repository;
        }

        if (!$this->isVisible()) {
            return;
        }

        $build = collect($this->layouts)
            ->map(static fn($layouts) => Arr::wrap($layouts))
            ->map(fn(iterable $layouts, string $key) => $this->buildChild($layouts, $key, $repository))
            ->collapse()
            ->all();

        $variables = array_merge($this->variables, [
            'templateSlug' => $repository->get('slug'),
            'manyForms' => $build,
        ]);

        return view($this->template, $variables);
    }

    /**
     * @param iterable<mixed> $layouts
     * @param int|string $key
     *
     * @return array<int|string, list<mixed>>
     */
    protected function buildChild(iterable $layouts, $key, Repository $repository)
    {
        return collect($layouts)
            ->flatten()
            ->map(static fn($layout) => is_object($layout) ? $layout : app()->get($layout))
            ->filter(fn() => $this->isVisible())
            ->reduce(static function (array $build, self $layout) use ($key, $repository) {
                $build[$key][] = $layout->build($repository);

                return $build;
            }, []);
    }
}
