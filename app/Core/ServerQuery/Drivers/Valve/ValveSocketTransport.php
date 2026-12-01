<?php

declare(strict_types = 1);

namespace Flute\Core\ServerQuery\Drivers\Valve;

use Flute\Core\ServerQuery\Transport\Gather;

final class ValveSocketTransport
{
    private const A2S_INFO_REQUEST = "\xFF\xFF\xFF\xFF\x54Source Engine Query\x00";

    private const A2S_PLAYER_REQUEST = "\xFF\xFF\xFF\xFF\x55";

    public const HEADER_SINGLE = "\xFF\xFF\xFF\xFF";

    public const HEADER_SPLIT = "\xFE\xFF\xFF\xFF";

    /** A decompressed answer larger than this is hostile: real ones are a few KB. */
    private const MAX_ASSEMBLED = 1048576;

    private A2SInfoParser $parser;

    public function __construct(?A2SInfoParser $parser = null)
    {
        $this->parser = $parser ?? new A2SInfoParser();
    }

    /**
     * @param array<array-key, resource> $infoSockets
     * @param array<array-key, resource> $playerSockets
     * @param array<array-key, mixed> $infoResults
     * @param array<array-key, mixed> $playerResults
     */
    public function gatherDual(
        array $infoSockets,
        array $playerSockets,
        int $timeout,
        array &$infoResults,
        array &$playerResults,
    ): void {
        $infoPending = $infoSockets;
        $infoChallenged = [];
        $playerPending = $playerSockets;
        $playerChallenged = [];
        /** @var array<int, list<string>> $fragments keyed by socket id */
        $fragments = [];

        $deadline = microtime(true) + $timeout;

        while (microtime(true) < $deadline) {
            $allWaiting = $infoPending + $infoChallenged + $playerPending + $playerChallenged;

            if (empty($allWaiting)) {
                break;
            }

            [$read] = Gather::wait(array_values($allWaiting), [], $deadline);

            // Nothing ready means time ran out: this deadline, or the window of the gather it runs in.
            if ($read === []) {
                break;
            }

            foreach ($read as $socket) {
                $data = @fread($socket, 65535);

                if ($data === false || $data === '') {
                    continue;
                }

                if (str_starts_with($data, self::HEADER_SPLIT)) {
                    $key = (int) $socket;
                    $fragments[$key][] = $data;
                    // A flooding server must not grow memory for the whole timeout: a real answer is ≤ 255 fragments.
                    if (count($fragments[$key]) > 255 || strlen(implode('', $fragments[$key])) > self::MAX_ASSEMBLED) {
                        unset($fragments[$key]);
                        continue;
                    }
                    $data = self::assemble($fragments[$key]);
                    if ($data === null) {
                        continue;
                    }
                    unset($fragments[$key]);
                }

                [$type, $payload] = $this->parser->parsePacket($data);

                $id = array_search($socket, $infoPending, true);

                if ($id !== false) {
                    if ($type === A2SInfoParser::RESPONSE_CHALLENGE && strlen($payload) >= 4) {
                        @fwrite($socket, self::A2S_INFO_REQUEST . substr($payload, 0, 4));
                        unset($infoPending[$id]);
                        $infoChallenged[$id] = $socket;
                    } else {
                        $infoResults[$id] = $type === null ? null : $this->parser->parseInfoByType($type, $payload);
                        unset($infoPending[$id]);
                    }

                    continue;
                }

                $id = array_search($socket, $infoChallenged, true);

                if ($id !== false) {
                    $infoResults[$id] = $type === null ? null : $this->parser->parseInfoByType($type, $payload);
                    unset($infoChallenged[$id]);

                    continue;
                }

                $id = array_search($socket, $playerPending, true);

                if ($id !== false) {
                    if ($type === A2SInfoParser::RESPONSE_CHALLENGE && strlen($payload) >= 4) {
                        @fwrite($socket, self::A2S_PLAYER_REQUEST . substr($payload, 0, 4));
                        unset($playerPending[$id]);
                        $playerChallenged[$id] = $socket;
                    } elseif ($type === A2SInfoParser::RESPONSE_PLAYER) {
                        $playerResults[$id] = $this->parser->parsePlayerList($payload);
                        unset($playerPending[$id]);
                    }
                    // Anything else (a late INFO, an answer to the legacy query) leaves the list awaited.

                    continue;
                }

                $id = array_search($socket, $playerChallenged, true);

                if ($id !== false) {
                    if ($type === A2SInfoParser::RESPONSE_PLAYER) {
                        $playerResults[$id] = $this->parser->parsePlayerList($payload);
                    }

                    unset($playerChallenged[$id]);
                }
            }
        }
    }

