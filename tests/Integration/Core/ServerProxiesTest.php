<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Admin\Packages\Server\Support\ServerSaver;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Modules\Sections\Sections\Catalog\HeroSection;
use Flute\Core\Modules\Studio\Components\ComponentMarkup;
use Flute\Core\Modules\Studio\Components\Data\ServersSource;
use Flute\Core\Modules\Studio\Overrides\BlockOverrideRenderer;
use Flute\Core\Servers\ConnectAddresses;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ServerProxiesTest extends IntegrationTestCase
{
    public function test_spare_addresses_are_saved_read_and_drawn(): void
    {
        $this->bootApp('/');
        $server = self::server();

        try {
            $base = ['name' => 'e2e-proxy', 'ip' => '10.0.0.1', 'port' => '27015', 'mod' => '730', 'enabled' => '1'];

            $errors = ( new ServerSaver() )->save(
                $server,
                $base
                + [
                    'proxies__present' => '1',
                    'proxies' => [[
                        'address' => 'no-port.example.com',
                        'label' => '',
                        'countries' => '',
                        'check' => '',
                    ]],
                ],
            );
            self::assertArrayHasKey('proxies', $errors, 'an address without a port is refused at the field');

            $errors = ( new ServerSaver() )->save(
                $server,
                $base
                + [
                    'settings__check_url' => 'https://main.example.com/ping',
                    'proxies__present' => '1',
                    'proxies' => [
                        [
                            'address' => 'ru.example.com:27015',
                            'label' => 'Moscow',
                            'countries' => 'ru, kz',
                            'check' => 'https://ru.example.com/',
                            '_order' => '1',
                        ],
                        ['address' => '', 'label' => '', 'countries' => '', 'check' => '', '_order' => '2'],
                    ],
                ],
            );
            self::assertSame([], $errors);

            $fresh = Server::findByPK($server->id);
            self::assertInstanceOf(Server::class, $fresh);
            self::assertSame(
                ['10.0.0.1:27015', 'ru.example.com:27015'],
                array_column(ConnectAddresses::of($fresh), 'address'),
            );
            self::assertSame(['RU', 'KZ'], ConnectAddresses::of($fresh)[1]['countries']);
            self::assertSame('https://main.example.com/ping', ConnectAddresses::of($fresh)[0]['check']);

            // the add wizard and the API post no list: what is stored stays
            self::assertSame([], ( new ServerSaver() )->save($fresh, $base));
            self::assertCount(2, ConnectAddresses::of(Server::findByPK($server->id)));

            $row = ServersSource::live('', 12, [$server->id])[0];
            self::assertSame('10.0.0.1:27015', $row['address']);
            self::assertSame('steam://connect/10.0.0.1:27015', $row['link']);
            self::assertSame('10.0.0.1:27015, ru.example.com:27015', $row['addresses']);

            $html = self::draw($fresh);
            self::assertStringContainsString('data-server-connect="' . $server->id . '"', $html);
            self::assertStringContainsString('ru.example.com:27015', $html);
            self::assertStringContainsString(
                'data-remember-auto="12" data-remember-own="30" data-check-ms="2500"',
                $html,
            );

            config()->set('servers.connect_check_ms', 999999);
            self::assertSame(
                10000,
                ConnectAddresses::timing()['check_ms'],
                'a stored value is held within the field bounds',
            );
            self::assertStringContainsString(
                'href="steam://connect/10.0.0.1:27015"',
                $html,
                'the page prints the primary one',
            );
        } finally {
            Server::findByPK($server->id)?->delete();
        }
    }

    public function test_the_studio_template_and_its_copy_keep_the_choice_of_address(): void
    {
        $this->bootApp('/');
        $template = (string) HeroSection::template();
        $data = [
            'server' => [
                'name' => 'Retake',
                'address' => '10.0.0.1:27015',
                'connect' => [
                    'id' => 9,
                    'steam' => true,
                    'addresses' => [
                        ['address' => '10.0.0.1:27015', 'label' => '', 'primary' => true],
                        ['address' => '10.0.0.2:27015', 'label' => 'Moscow', 'countries' => ['RU'], 'check' => ''],
                    ],
                ],
                'link' => 'steam://connect/10.0.0.1:27015',
                'online' => true,
                'players' => 1,
                'max_players' => 10,
            ],
        ];
        $paint = static fn(string $markup, array $data): string => (string) BlockOverrideRenderer::paint(
            $markup,
            HeroSection::model(['title' => 'Play'], $data),
            HeroSection::parts([], $data, []),
            HeroSection::contract(),
        );

        // The owner's copy of the block goes through the same cleaner: nothing of the choice is dropped.
        $dropped = [];
        ComponentMarkup::clean($template, HeroSection::contract()->attributes(), static function (
            \DOMElement $el,
            string $why,
            ?string $attr,
        ) use (&$dropped): void {
            $dropped[] = $el->nodeName . ' ' . $why . ' ' . $attr;
        });
        self::assertSame([], $dropped);

        $html = $paint($template, $data);
        self::assertStringContainsString('data-server-connect="9"', $html);
        self::assertStringContainsString('data-server-connect-pick="10.0.0.2:27015"', $html);
        self::assertStringContainsString(
            'data-copy-value="10.0.0.1:27015"',
            $html,
            'the kit copies: the icon turns into a check',
        );
        self::assertStringContainsString('copy-value__icon--done', $html);
        self::assertSame(1, substr_count($html, '<script type="module"'), 'the script once for the block');

        // Without a spare address: no choice, no script.
        $data['server']['connect']['addresses'] = [$data['server']['connect']['addresses'][0]];
        $html = $paint($template, $data);
        self::assertStringNotContainsString('data-server-connect-pick', $html);
        self::assertStringNotContainsString('<script', $html);
        self::assertStringContainsString('data-server-connect=""', $html);
    }

    public function test_without_spare_addresses_the_markup_stays_as_before(): void
    {
        $this->bootApp('/');
        $server = self::server();

        try {
            $html = self::draw($server);

            self::assertStringNotContainsString('data-server-connect=', $html);
            self::assertStringNotContainsString('server-connect.js', $html);
            self::assertStringContainsString('data-copy-value="10.0.0.1:27015"', $html);
            self::assertStringContainsString('href="steam://connect/10.0.0.1:27015"', $html);
        } finally {
            $server->delete();
        }
    }

    private static function draw(Server $server): string
    {
        $tmp = sys_get_temp_dir() . '/flute-server-connect-' . bin2hex(random_bytes(6));
        mkdir($tmp, 0o777, true);
        template()->addNamespace('zzconnect', $tmp);
        file_put_contents($tmp . '/probe.blade.php', '<x-server-connect :server="$s" />');

        return view('zzconnect::probe', ['s' => $server])->render();
    }

    private static function server(): Server
    {
        $s = new Server();
        $s->name = 'e2e-proxy';
        $s->ip = '10.0.0.1';
        $s->port = 27015;
        $s->mod = '730';
        $s->enabled = true;
        $s->createdAt = new \DateTimeImmutable();
        $s->save();

        return $s;
    }
}
