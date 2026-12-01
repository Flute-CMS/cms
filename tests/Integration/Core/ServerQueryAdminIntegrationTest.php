<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Admin\AdminPanel;
use Flute\Admin\Packages\Server\Handlers\UpdateServerAction;
use Flute\Admin\Packages\Server\Support\ServerAddDraft;
use Flute\Admin\Packages\Server\Support\ServerConnectionProbe;
use Flute\Admin\Packages\Server\Support\ServerGames;
use Flute\Admin\Packages\Server\Support\ServerSaver;
use Flute\Admin\Packages\Server\Surfaces\ServerFormBuilder;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\Server;
use Flute\Core\ServerQuery\GameCatalog;
use Flute\Core\ServerQuery\QueryResult;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ServerQueryAdminIntegrationTest extends IntegrationTestCase
{
    public function test_picker_and_ports_come_from_the_catalogue(): void
    {
        $this->bootApp();

        self::assertSame('Valheim', ServerGames::name('valheim'));
        self::assertSame(2456, ServerAddDraft::defaultPort('valheim'));
        self::assertSame(22003, ServerAddDraft::defaultPort('mta'));
        self::assertSame('892970', ServerGames::steamApp('valheim'));
        self::assertSame('730', ServerGames::steamApp('730'));
        self::assertArrayHasKey('other', ServerGames::options());
    }

    public function test_settings_take_one_address_and_a_new_rcon_password_is_tried_at_once(): void
    {
        $app = $this->bootApp();
        $app->get(DatabaseConnection::class)->getOrm();
        $app->get(AdminPanel::class)->initialize();
        template()->addNamespace('admin', path('app/Core/Modules/Admin/Resources/views'));
        template()->addNamespace('admin-server', path('app/Core/Modules/Admin/Packages/Server/Resources/views'));

        $server = new Server();
        self::assertSame(
            [],
            ( new ServerSaver() )->save($server, [
                'name' => 'phpunit rcon',
                'ip' => '203.0.113.12',
                'port' => '27015',
                'mod' => '730',
            ]),
        );

        try {
            $form = ['id' => $server->id, 'name' => 'phpunit rcon', 'mod' => '730', 'enabled' => '1'];
            $refused = ( new UpdateServerAction() )(PageContext::permissive($form + ['address' => 'not an address!']));
            self::assertFalse($refused->isOk());

            // Nothing listens on port 9 here: the login fails at once and the password is kept anyway.
            ( new UpdateServerAction() )(PageContext::permissive($form + ['address' => '127.0.0.1:9', 'rcon' => 'pw']));
            $saved = Server::findByPK($server->id);
            self::assertInstanceOf(Server::class, $saved);
            self::assertSame('127.0.0.1', $saved->ip);
            self::assertSame(9, (int) $saved->port);
            self::assertSame('pw', $saved->rcon);
            self::assertSame('fail', $saved->getSetting(ServerConnectionProbe::RCON_CHECK));
        } finally {
            Server::findByPK($server->id)?->delete();
        }
    }

    public function test_failure_names_the_query_port_and_the_game_hints(): void
    {
        $this->bootApp();
        $server = new Server();
        $server->ip = '203.0.113.9';
        $server->port = 2456;
        $server->mod = 'valheim';

        $message = ServerConnectionProbe::failure($server, QueryResult::failed(QueryResult::ERROR_CLOSED));

        self::assertStringContainsString('203.0.113.9:2457', $message);
        self::assertStringContainsString('-public 1', $message);
        self::assertStringNotContainsString('admin-server.', $message, 'every line is translated');
    }

    public function test_token_field_shows_for_token_games_and_an_empty_post_keeps_the_saved_token(): void
    {
        $app = $this->bootApp();
        $app->get(DatabaseConnection::class)->getOrm();
        $app->get(AdminPanel::class)->initialize();

        $server = new Server();
        $saved = ( new ServerSaver() )->save($server, [
            'name' => 'phpunit palworld',
            'ip' => '203.0.113.10',
            'port' => '8211',
            'mod' => 'palworld',
            'settings__' . GameCatalog::TOKEN_SETTING => 'secret-1',
        ]);
        self::assertSame([], $saved);

        try {
            $tokenWhen = $this->find(ServerFormBuilder::form($server, '/x'), ServerFormBuilder::FORM_ID . '-token');
            self::assertNotNull($tokenWhen);
            self::assertContains('palworld', explode(',', (string) $tokenWhen->getProp('value')));
            self::assertStringNotContainsString(
                'secret-1',
                (string) json_encode($tokenWhen->toArray()),
                'the token is never echoed',
            );

            ( new ServerSaver() )->save($server, [
                'name' => 'phpunit palworld',
                'ip' => '203.0.113.10',
                'port' => '8211',
                'mod' => 'palworld',
                'settings__' . GameCatalog::TOKEN_SETTING => '',
            ]);
            self::assertSame('secret-1', Server::findByPK($server->id)?->getSetting(GameCatalog::TOKEN_SETTING));
        } finally {
            $server->delete();
        }
    }

    public function test_scpsl_secrets_are_never_echoed_and_an_empty_post_keeps_them(): void
    {
        $app = $this->bootApp();
        $app->get(DatabaseConnection::class)->getOrm();
        $app->get(AdminPanel::class)->initialize();
        template()->addNamespace('admin', path('app/Core/Modules/Admin/Resources/views'));
        template()->addNamespace('admin-server', path('app/Core/Modules/Admin/Packages/Server/Resources/views'));

        $form = [
            'name' => 'phpunit scpsl',
            'ip' => '203.0.113.11',
            'port' => '7777',
            'mod' => 'scpsl',
            'settings__scpsl_api_key' => 'api-secret-1',
            'settings__scpsl_ftp_pass' => 'ftp-secret-1',
        ];
        $server = new Server();
        self::assertSame([], ( new ServerSaver() )->save($server, $form));

        try {
            $fields = $this->find(ServerFormBuilder::form($server, '/x'), ServerFormBuilder::FORM_ID . '-scpsl');
            self::assertNotNull($fields);
            $html = (string) json_encode($fields->toArray());
            self::assertStringNotContainsString('api-secret-1', $html);
            self::assertStringNotContainsString('ftp-secret-1', $html);

            ( new ServerSaver() )->save($server, [
                'settings__scpsl_api_key' => '',
                'settings__scpsl_ftp_pass' => '',
            ] + $form);
            $stored = Server::findByPK($server->id);
            self::assertSame('api-secret-1', $stored?->getSetting('scpsl_api_key'));
            self::assertSame('ftp-secret-1', $stored?->getSetting('scpsl_ftp_pass'));
            self::assertStringContainsString(
                'settings__scpsl_api_key__clear',
                $html,
                'a stored secret offers the clear box',
            );

            ( new ServerSaver() )->save($server, [
                'settings__scpsl_api_key' => '',
                'settings__scpsl_api_key__clear' => '1',
                'settings__scpsl_ftp_pass' => '',
            ] + $form);
            $stored = Server::findByPK($server->id);
            self::assertNull($stored?->getSetting('scpsl_api_key'));
            self::assertNull($stored?->getSetting('scpsl_api_key__clear'));
            self::assertSame('ftp-secret-1', $stored?->getSetting('scpsl_ftp_pass'));
        } finally {
            $server->delete();
        }
    }

    private function find(Component $component, string $id): ?Component
    {
        if ($component->getId() === $id) {
            return $component;
        }

        foreach ($component->getChildren() as $child) {
            if (( $found = $this->find($child, $id) ) !== null) {
                return $found;
            }
        }

        return null;
    }
}
