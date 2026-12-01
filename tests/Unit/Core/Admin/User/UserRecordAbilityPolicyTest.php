<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin\User;

use Flute\Admin\Packages\User\Support\UserPageActions;
use Flute\Admin\Packages\User\Surfaces\UserEditSurface;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\PageContext;
use Flute\Core\Authorization\Policies\UserPolicy;
use Flute\Core\Authorization\PolicyRegistry;
use PHPUnit\Framework\TestCase;

/**
 * Every user-record ability the admin declares must name a real UserPolicy
 * method. An unknown ability (e.g. `users.update` when the policy only has
 * `edit`) silently degrades AdminAuthorization to the bare `admin.users`
 * fallback, dropping the peer-priority gate — a lower admin could then edit,
 * block or reset the password of a boss.
 */
final class UserRecordAbilityPolicyTest extends TestCase
{
    public function test_every_declared_user_record_ability_maps_to_a_policy_method(): void
    {
        $abilities = [(string) ( new UserEditSurface() )->recordAbility()];

        $registries = [
            UserPageActions::register(new ActionRegistry()),
            ( new UserEditSurface() )->actions(PageContext::permissive()),
        ];

        foreach ($registries as $registry) {
            foreach ($registry->all() as $descriptor) {
                $guard = $descriptor->recordGuard();
                if ($guard !== null) {
                    $abilities[] = $guard['ability'];
                }
            }
        }

        self::assertGreaterThan(10, count($abilities));

        foreach (array_unique($abilities) as $ability) {
            self::assertTrue(
                method_exists(UserPolicy::class, PolicyRegistry::abilityMethod($ability)),
                "Ability '{$ability}' has no UserPolicy method — the peer-priority gate would be bypassed.",
            );
        }
    }
}
