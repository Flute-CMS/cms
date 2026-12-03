<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\SocialNetwork;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\UserSocialNetwork;
use Flute\Core\Modules\Profile\Controllers\ProfileRedirectController;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ProfileSocialSearchTest extends IntegrationTestCase
{
    public function test_an_id_linked_on_two_networks_to_different_accounts_finds_nobody(): void
    {
        $app = $this->bootApp('/profile/search/x');
        $app->get(DatabaseConnection::class)->getOrm();
        $value = (string) random_int(10_000_000_000, 99_999_999_999);
        $created = [];

        try {
            $first = $this->link($value, $created);
            $this->link($value, $created);
            $controller = $app->get(ProfileRedirectController::class);
            $request = $app->get(FluteRequest::class);

            self::assertSame(404, $controller->search($request, $value)->getStatusCode());

            $created[3]->delete();
            $response = $controller->search($request, $value);

            self::assertSame(302, $response->getStatusCode());
            self::assertStringContainsString((string) $first->getUrl(), (string) $response->headers->get('Location'));
        } finally {
            foreach ($created as $row) {
                try {
                    $row->delete();
                } catch (\Throwable) {
                    // @mago-expect lint:no-empty-catch-clause — already removed by the test body.
                }
            }
        }
    }

    /** @param list<object> $created */
    private function link(string $value, array &$created): User
    {
        $tag = bin2hex(random_bytes(4));
        $network = new SocialNetwork();
        $network->key = 'Phpunit' . $tag;
        $network->icon = '';
        $network->enabled = false;
        $network->allowToRegister = false;
        $network->save();

        $user = new User();
        $user->name = 'PHPUnit Search ' . $tag;
        $user->login = 'pss' . $tag;
        $user->email = 'pss' . $tag . '@example.test';
        $user->verified = true;
        $user->approved = true;
        $user->save();

        $link = new UserSocialNetwork();
        $link->user = $user;
        $link->socialNetwork = $network;
        $link->value = $value;
        $link->save();

        array_push($created, $link, $user, $network);

        return $user;
    }
}
