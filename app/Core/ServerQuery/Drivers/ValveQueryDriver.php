<?php

declare(strict_types = 1);

namespace Flute\Core\ServerQuery\Drivers;

use Flute\Core\Integrations\ExternalApi;
use Flute\Core\ServerQuery\Drivers\Valve\A2SInfoParser;
use Flute\Core\ServerQuery\Drivers\Valve\A2SResultMapper;
use Flute\Core\ServerQuery\Drivers\Valve\ValveSocketTransport;
use Flute\Core\ServerQuery\QueryDriverInterface;
use Flute\Core\ServerQuery\QueryFailure;
use Flute\Core\ServerQuery\QueryResult;
use Flute\Core\ServerQuery\Transport\HostLookup;
use Flute\Core\ServerQuery\Transport\UdpSocket;

/**
 * Settings: `query_port`, `query_players` (false = skip the list), `query_rules`.
 *
 * @link https://developer.valvesoftware.com/wiki/Server_queries
 */
class ValveQueryDriver implements QueryDriverInterface
{
    private const A2S_INFO_REQUEST = "\xFF\xFF\xFF\xFF\x54Source Engine Query\x00";

    private const A2S_PLAYER_REQUEST = "\xFF\xFF\xFF\xFF\x55";

    /** GoldSrc's text-era player query: protected ReHLDS servers drop A2S_PLAYER yet answer this with the same 0x44 list. */
    private const LEGACY_PLAYER_REQUEST = "\xFF\xFF\xFF\xFFplayers";

    private const A2S_RULES_REQUEST = "\xFF\xFF\xFF\xFF\x56";

    private const NO_CHALLENGE = "\xFF\xFF\xFF\xFF";

    private A2SInfoParser $parser;

    /** @param ?ExternalApi $steam the transport of the Steam Web API fallback; null = the site's own */
    public function __construct(
        private readonly ?ExternalApi $steam = null,
    ) {
        $this->parser = new A2SInfoParser();
    }

    public function query(string $ip, int $port, int $timeout = 3, array $settings = []): QueryResult
    {
        $queryPort = (int) ( $settings['query_port'] ?? $port );

        try {
            $info = $this->info(UdpSocket::open($ip, $queryPort, $timeout));
        } catch (QueryFailure $e) {
            if ($e->reason === QueryResult::ERROR_REFUSED || $e->reason === QueryResult::ERROR_WRONG_PROTOCOL) {
                throw $e;
            }

            try {
                return (
                    SteamWebApiFallback::query(
                        $ip,
                        $queryPort,
                        $settings['steam_app'] ?? null,
                        $this->steam,
                    ) ?? $e->toResult()
                );
            } catch (\Throwable) {
                return $e->toResult();
            }
        }

        // PLAYER and RULES on their own sockets: GoldSrc loses the challenge when INFO shares one.
        $players = $settings['query_players'] ?? true
            ? $this->optional($ip, $queryPort, $timeout, $this->players(...))
            : null;
        $rules = !empty($settings['query_rules'])
            ? $this->optional($ip, $queryPort, $timeout, $this->rules(...))
            : null;

        return A2SResultMapper::map($info, $players, $rules ?? []);
    }

    /**
     * @param array<array-key, array{ip: string, port: int, settings?: array<string, mixed>}> $servers
     * @return array<array-key, QueryResult>
     */
    public function queryBatch(array $servers, int $timeout = 3): array
    {
        return $this->withSteam($servers, $this->askAll($servers, $timeout), microtime(true) + $timeout);
    }

    /**
     * UDP only: waits on nothing but its own sockets, so a gather can run it beside other tasks.
     *
     * @param array<array-key, array{ip: string, port: int, settings?: array<string, mixed>}> $servers
     * @return array<array-key, QueryResult>
     */
    public function askAll(array $servers, int $timeout = 3): array
    {
        $transport = new ValveSocketTransport($this->parser);
        $results = [];
        $infoSockets = [];
        $playerSockets = [];

        foreach ($servers as $id => $cfg) {
            $results[$id] = QueryResult::failed(QueryResult::ERROR_NO_ANSWER);
            $queryPort = (int) ( $cfg['settings']['query_port'] ?? $cfg['port'] );
            $addr = 'udp://' . HostLookup::bracket($cfg['ip']) . ':' . $queryPort;

            if ($s1 = $this->openNonBlocking($addr, $timeout)) {
                if (@fwrite($s1, self::A2S_INFO_REQUEST)) {
                    $infoSockets[$id] = $s1;
                } else {
                    fclose($s1);
                }
            }

            if (( $cfg['settings']['query_players'] ?? true ) && ( $s2 = $this->openNonBlocking($addr, $timeout) )) {
                $challenged = @fwrite($s2, self::A2S_PLAYER_REQUEST . self::NO_CHALLENGE);
                $legacy = @fwrite($s2, self::LEGACY_PLAYER_REQUEST);
                if ($challenged || $legacy) {
                    $playerSockets[$id] = $s2;
                } else {
                    fclose($s2);
                }
            }
        }

        $infoData = [];
        $playerData = [];

        $transport->gatherDual($infoSockets, $playerSockets, $timeout, $infoData, $playerData);

        foreach ([...array_values($infoSockets), ...array_values($playerSockets)] as $sock) {
            @fclose($sock);
        }

        foreach ($results as $id => $_) {
            $info = $infoData[$id] ?? null;
            if (is_array($info)) {
                $players = $playerData[$id] ?? null;
                $results[$id] = A2SResultMapper::map($info, is_array($players) ? array_values($players) : null);
            }
        }

        return $results;
    }

