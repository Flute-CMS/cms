<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Profile\Fixtures;

use Flute\Core\Modules\Profile\Middlewares\UserExistsMiddleware;

final class ExposedUserExistsMiddleware extends UserExistsMiddleware
{
    public function identifier(mixed $profileId): int|string|null
    {
        return $this->normalizeProfileIdentifier($profileId);
    }
}