    /**
     * GoldSrc packs `number << 4 | total` into byte 8 and starts the body at 9; Source has total and number
     * in bytes 8–9, then (except 2006-era engines) a 2-byte size, and a bzip2 answer — flagged by the top bit
     * of the id — carries the decompressed size and CRC32 in fragment 0 only.
     *
     * @param list<string> $fragments in arrival order
     * @return ?string null while fragments are missing or when they do not add up
     */
    public static function assemble(array $fragments): ?string
    {
        $fragments = array_values(array_filter(
            $fragments,
            static fn(string $f): bool => strlen($f) > 9 && str_starts_with($f, self::HEADER_SPLIT),
        ));
        if ($fragments === []) {
            return null;
        }

        $goldSrc = self::isGoldSrc($fragments);
        $id = substr($fragments[0], 4, 4);
        $compressed = !$goldSrc && ( ord($id[3]) & 0x80 ) !== 0;
        $sizeField = $goldSrc ? false : self::hasSizeField($fragments);
        $parts = [];
        $total = 0;
        $crc = null;

        foreach ($fragments as $fragment) {
            if (substr($fragment, 4, 4) !== $id) {
                continue;
            }

            if ($goldSrc) {
                $byte = ord($fragment[8]);
                $total = $byte & 0x0F;
                $number = $byte >> 4;
                $body = substr($fragment, 9);
            } else {
                $total = ord($fragment[8]);
                $number = ord($fragment[9]);
                $start = $sizeField ? 12 : 10;
                if ($compressed && $number === 0) {
                    $crc = unpack('V', substr($fragment, $start + 4, 4))[1] ?? null;
                    $start += 8;
                }
                $body = substr($fragment, $start);
            }

            $parts[$number] = $body;
        }

        if ($total < 1 || count($parts) < $total) {
            return null;
        }

        ksort($parts);
        if (array_keys($parts) !== range(0, $total - 1)) {
            return null;
        }

        $data = implode('', $parts);

        if ($compressed) {
            $data = self::bunzip($data);
            if ($data === null || $crc !== null && crc32($data) !== $crc) {
                return null;
            }
        }

        return str_starts_with($data, self::HEADER_SINGLE) ? $data : null;
    }

    /**
     * Decompresses in small writes and stops past the cap: a read filter inflates a whole bzip2 bomb before
     * any length check (242 bytes → 300 MB).
     * ponytail: one bzip2 block still inflates at once, ≤ ~46 MB transient; a streaming decoder if that matters.
     */
    private static function bunzip(string $data): ?string
    {
        $stream = fopen('php://temp/maxmemory:' . ( self::MAX_ASSEMBLED + 1 ), 'w+b');
        if ($stream === false) {
            return null;
        }
        if (@stream_filter_append($stream, 'bzip2.decompress', STREAM_FILTER_WRITE) === false) {
            fclose($stream);

            return null;
        }
        foreach (str_split($data, 16) as $piece) {
            if (@fwrite($stream, $piece) === false || ( fstat($stream)['size'] ?? 0 ) > self::MAX_ASSEMBLED) {
                fclose($stream);

                return null;
            }
        }
        rewind($stream);
        $out = stream_get_contents($stream);
        fclose($stream);

        return is_string($out) && $out !== '' ? $out : null;
    }

    /** Fragment 0's body starts with the single-packet header: at offset 9 for GoldSrc, 10/12/20 for Source. */
    private static function isGoldSrc(array $fragments): bool
    {
        foreach ($fragments as $fragment) {
            if (substr($fragment, 9, 4) === self::HEADER_SINGLE) {
                return true;
            }
            if (in_array(self::HEADER_SINGLE, [substr($fragment, 10, 4), substr($fragment, 12, 4)], true)) {
                return false;
            }
        }

        // No fragment 0 recognised yet (or compressed): Source keeps number < total in bytes 8–9.
        return ord($fragments[0][9]) >= ord($fragments[0][8]);
    }

    /** 2006-era Source engines omit the size field: there fragment 0's body begins right at offset 10. */
    private static function hasSizeField(array $fragments): bool
    {
        foreach ($fragments as $fragment) {
            if (ord($fragment[9]) === 0 && substr($fragment, 10, 4) === self::HEADER_SINGLE) {
                return false;
            }
        }

        return true;
    }
}
