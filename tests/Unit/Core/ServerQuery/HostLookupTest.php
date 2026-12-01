<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\ServerQuery;

use Flute\Core\Cache\Adapters\ArrayAdapterCacheDriver;
use Flute\Core\ServerQuery\Transport\HostLookup;
use Flute\Tests\Support\FluteTestCase;
use Psr\Log\NullLogger;

final class HostLookupTest extends FluteTestCase
{
    private ArrayAdapterCacheDriver $cache;

    protected function setUp(): void
    {
        parent::setUp();

        $this->cache = new ArrayAdapterCacheDriver([], new NullLogger());
    }

    public function test_an_ip_literal_is_used_as_given_and_never_looked_up(): void
    {
        $hosts = new HostLookup($this->cache);

        self::assertSame('203.0.113.5', $hosts->address('203.0.113.5'));
        self::assertSame('2001:db8::1', $hosts->address('[2001:db8::1]'));
        self::assertFalse($this->cache->has(self::key('a.203.0.113.5')));
    }

    public function test_the_system_resolver_reads_the_hosts_file(): void
    {
        self::assertNotNull(( new HostLookup($this->cache) )->address('localhost'));
        self::assertTrue($this->cache->has(self::key('a.localhost')));
    }

    public function test_a_name_that_does_not_resolve_is_remembered_as_missing(): void
    {
        $hosts = new HostLookup($this->cache);

        self::assertNull($hosts->address('no-such-host.invalid'));
        self::assertSame(['v' => null], $this->cache->get(self::key('a.no-such-host.invalid')));
    }

    public function test_a_remembered_answer_is_served_without_a_lookup(): void
    {
        $this->cache->set(self::key('a.game.example.invalid'), ['v' => '198.51.100.7'], 60);
        $this->cache->set(
            self::key('srv._minecraft._tcp.mc.example.invalid'),
            ['v' => ['play.example.invalid', 25570]],
            60,
        );
        $hosts = new HostLookup($this->cache);

        self::assertSame('198.51.100.7', $hosts->address('Game.Example.invalid'));
        self::assertSame(['play.example.invalid', 25570], $hosts->srv('_minecraft._tcp.mc.example.invalid'));
    }

    public function test_a_name_with_only_an_ipv6_address_gives_a_literal_every_socket_address_brackets(): void
    {
        $this->cache->set(self::key('a.v6only.example.invalid'), ['v' => '2001:db8::7'], 60);
        $address = ( new HostLookup($this->cache) )->address('v6only.example.invalid');

        self::assertSame('2001:db8::7', $address);
        self::assertSame('[2001:db8::7]', HostLookup::bracket((string) $address));
        self::assertSame('[2001:db8::7]', HostLookup::bracket('[2001:db8::7]'));
        self::assertSame('203.0.113.5', HostLookup::bracket('203.0.113.5'));
        self::assertSame('game.example.invalid', HostLookup::bracket('game.example.invalid'));
    }

    public function test_an_internationalised_name_is_looked_up_in_its_ascii_form(): void
    {
        if (!function_exists('idn_to_ascii')) {
            self::markTestSkipped('needs the intl extension');
        }

        $this->cache->set(self::key('a.xn--e1afmkfd.xn--p1ai'), ['v' => '198.51.100.9'], 60);
        $this->cache->set(
            self::key('srv._minecraft._tcp.xn--e1afmkfd.xn--p1ai'),
            ['v' => ['xn--e1afmkfd.xn--p1ai', 25565]],
            60,
        );
        $hosts = new HostLookup($this->cache);

        self::assertSame('198.51.100.9', $hosts->address('пример.рф'));
        self::assertSame(['xn--e1afmkfd.xn--p1ai', 25565], $hosts->srv('_minecraft._tcp.пример.рф'));
    }

    public function test_a_name_known_only_by_its_ipv6_address_resolves_to_it_and_ipv4_comes_first(): void
    {
        $answers = ['lan-v6' => ['fd00::42'], 'dual' => ['2001:db8::1', '198.51.100.3'], 'gone' => []];
        $hosts = new HostLookup($this->cache, static fn(string $host): ?array => $answers[$host]);

        self::assertSame('fd00::42', $hosts->address('lan-v6'));
        self::assertSame('198.51.100.3', $hosts->address('dual'));
        self::assertNull($hosts->address('gone'));
    }

    public function test_a_name_this_php_cannot_look_up_goes_to_the_socket_as_the_name(): void
    {
        $hosts = new HostLookup($this->cache, static fn(): ?array => null);

        self::assertSame('lan-v6', $hosts->address('lan-v6'));
    }

    public function test_the_system_resolver_reads_ipv6_entries_of_the_hosts_file(): void
    {
        if (!function_exists('socket_addrinfo_lookup')) {
            self::markTestSkipped('needs the sockets extension');
        }

        $seen = [];
        foreach (socket_addrinfo_lookup('localhost', null, ['ai_socktype' => SOCK_STREAM]) ?: [] as $info) {
            $addr = socket_addrinfo_explain($info)['ai_addr'];
            $seen[] = $addr['sin6_addr'] ?? $addr['sin_addr'];
        }
        if (!in_array('::1', $seen, true)) {
            self::markTestSkipped('the hosts file has no ::1 localhost');
        }

        self::assertSame('127.0.0.1', ( new HostLookup($this->cache) )->address('localhost'));
    }

    /** @return iterable<string, array{string, string}> */
    public static function disabledLookups(): iterable
    {
        yield 'no DNS function' => ['dns_get_record', '127.0.0.1'];
        yield 'no sockets lookup' => ['dns_get_record,socket_addrinfo_lookup', '127.0.0.1'];
        yield 'no lookup at all' => ['dns_get_record,socket_addrinfo_lookup,gethostbynamel', 'localhost'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('disabledLookups')]
    public function test_a_host_that_disables_lookups_still_gets_the_address_as_entered(
        string $disabled,
        string $address,
    ): void {
        $script =
            'require '
            . var_export(dirname(__DIR__, 4) . '/vendor/autoload.php', true)
            . ';'
            . '$h = new Flute\\Core\\ServerQuery\\Transport\\HostLookup(new Flute\\Core\\Cache\\Adapters\\ArrayAdapterCacheDriver([], new Psr\\Log\\NullLogger()));'
            . 'echo json_encode([$h->srv("_minecraft._tcp.localhost"), $h->address("localhost")]);';
        $out = shell_exec(
            escapeshellarg(PHP_BINARY)
            . ' -d disable_functions='
            . $disabled
            . ' -r '
            . escapeshellarg($script)
            . ' 2>&1',
        );

        self::assertSame(json_encode([null, $address]), $out);
    }

    private static function key(string $lookup): string
    {
        return 'server_query.host.' . md5($lookup);
    }
}
