<?php

declare(strict_types = 1);

namespace Flute\Admin\Platform\Layouts;

use Flute\Admin\Platform\Layout;
use Flute\Admin\Platform\Repository;

class Blank extends Layout
{
    /**
     * @var string
     */
    protected $template = 'admin::partials.layouts.blank';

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
            'type' => 'blank',
            'children' => $this->childrenSkeletonDescriptors(),
        ];
    }

    /**
     * @return \Illuminate\View\View|mixed
     */
    public function build(Repository $repository)
    {
        return $this->buildAsDeep($repository);
    }
}