    /**
     * Asks the Steam Web API about the servers UDP got no answer from; no new call starts after $until.
     *
     * @param array<array-key, array{ip: string, port: int, settings?: array<string, mixed>}> $servers
     * @param array<array-key, QueryResult> $results what askAll() returned
     * @return array<array-key, QueryResult>
     */
    public function withSteam(array $servers, array $results, float $until): array
    {
        $failed = [];

        foreach ($results as $id => $result) {
            if ($result->error === QueryResult::ERROR_NO_ANSWER && isset($servers[$id])) {
                // Steam lists a server by its query address, not the game port.
                $failed[$id] = [
                    'ip' => $servers[$id]['ip'],
                    'port' => (int) ( $servers[$id]['settings']['query_port'] ?? $servers[$id]['port'] ),
                    'app' => $servers[$id]['settings']['steam_app'] ?? null,
                ];
            }
        }

        foreach (SteamWebApiFallback::queryBatch($failed, $this->steam, $until) as $id => $r) {
            $results[$id] = $r;
        }

        return $results;
    }

    /**
     * @return array<string, mixed>
     * @throws QueryFailure
     */
    private function info(UdpSocket $socket): array
    {
        $expect = [A2SInfoParser::RESPONSE_INFO_SOURCE, A2SInfoParser::RESPONSE_INFO_GOLDSRC];
        [$type, $payload] = $this->exchange($socket, self::A2S_INFO_REQUEST, $expect);

        // Since 2020 Source servers answer the first INFO with a challenge to echo back.
        if ($type === A2SInfoParser::RESPONSE_CHALLENGE && strlen($payload) >= 4) {
            [$type, $payload] = $this->exchange($socket, self::A2S_INFO_REQUEST . substr($payload, 0, 4), $expect);
        }

        if ($type === A2SInfoParser::RESPONSE_PRINT) {
            throw new QueryFailure(QueryResult::ERROR_REFUSED, trim(rtrim($payload, "\x00")));
        }

        $info = $type === null ? null : $this->parser->parseInfoByType($type, $payload);

        if (!is_array($info) || !isset($info['hostname'])) {
            throw new QueryFailure(QueryResult::ERROR_WRONG_PROTOCOL);
        }

        return $info;
    }

    /**
     * @return list<array{name: string, score: int, time: float}>
     * @throws QueryFailure
     */
    private function players(UdpSocket $socket): array
    {
        $socket->send(self::LEGACY_PLAYER_REQUEST);
        $payload = $this->challenged($socket, self::A2S_PLAYER_REQUEST, A2SInfoParser::RESPONSE_PLAYER);

        return array_values($this->parser->parsePlayerList($payload));
    }

    /**
     * @return array<string, string>
     * @throws QueryFailure
     */
    private function rules(UdpSocket $socket): array
    {
        return $this->parser->parseRules($this->challenged(
            $socket,
            self::A2S_RULES_REQUEST,
            A2SInfoParser::RESPONSE_RULES,
        ));
    }

    /**
     * PLAYER and RULES: ask with an empty challenge, echo the one that comes back (some servers re-issue it).
     *
     * @throws QueryFailure
     */
    private function challenged(UdpSocket $socket, string $request, int $expect): string
    {
        $challenge = self::NO_CHALLENGE;

        for ($attempt = 0; $attempt < 3; $attempt++) {
            [$type, $payload] = $this->exchange($socket, $request . $challenge, [$expect]);

            if ($type === $expect) {
                return $payload;
            }

            if ($type !== A2SInfoParser::RESPONSE_CHALLENGE || strlen($payload) < 4) {
                break;
            }

            $challenge = substr($payload, 0, 4);
        }

        throw new QueryFailure(QueryResult::ERROR_WRONG_PROTOCOL);
    }

    /**
     * One request → one whole answer, split fragments joined. Datagrams of other types are skipped: GoldSrc
     * follows its 0x6D answer with a 0x49 one, which can land on the next socket when the port is reused.
     *
     * @param list<int> $expect answer types besides a challenge and a print
     * @return array{0: ?int, 1: string}
     * @throws QueryFailure
     */
    private function exchange(UdpSocket $socket, string $request, array $expect): array
    {
        $accept = [...$expect, A2SInfoParser::RESPONSE_CHALLENGE, A2SInfoParser::RESPONSE_PRINT];
        $packet = $socket->request(
            $request,
            fn(string $p): bool => (
                str_starts_with($p, ValveSocketTransport::HEADER_SPLIT)
                || in_array($this->parser->parsePacket($p)[0], $accept, true)
            ),
        );

        if (str_starts_with($packet, ValveSocketTransport::HEADER_SPLIT)) {
            $fragments = [$packet];
            $deadline = microtime(true) + 2;

            while (( $whole = ValveSocketTransport::assemble($fragments) ) === null && count($fragments) < 64) {
                $next = $socket->read($deadline);
                if ($next === null) {
                    throw new QueryFailure(QueryResult::ERROR_NO_ANSWER, 'split answer incomplete');
                }
                $fragments[] = $next;
            }

            $packet = $whole ?? '';
        }

        return $this->parser->parsePacket($packet);
    }

    /**
     * A failed PLAYER/RULES query keeps the INFO answer: the list is extra.
     *
     * @template T
     * @param callable(UdpSocket): T $read
     * @return ?T
     */
    private function optional(string $ip, int $port, int $timeout, callable $read): mixed
    {
        try {
            return $read(UdpSocket::open($ip, $port, $timeout));
        } catch (QueryFailure) {
            return null;
        }
    }

    /** @return resource|false */
    private function openNonBlocking(string $addr, int $timeout)
    {
        $socket = @stream_socket_client($addr, $errno, $errstr, $timeout);
        if ($socket !== false) {
            stream_set_blocking($socket, false);
        }

        return $socket;
    }
}
