<?php

declare(strict_types = 1);

namespace Flute\Core\Http;

use Flute\Core\Debug\Exception\FluteExceptionPageRenderer;
use Throwable;

/**
 * Dev-only exception page renderer for partial/dynamic requests.
 */
final class DebugExceptionRenderer
{
    public function __construct(
        private readonly FluteExceptionPageRenderer $renderer,
    ) {
    }

    /**
     * @return array{html: string, status: int}
     */
    public function render(Throwable $exception): array
    {
        return $this->renderer->render($exception);
    }
}
