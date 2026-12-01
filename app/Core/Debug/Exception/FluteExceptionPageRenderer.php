<?php

declare(strict_types = 1);

namespace Flute\Core\Debug\Exception;

use Throwable;

/**
 * Dev-only rich exception page, rendered in place of the framework's default error HTML.
 */
final class FluteExceptionPageRenderer
{
    /**
     * @return array{html: string, status: int}
     */
    public function render(Throwable $exception): array
    {
        $context = FluteExceptionContext::fromThrowable($exception);
        $html = ( new FluteExceptionPage() )->render($context);

        return [
            'html' => $html,
            'status' => (int) $context['status_code'],
        ];
    }
}
