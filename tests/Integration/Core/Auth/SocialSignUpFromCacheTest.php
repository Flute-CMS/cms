<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Auth;

use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\SocialNetwork;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\UserSocialNetwork;
use Flute\Core\Modules\Auth\Services\SocialService;
use Flute\Tests\Support\IntegrationTestCase;
use Hybridauth\User\Profile;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The providers are read from the file cache; a new player signing up through one must not insert the provider again.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class SocialSignUpFromCacheTest extends IntegrationTestCase
{
    public function test_a_new_account_signs_up_through_a_provider_read_back_from_the_cache(): void
    {
        $this->signUp(static function (SocialService $service, SocialNetwork $network): SocialNetwork {
            $service->registerSocial(unserialize(serialize($network)));

            return $service->retrieveSocialNetwork($network->key)['entity'];
        });
    }

    public function test_a_new_account_signs_up_with_a_provider_the_orm_does_not_know(): void
    {
        $this->signUp(static fn(SocialService $service, SocialNetwork $network): SocialNetwork => unserialize(serialize(
            $network,
        )));
    }

    public function test_a_new_account_signs_up_after_the_identity_map_was_released(): void
    {
        $this->signUp(static function (SocialService $service, SocialNetwork $network): SocialNetwork {
            $entity = $service->retrieveSocialNetwork($network->key)['entity'];
            orm_release();

            return $entity;
        });
    }

    /** @param callable(SocialService, SocialNetwork): SocialNetwork $provider */
    private function signUp(callable $provider): void
    {
        $this->bootApp()->get(DatabaseConnection::class)->getOrm();
        $key = 'CacheTest' . bin2hex(random_bytes(3));
        $network = new SocialNetwork();
        $network->key = $key;
        $network->icon = '';
        $network->enabled = true;
        $network->allowToRegister = true;
        $network->settings = [];
        $network->save();

        $service = app(SocialService::class);
        $service->registerSocial($network);

        $profile = new Profile();
        $profile->identifier = 'cache-test-' . bin2hex(random_bytes(4));
        $profile->displayName = 'PHPUnit Cached Provider';
        $user = null;

        try {
            $user = $service->registerNewUser($profile, $provider($service, $network));

            self::assertNotNull(UserSocialNetwork::findOne(['value' => $profile->identifier]));
            self::assertCount(1, SocialNetwork::findAll(['key' => $key]));
        } finally {
            foreach (UserSocialNetwork::query()->where('value', $profile->identifier)->fetchAll() as $row) {
                $row->delete();
            }
            if ($user instanceof User) {
                User::findByPK($user->id)?->delete();
            }
            SocialNetwork::findByPK($network->id)?->delete();
        }
    }
}
