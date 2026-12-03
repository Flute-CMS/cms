<?php

declare(strict_types = 1);

namespace Flute\Core\ServerQuery\Drivers {
    use Psr\Log\NullLogger;

    if (!function_exists(__NAMESPACE__ . '\logs')) {
        /** Namespace-local stub: the driver runs here without the application container. */
        function logs(): NullLogger
        {
            return new NullLogger();
        }
    }
}

namespace Flute\Tests\Unit\Core\ServerQuery {
    use Flute\Core\Integrations\ExternalApi;
    use Flute\Core\Integrations\ExternalApiRegistry;
    use Flute\Core\ServerQuery\Drivers\SteamWebApiFallback;
    use Flute\Core\ServerQuery\Drivers\ValveQueryDriver;
    use Flute\Core\ServerQuery\QueryResult;
    use Flute\Tests\Unit\Core\Integrations\ExternalApiTestCase;
    use GuzzleHttp\Psr7\Response;

    /**
     * The HTTP fallback of the Valve driver spends the site's shared Steam budget
     * and never turns a Steam failure into anything but "no answer".
     */
    final class SteamWebApiFallbackTest extends ExternalApiTestCase
    {
        private const SERVER =
            '{"response":{"servers":[{"addr":"203.0.113.7:27015","gameport":27015,"steamid":"90071992547409920",'
                . '"name":"Flute Public","appid":730,"gamedir":"csgo","version":"1.40.1.2","product":"cs2","region":255,'
                . '"players":12,"max_players":20,"bots":0,"map":"de_mirage","secure":true,"dedicated":true,"os":"l",'
                . '"gametype":"competitive"}]}}';

        private string $key = 'STEAMKEY0123456789ABCDEF';

        public function test_a_listed_server_is_online_and_the_request_is_counted_and_briefly_remembered(): void
        {
            $api = $this->steam([self::body(self::SERVER)]);

            $result = SteamWebApiFallback::query('203.0.113.7', 27015, '730', $api);

            self::assertNotNull($result);
            self::assertTrue($result->online);
            self::assertSame('Flute Public', $result->hostname);
            self::assertSame('de_mirage', $result->map);
            self::assertSame(12, $result->players);
            self::assertSame(20, $result->maxPlayers);
            self::assertSame('730', $result->game);
            self::assertSame(1, $result->additional['vac']);
            self::assertTrue($result->additional['steam_web_api']);

            self::assertSame('/IGameServersService/GetServerList/v1/', $this->requests[0]->getUri()->getPath());
            parse_str($this->requests[0]->getUri()->getQuery(), $query);
            self::assertSame('\appid\730\addr\203.0.113.7:27015', $query['filter']);
            self::assertSame($this->key, $query['key']);
            self::assertSame([['extapi', 'steam']], $this->spent);

            SteamWebApiFallback::query('203.0.113.7', 27015, '730', $api);
            self::assertCount(1, $this->requests);
        }

        public function test_an_unlisted_server_and_a_failing_steam_are_no_answer(): void
        {
            $api = $this->steam([self::body('{"response":{}}'), new Response(503)]);

            self::assertNull(SteamWebApiFallback::query('203.0.113.7', 27015, '730', $api));
            self::assertNull(SteamWebApiFallback::query('203.0.113.8', 27015, '730', $api));
            self::assertCount(2, $this->requests);
        }

        public function test_an_old_answer_is_never_shown_as_the_live_status(): void
        {
            $api = $this->steam([self::body(self::SERVER), new Response(503)]);

            self::assertNotNull(SteamWebApiFallback::query('203.0.113.7', 27015, '730', $api));
            $this->now += 61;

            self::assertNull(SteamWebApiFallback::query('203.0.113.7', 27015, '730', $api));
        }

        public function test_without_an_app_id_steam_is_not_asked(): void
        {
            $api = $this->steam([self::body(self::SERVER)]);

            self::assertNull(SteamWebApiFallback::query('203.0.113.7', 27015, null, $api));
            self::assertSame([], $this->requests);
        }

        public function test_without_a_key_nothing_is_sent(): void
        {
            $this->key = '';
            $api = $this->steam([self::body(self::SERVER)]);

            self::assertNull(SteamWebApiFallback::query('203.0.113.7', 27015, '730', $api));
            self::assertSame(
                [],
                SteamWebApiFallback::queryBatch(['a' => [
                    'ip' => '203.0.113.7',
                    'port' => 27015,
                    'app' => '730',
                ]], $api),
            );
            self::assertSame([], $this->requests);
            self::assertSame([], $this->spent);
        }

        public function test_a_batch_keeps_the_servers_steam_answered_for(): void
        {
            $api = $this->steam([self::body(self::SERVER), new Response(503)]);

            $results = SteamWebApiFallback::queryBatch([
                'a' => ['ip' => '203.0.113.7', 'port' => 27015, 'app' => '730'],
                'b' => ['ip' => '203.0.113.8', 'port' => 27015, 'app' => '730'],
            ], $api);

            self::assertSame(['a'], array_keys($results));
        }

