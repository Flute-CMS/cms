<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Http;

use Flute\Core\Http\ApiActor;
use Flute\Tests\Support\FluteTestCase;

final class ApiActorTest extends FluteTestCase
{
    public function test_exposes_key_identity_and_permissions(): void
    {
        $actor = new ApiActor(keyId: 42, permissions: ['admin.pages', 'admin.users'], name: 'CI Key');

        self::assertSame(42, $actor->keyId);
        self::assertSame(['admin.pages', 'admin.users'], $actor->permissions);
        self::assertSame('CI Key', $actor->name);
        self::assertSame('api_actor', ApiActor::REQUEST_ATTRIBUTE);
    }

    public function test_has_permission_matches_exact_names(): void
    {
        $actor = new ApiActor(keyId: 1, permissions: ['admin.pages'], name: 'Key');

        self::assertTrue($actor->hasPermission('admin.pages'));
        self::assertFalse($actor->hasPermission('admin.users'));
        self::assertFalse($actor->hasPermission('admin.boss'));
    }

    public function test_admin_boss_grants_every_other_permission(): void
    {
        $actor = new ApiActor(keyId: 1, permissions: ['admin.boss'], name: 'Boss Key');

        self::assertTrue($actor->hasPermission('admin.boss'));
        self::assertTrue($actor->hasPermission('admin.pages'));
        self::assertTrue($actor->hasPermission('anything.else'));
    }
}
