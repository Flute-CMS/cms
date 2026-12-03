<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use Flute\Admin\Packages\Server\Support\PanelMatch;
use Flute\Core\Database\Entities\Server;
use Flute\Tests\Support\FluteTestCase;

final class PanelMatchTest extends FluteTestCase
{
    public function test_links_by_identifier_then_address_then_unique_port_behind_a_bind_address(): void
    {
        $linked = $this->server(1, '10.0.0.5', 27016, 7, 'abc');
        $byAddr = $this->server(2, '203.0.113.7', 28015);
        $byPort = $this->server(3, '198.51.100.20', 27015);

        $matches = PanelMatch::match(
            [
                $this->row('1', 'abc', '1.2.3.4', 1), // identifier wins over a wrong address
                $this->row('2', 'def', '203.0.113.7', 28015), // same ip:port
                $this->row('3', 'ghi', '0.0.0.0', 27015), // bind address: the only server on that port
                $this->row('4', 'jkl', '203.0.113.9', 27015), // public ip, different address: no guess
            ],
            7,
            [$linked, $byAddr, $byPort],
        );

        self::assertSame([1 => 1, 2 => 2, 3 => 3], array_map(static fn(Server $s): int => $s->id, $matches));
        self::assertFalse(PanelMatch::isGuess($this->row('1', 'abc', '1.2.3.4', 1), $linked, 7));
        self::assertFalse(PanelMatch::isGuess($this->row('2', 'def', '203.0.113.7', 28015), $byAddr, 7));
        self::assertTrue(PanelMatch::isGuess($this->row('3', 'ghi', '0.0.0.0', 27015), $byPort, 7));
    }

    public function test_port_guess_needs_a_single_candidate(): void
    {
        $matches = PanelMatch::match([$this->row('1', 'a', '0.0.0.0', 27015)], null, [
            $this->server(1, '1.1.1.1', 27015),
            $this->server(2, '2.2.2.2', 27015),
        ]);

        self::assertSame([], $matches);
    }

    private function server(int $id, string $ip, int $port, ?int $panel = null, ?string $identifier = null): Server
    {
        $server = new Server();
        $server->id = $id;
        $server->name = 'S' . $id;
        $server->ip = $ip;
        $server->port = $port;
        $server->panel_connection_id = $panel;
        $server->panel_identifier = $identifier;

        return $server;
    }

    /** @return array<string, mixed> */
    private function row(string $ext, string $identifier, string $ip, int $port): array
    {
        return ['external_id' => $ext, 'identifier' => $identifier, 'ip' => $ip, 'port' => $port];
    }
}
