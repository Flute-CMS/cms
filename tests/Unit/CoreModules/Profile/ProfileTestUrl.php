<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Profile;

final class ProfileTestUrl
{
    public function __construct(
        private readonly ?string $path = null,
        private readonly array $params = [],
    ) {
    }

    public function get(): string
    {
        $path = trim((string) $this->path, '/');
        $url = 'https://cms.test' . ( $path === '' ? '/' : '/' . $path );

        if ($this->params === []) {
            return $url;
        }

        return $url . '?' . http_build_query($this->params);
    }

    public function __toString(): string
    {
        return $this->get();
    }
}
