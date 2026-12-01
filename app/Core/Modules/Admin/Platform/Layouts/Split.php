<?php

declare(strict_types = 1);

namespace Flute\Admin\Platform\Layouts;

use Flute\Admin\Platform\Layout;
use Flute\Admin\Platform\Repository;
use Illuminate\Support\Arr;
use InvalidArgumentException;

/**
 * Represents a layout that divides the available space into two sections with a fixed width ratio.
 */
abstract class Split extends Layout
{
    protected $template = 'admin::partials.layouts.split';

    protected $variables = [
        'columnClass' => ['col-md-6', 'col-md-6'],
        'reverseOnPhone' => false,
    ];

    /**
     * @param Layout[] $layouts The layouts that will be contained in this split layout.
     */
    public function __construct(array $layouts = [])
    {
        $this->layouts = $layouts;
    }

    public function skeletonDescriptor(): array
    {
        $columns = [];

        foreach ($this->layouts as $group) {
            $col = [];
            foreach (Arr::wrap($group) as $layout) {
                $layout = is_object($layout) ? $layout : app()->get($layout);
                if ($layout instanceof Layout && $layout->isVisible()) {
                    $col[] = $layout->skeletonDescriptor();
                }
            }
            $columns[] = $col;
        }

        return [
            'type' => 'split',
            'columnClass' => $this->variables['columnClass'] ?? ['col-md-6', 'col-md-6'],
            'columns' => $columns,
        ];
    }

    /**
     * @param Repository $repository The repository instance.
     *
     * @return mixed The HTML representation of this layout.
     */
    public function build(Repository $repository)
    {
        return $this->buildAsDeep($repository);
    }

    /**
     * @param string $ratio Width ratio 'X/Y' (e.g. '30/70')
     * @throws InvalidArgumentException
     */
    public function ratio(string $ratio): self
    {
        $allowedRatios = collect([
            '20/80' => ['col-md-2', 'col-md-10'],
            '30/70' => ['col-md-3', 'col-md-9'],
            '40/60' => ['col-md-4', 'col-md-8'],
            '50/50' => ['col-md-6', 'col-md-6'],
            '60/40' => ['col-md-8', 'col-md-4'],
            '70/30' => ['col-md-9', 'col-md-3'],
            '80/20' => ['col-md-10', 'col-md-2'],
        ]);

        throw_unless(
            $allowedRatios->offsetExists($ratio),
            InvalidArgumentException::class,
            sprintf('Invalid ratio "%s". Allowed ratios: %s', $ratio, $allowedRatios->keys()->implode(', ')),
        );

        $this->variables['columnClass'] = $allowedRatios->get($ratio);

        return $this;
    }

    /**
     * @return $this This instance of the Split class.
     */
    public function reverseOnPhone(): self
    {
        $this->variables['reverseOnPhone'] = true;

        return $this;
    }
}
