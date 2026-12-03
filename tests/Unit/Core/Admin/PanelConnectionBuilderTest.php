<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use Flute\Admin\Packages\Server\Support\PanelConnectionBuilder;
use Flute\Admin\Packages\Server\Support\PanelType;
use Flute\Admin\Packages\Server\Support\PanelTypeCatalog;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\PanelConnection;
use Flute\Tests\Support\FluteTestCase;

final class PanelConnectionBuilderTest extends FluteTestCase
{
    public function test_unchanged_url_keeps_stored_secrets_when_fields_are_empty(): void
    {
        $connection = $this->stored(PanelConnection::TYPE_PTERODACTYL, 'https://panel.example.com');

        PanelConnectionBuilder::applySurface(
            $connection,
            $this->type(PanelConnection::TYPE_PTERODACTYL),
            PageContext::permissive([
                'url' => 'https://panel.example.com/',
            ]),
        );

        self::assertSame('ptla_stored', $connection->application_key);
        self::assertSame('ptlc_stored', $connection->client_key);
    }

    public function test_the_clear_box_removes_only_its_own_stored_key(): void
    {
        $connection = $this->stored(PanelConnection::TYPE_PTERODACTYL, 'https://panel.example.com');

        PanelConnectionBuilder::applySurface(
            $connection,
            $this->type(PanelConnection::TYPE_PTERODACTYL),
            PageContext::permissive([
                'url' => 'https://panel.example.com',
                'application_key__clear' => '1',
            ]),
        );

        self::assertNull($connection->application_key);
        self::assertSame('ptlc_stored', $connection->client_key);
    }

    public function test_changed_url_drops_secrets_that_were_not_retyped(): void
    {
        $connection = $this->stored(PanelConnection::TYPE_PTERODACTYL, 'https://panel.example.com');

        $retype = PanelConnectionBuilder::applySurface(
            $connection,
            $this->type(PanelConnection::TYPE_PTERODACTYL),
            PageContext::permissive([
                'url' => 'https://attacker.example.net',
                'client_key' => 'ptlc_new',
            ]),
        );

        self::assertSame([], $retype);
        self::assertNull($connection->application_key);
        self::assertSame('ptlc_new', $connection->client_key);
    }

    public function test_changed_url_with_no_key_typed_asks_for_the_keys_again(): void
    {
        $connection = $this->stored(PanelConnection::TYPE_PTERODACTYL, 'https://panel.example.com');

        $retype = PanelConnectionBuilder::applySurface(
            $connection,
            $this->type(PanelConnection::TYPE_PTERODACTYL),
            PageContext::permissive(['url' => 'https://other.example.net']),
        );

        self::assertSame(['application_key', 'client_key'], $retype);
    }

    public function test_changed_url_keeps_the_username_of_a_user_key_panel(): void
    {
        $connection = $this->stored(PanelConnection::TYPE_AMP, 'https://amp.example.com');

        PanelConnectionBuilder::applySurface(
            $connection,
            $this->type(PanelConnection::TYPE_AMP),
            PageContext::permissive([
                'url' => 'https://other.example.com',
            ]),
        );

        self::assertSame('ptla_stored', $connection->application_key);
        self::assertNull($connection->client_key);
    }

    private function stored(string $type, string $url): PanelConnection
    {
        $connection = new PanelConnection();
        $connection->type = $type;
        $connection->url = $url;
        $connection->application_key = 'ptla_stored';
        $connection->client_key = 'ptlc_stored';

        return $connection;
    }

    private function type(string $key): PanelType
    {
        $type = PanelTypeCatalog::get($key);
        self::assertNotNull($type);

        return $type;
    }
}
