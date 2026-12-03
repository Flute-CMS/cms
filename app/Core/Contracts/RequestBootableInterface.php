<?php

declare(strict_types = 1);

namespace Flute\Core\Contracts;

use DI\Container;

/**
 * Opt-in companion to {@see ServiceProviderInterface::boot()} for work that depends on the current request.
 *
 * boot() runs once per process, so anything it decides from user() or request() freezes for the first visitor.
 * Move such work to bootRequest(), which runs once per request in every mode.
 *
 * Implement only when the provider reads request state; the call is skipped otherwise.
 */
interface RequestBootableInterface
{
    public function bootRequest(Container $container): void;
}
