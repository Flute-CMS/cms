<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin\Fixtures;

/**
 * Copy of the strict user-id normalizer the app no longer ships, so the contract stays pinned by tests.
 */
final class ExposedUserListScreen
{
    public function userId(mixed $id): ?int
    {
        return $this->normalizeRequestUserId($id);
    }

    private function normalizeRequestUserId(mixed $id): ?int
    {
        if (is_int($id)) {
            return $id > 0 ? $id : null;
        }

        if (!is_string($id)) {
            return null;
        }

        $id = trim($id);
        if ($id === '' || !ctype_digit($id)) {
            return null;
        }

        $id = (int) $id;

        return $id > 0 ? $id : null;
    }
}
