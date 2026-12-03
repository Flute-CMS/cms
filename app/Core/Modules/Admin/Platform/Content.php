<?php

declare(strict_types = 1);

namespace Flute\Admin\Platform;

/**
 * @method mixed render(mixed $target)
 */
abstract class Content extends Layout
{
    /**
     * @var mixed
     */
    protected $target;

    /**
     * @param mixed $target
     */
    public function __construct($target)
    {
        $this->target = $target;
    }

    public function build(Repository $repository): string
    {
        $this->query = $repository;

        if (is_string($this->target) || is_array($this->target)) {
            $this->target = $repository->get($this->target, $this->target);
        }

        return (string) $this;
    }

    public function __toString(): string
    {
        return (string) $this->render($this->target);
    }
}
