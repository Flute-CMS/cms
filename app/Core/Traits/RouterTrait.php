<?php

declare(strict_types = 1);

namespace Flute\Core\Traits;

use Flute\Core\Router\Contracts\RouterInterface;

trait RouterTrait
{
    protected RouterInterface $router;

    public function setRouter(RouterInterface $router): self
    {
        $this->router = $router;

        return $this;
    }

    public function getRouter(): RouterInterface
    {
        return $this->router;
    }
}