        public function test_the_driver_falls_back_when_udp_is_silent_and_stays_offline_when_steam_fails_too(): void
        {
            $port = self::silentUdpPort();
            $driver = new ValveQueryDriver($this->steam([self::body(self::SERVER), new Response(503)]));

            $listed = $driver->query('127.0.0.1', $port, 1, ['steam_app' => '730']);
            $this->now += 61;
            $failed = $driver->query('127.0.0.1', $port, 1, ['steam_app' => '730']);

            self::assertTrue($listed->online);
            self::assertSame('Flute Public', $listed->hostname);
            self::assertFalse($failed->online);
            self::assertCount(2, $this->requests);
        }

        public function test_the_driver_batch_asks_steam_only_about_the_servers_udp_missed(): void
        {
            $driver = new ValveQueryDriver($this->steam([self::body(self::SERVER)]));

            $results = $driver->queryBatch([
                'a' => ['ip' => '127.0.0.1', 'port' => self::silentUdpPort(), 'settings' => ['steam_app' => '730']],
            ], 1);

            self::assertTrue($results['a']->online);
            self::assertSame('de_mirage', $results['a']->map);
            self::assertCount(1, $this->requests);
        }

        public function test_the_gathered_part_asks_steam_nothing_and_no_call_starts_past_the_budget(): void
        {
            $driver = new ValveQueryDriver($this->steam([self::body(self::SERVER)]));
            $servers = [
                'a' => ['ip' => '127.0.0.1', 'port' => self::silentUdpPort(), 'settings' => ['steam_app' => '730']],
            ];

            $udp = $driver->askAll($servers, 1);
            $late = $driver->withSteam($servers, $udp, microtime(true) - 1);

            self::assertFalse($udp['a']->online);
            self::assertFalse($late['a']->online);
            self::assertSame([], $this->requests);
        }

        public function test_fields_of_another_type_are_cast_or_left_out_instead_of_failing_the_batch(): void
        {
            $api = $this->steam([self::body(
                '{"response":{"servers":[{"name":"Server","players":"12","max_players":32.0,"map":["x"],'
                . '"appid":"730","version":7,"gamedir":null,"secure":"1","bots":"many"}]}}',
            )]);

            $result = SteamWebApiFallback::query('203.0.113.7', 27015, '730', $api);

            self::assertNotNull($result);
            self::assertSame('Server', $result->hostname);
            self::assertSame(12, $result->players);
            self::assertSame(32, $result->maxPlayers);
            self::assertNull($result->map);
            self::assertSame('730', $result->game);
            self::assertSame('7', $result->version);
            self::assertSame('', $result->additional['description']);
            self::assertSame(1, $result->additional['vac']);
            self::assertNull(SteamWebApiFallback::query('203.0.113.8', 27015, '730', $this->steam([self::body(
                '{"response":{"servers":"none"}}',
            )])));
        }

        public function test_a_failing_steam_call_keeps_the_udp_answer_and_the_other_servers(): void
        {
            $calls = 0;
            $api = $this->api(
                [self::body(self::SERVER)],
                register: fn(ExternalApiRegistry $registry) => $this->registerSteam($registry, function () use (
                    &$calls,
                ): string {
                    if ($calls++ === 0) {
                        throw new \RuntimeException('key store down');
                    }

                    return $this->key;
                }),
            );
            $driver = new ValveQueryDriver($api);
            $servers = [
                'a' => ['ip' => '203.0.113.7', 'port' => 27015, 'settings' => ['steam_app' => '730']],
                'b' => ['ip' => '203.0.113.8', 'port' => 27015, 'settings' => ['steam_app' => '730']],
            ];
            $udp = array_map(static fn(): QueryResult => QueryResult::failed(QueryResult::ERROR_NO_ANSWER), $servers);

            $results = $driver->withSteam($servers, $udp, microtime(true) + 5);

            self::assertSame($udp['a'], $results['a']);
            self::assertTrue($results['b']->online);
        }

        /** @param list<mixed> $responses */
        private function steam(array $responses): ExternalApi
        {
            return $this->api($responses, register: fn(ExternalApiRegistry $registry) => $this->registerSteam(
                $registry,
                fn(): string => $this->key,
            ));
        }

        private static function body(string $json): Response
        {
            return new Response(200, ['Content-Type' => 'application/json'], $json);
        }

        /** A loopback port nothing listens on. */
        private static function silentUdpPort(): int
        {
            $socket = stream_socket_server('udp://127.0.0.1:0', $errno, $error, STREAM_SERVER_BIND);
            $port = (int) substr((string) stream_socket_get_name($socket, false), strlen('127.0.0.1:'));
            fclose($socket);

            return $port;
        }
    }
}
