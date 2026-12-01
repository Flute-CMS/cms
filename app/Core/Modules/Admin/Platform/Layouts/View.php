<?php

declare(strict_types = 1);

namespace Flute\Admin\Platform\Layouts;

use Flute\Admin\Platform\Layout;
use Flute\Admin\Platform\Repository;
use Illuminate\Contracts\Support\Arrayable;

abstract class View extends Layout
{
    /**
     * @var array<array-key, mixed>
     */
    private $data;

    /**
     * @param Arrayable<array-key, mixed>|array<array-key, mixed> $data
     */
    public function __construct(string $template, Arrayable|array $data = [])
    {
        $this->template = $template;
        $this->data = $data instanceof Arrayable ? $data->toArray() : $data;
    }

    public function skeletonDescriptor(): array
    {
        return [
            'type' => 'view',
        ];
    }

    /**
     * @return mixed
     */
    public function build(Repository $repository)
    {
        $this->query = $repository;

        if (!$this->isVisible()) {
            return;
        }

        $data = array_merge($this->data, $repository->toArray());

        return view($this->template, $data);
    }
}
