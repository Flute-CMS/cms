<?php

declare(strict_types = 1);

namespace Flute\Core\Update\Security;

enum KeyScope: string
{
    case Core = 'core';
    case Packages = 'packages';

    public function covers(string $slug): bool
    {
        return ( $slug === ReleaseSignature::CORE_SLUG ) === ( $this === self::Core );
    }
}
