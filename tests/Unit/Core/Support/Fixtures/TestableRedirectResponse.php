<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Support\Fixtures;

use Flute\Core\Support\RedirectResponse;

final class TestableRedirectResponse extends RedirectResponse
{
    public function sanitize(?string $referer): string
    {
        return $this->sanitizeBackUrl($referer);
    }

    public function stripFiles(array $input): array
    {
        return $this->removeFilesFromInput($input);
    }

    protected function backFallbackUrl(): string
    {
        return '/';
    }
}
