<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Cycle\Database\Injection\Parameter;
use Flute\Admin\Packages\Social\Support\SteamAuthProvisioner;
use Flute\Core\Api\Resources\Config\AppConfigResource;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\SocialNetwork;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Entering a Steam Web API key turns on "Sign in with Steam" once, and never
 * overrides an admin who later disabled it.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class SteamAuthProvisionerIntegrationTest extends IntegrationTestCase
{
    public function test_steam_provider_is_created_once_and_respects_a_disabled_row(): void
    {
        $app = $this->bootApp();
        $app->get(DatabaseConnection::class)->getOrm();
        $db = db();
        $existing = $db
            ->select()
            ->from('social_networks')
            ->where('key', 'in', new Parameter(['Steam', 'HttpsSteam']))
            ->fetchAll();
        $db
            ->delete('social_networks')
            ->where('key', 'in', new Parameter(['Steam', 'HttpsSteam']))
            ->run();

        try {
            $provisioner = new SteamAuthProvisioner();

            self::assertFalse($provisioner->ensureFor(''), 'no key → nothing to enable');

            // The API path: PATCH /api/v1/config/app {steam_api} runs the resource's post-write hook.
            $resource = new AppConfigResource();
            self::assertTrue($resource->field('steam_api')?->isWritable(), 'steam_api is a write-only secret');
            self::assertTrue($resource->field('steam_api')?->isSensitive(), 'steam_api is never echoed');
            self::assertSame([], $resource->afterWrite(['name']));
            config()->set('app.steam_api', 'ABCDEF0123456789');
            self::assertSame(['steam_auth_enabled' => true], $resource->afterWrite(['steam_api']));
            $db->delete('social_networks')->where('key', 'Steam')->run();

            self::assertTrue($provisioner->ensureFor('ABCDEF0123456789'));

            $row = SocialNetwork::query()->where('key', 'Steam')->fetchOne();
            self::assertInstanceOf(SocialNetwork::class, $row);
            self::assertTrue($row->enabled);
            self::assertTrue($row->allowToRegister);

            self::assertFalse($provisioner->ensureFor('ABCDEF0123456789'), 'second call must not duplicate');

            $db->update('social_networks', ['enabled' => false])->where('key', 'Steam')->run();
            self::assertFalse($provisioner->ensureFor('NEWKEY0123456789'));
            self::assertSame(
                0,
                (int) $db->select('enabled')->from('social_networks')->where('key', 'Steam')->run()->fetchColumn(),
                'an admin-disabled Steam provider stays disabled',
            );
        } finally {
            $db
                ->delete('social_networks')
                ->where('key', 'in', new Parameter(['Steam', 'HttpsSteam']))
                ->run();
            foreach ($existing as $row) {
                $db->insert('social_networks')->values($row)->run();
            }
        }
    }
}
