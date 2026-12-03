<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use Flute\Admin\Packages\ApiKey\Support\ApiKeyPermissions;
use Flute\Admin\Packages\Roles\Support\RoleWriter;
use Flute\Tests\Support\FluteTestCase;

/**
 * Contract of the permission normalisers: scalar-only, trimmed, non-empty, <=255 chars, de-duplicated, re-indexed.
 */
final class AdminPermissionNormalizationTest extends FluteTestCase
{
    public function test_api_key_permission_normalization_rejects_non_scalar_values(): void
    {
        $result = ApiKeyPermissions::normalize([
            ' admin.users ',
            ['admin.boss'],
            '',
            null,
            'admin.roles',
            'admin.users',
            str_repeat('a', 300),
        ]);

        self::assertSame(['admin.users', 'admin.roles'], $result);
    }

    public function test_role_permission_normalization_rejects_non_scalar_values(): void
    {
        $normalizer = new RoleWriter();

        $result = $normalizer->normalizeNames([
            'admin.pages',
            new \stdClass(),
            false,
            ' admin.system ',
            'admin.pages',
        ]);

        self::assertSame(['admin.pages', 'admin.system'], $result);
    }

    public function test_normalizers_return_empty_for_non_array_input(): void
    {
        self::assertSame([], ApiKeyPermissions::normalize('not-an-array'));
        self::assertSame([], ( new RoleWriter() )->normalizeNames(null));
    }
}
