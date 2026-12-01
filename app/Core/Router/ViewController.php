<?php

declare(strict_types = 1);

namespace Flute\Core\Router;

use Symfony\Component\HttpFoundation\Response;

/** Answers Router::view(): a class action keeps the route in the compiled table, where the `/{slug}` fallback would otherwise shadow it. */
final class ViewController
{
    /** @param array<string, mixed> $viewData */
    public function show(string $view, array $viewData = []): Response
    {
        return response()->view($view, $viewData);
    }
}
