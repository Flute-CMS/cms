<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Servers;

use Flute\Core\Controllers\VisitorCountryController;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Servers\ConnectAddresses;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\FluteTestCase;

final class ConnectAddressesTest extends FluteTestCase
{
    public function test_without_spare_addresses_only_the_primary_one_is_offered(): void
    {
        $server = $this->server();

        self::assertSame(
            [['address' => '10.0.0.1:27015', 'label' => '', 'countries' => [], 'check' => '', 'primary' => true]],
            ConnectAddresses::of($server),
        );
        self::assertSame('steam://connect/10.0.0.1:27015', ConnectAddresses::connectUrl('730', '10.0.0.1:27015'));
        self::assertNull(ConnectAddresses::connectUrl('minecraft', '10.0.0.1:25565'));
    }

    public function test_the_display_address_is_the_primary_one(): void
    {
        $server = $this->server();
        $server->display_ip = 'play.example.com:27015';

        self::assertSame('play.example.com:27015', ConnectAddresses::of($server)[0]['address']);
    }

    public function test_spare_rows_are_normalised_and_broken_ones_dropped(): void
    {
        $server = $this->server();
        $server->setSettings(['check_url' => 'https://main.example.com/ping']);
        $server->proxies = [
            [
                'address' => 'ru.example.com:27015',
                'label' => 'Москва',
                'countries' => 'ru, kz',
                'check' => 'https://ru.example.com/',
            ],
            ['address' => 'no-port.example.com', 'label' => 'x'],
            ['address' => '10.0.0.1:27015'],
            ['address' => 'eu.example.com:27015', 'countries' => 'Europe', 'check' => 'javascript:alert(1)'],
            'garbage',
        ];

        $list = ConnectAddresses::of($server);

        self::assertSame(
            ['10.0.0.1:27015', 'ru.example.com:27015', 'eu.example.com:27015'],
            array_column($list, 'address'),
        );
        self::assertSame('https://main.example.com/ping', $list[0]['check']);
        self::assertSame(['RU', 'KZ'], $list[1]['countries']);
        self::assertSame('Москва', $list[1]['label']);
        self::assertSame([], $list[2]['countries'], 'a country list that is not two-letter codes is no rule');
        self::assertSame('', $list[2]['check'], 'only an http(s) link is probed');
    }

    public function test_the_admin_patterns_hold_the_shapes_the_reader_accepts(): void
    {
        self::assertSame(1, preg_match(ConnectAddresses::ADDRESS_PATTERN, 'proxy.example.com:27015'));
        self::assertSame(0, preg_match(ConnectAddresses::ADDRESS_PATTERN, 'proxy.example.com'));
        self::assertSame(0, preg_match(ConnectAddresses::ADDRESS_PATTERN, 'steam://connect/1.2.3.4:27015'));
        self::assertSame(1, preg_match(ConnectAddresses::COUNTRIES_PATTERN, 'DE, pl,KZ'));
        self::assertSame(0, preg_match(ConnectAddresses::COUNTRIES_PATTERN, 'Germany'));
        self::assertSame(0, preg_match(ConnectAddresses::CHECK_PATTERN, 'javascript:alert(1)'));
    }

    public function test_the_country_comes_from_the_edge_header_or_nowhere(): void
    {
        $request = FluteRequest::create('/visitor/country');
        self::assertNull(VisitorCountryController::country($request));

        $request->headers->set('CF-IPCountry', 'XX');
        self::assertNull(VisitorCountryController::country($request), 'Cloudflare\'s "unknown" is no country');

        $request->headers->set('CF-IPCountry', 'kz');
        self::assertSame('KZ', VisitorCountryController::country($request));
    }

    private function server(): Server
    {
        $server = new Server();
        $server->id = 7;
        $server->ip = '10.0.0.1';
        $server->port = 27015;
        $server->mod = '730';

        return $server;
    }
}
