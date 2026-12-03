<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Surfaces;

use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Profile\UserCard;
use Flute\Core\Players\Values\Audience;
use Flute\Core\Surfaces\Attributes\UserCardAction;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use PHPUnit\Framework\TestCase;

#[UserCardAction(audience: Audience::STAFF)]
final class StaffOnlyCardAction
{
}

#[UserCardAction(permission: 'zz.punish')]
final class PermittedCardAction
{
}

final class UndeclaredCardAction
{
}

/** Whether a viewer would get any action is read from the declarations; no provider is built for it. */
final class UserCardOffersTest extends TestCase
{
    public function test_the_menu_is_known_empty_or_not_from_what_the_providers_declare(): void
    {
        $built = [];
        $registry = new SurfaceRegistry(static function (string $class) use (&$built): object {
            $built[] = $class;

            return new $class();
        });
        $registry->add(SurfaceKeys::USER_CARD_ACTION, StaffOnlyCardAction::class);
        $registry->add(SurfaceKeys::USER_CARD_ACTION, PermittedCardAction::class);
        $card = new UserCard($registry);
        [$subject, $viewer] = [self::user(1), self::user(2)];
        $none = static fn(string $permission): bool => false;

        self::assertFalse($card->offers($subject, null, $none), 'a guest gets nothing');
        self::assertFalse($card->offers($subject, $viewer, $none));
        self::assertTrue($card->offers($subject, $viewer, static fn(string $p): bool => $p === 'zz.punish'));
        self::assertTrue($card->offers($subject, $viewer, static fn(string $p): bool => $p === 'admin.users.view'));

        $registry->add(SurfaceKeys::USER_CARD_ACTION, UndeclaredCardAction::class);
        self::assertTrue(( new UserCard($registry) )->offers($subject, $viewer, $none), 'not said — may offer');
        self::assertSame([], $built, 'no provider was built to answer');
    }

    private static function user(int $id): User
    {
        $user = new User();
        $user->id = $id;

        return $user;
    }
}
