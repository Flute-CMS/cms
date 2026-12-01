<?php

declare(strict_types = 1);

namespace Flute\Admin\Support;

use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Carries a file response out of a screen's render to the screen route, which returns it instead of the page.
 */
final class ScreenDownload extends RuntimeException
{
    public function __construct(
        public readonly Response $response,
    ) {
        parent::__construct('Screen download');
    }
}
