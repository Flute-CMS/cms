<?php

declare(strict_types = 1);

namespace Flute\Core\ServerQuery\Drivers\Valve;

use Flute\Core\ServerQuery\Support\ByteReader;

final class A2SInfoParser
{
    public const RESPONSE_INFO_SOURCE = 0x49;

    public const RESPONSE_INFO_GOLDSRC = 0x6D;

    public const RESPONSE_PLAYER = 0x44;

    public const RESPONSE_CHALLENGE = 0x41;

    public const RESPONSE_RULES = 0x45;

    /** A2A_PRINT: GoldSrc answers a banned or flooding address with text instead of data. */
    public const RESPONSE_PRINT = 0x6C;

    private const APP_THE_SHIP = 2400;

    private const HEADER_SINGLE = "\xFF\xFF\xFF\xFF";

    private const EDF_GAME_PORT = 0x80;

    private const EDF_STEAM_ID = 0x10;

    private const EDF_SOURCE_TV = 0x40;

    private const EDF_KEYWORDS = 0x20;

    private const EDF_GAME_ID = 0x01;

    /**
     * @return array{0: int|null, 1: string}
     */
    public function parsePacket(string $raw): array
    {
        if (strlen($raw) < 5) {
            return [null, ''];
        }

        if (str_starts_with($raw, self::HEADER_SINGLE)) {
            return [ord($raw[4]), substr($raw, 5)];
        }

        return [ord($raw[0]), substr($raw, 1)];
    }

    /** @return ?array<string, mixed> */
    public function parseInfoByType(int $type, string $payload): ?array
    {
        return match ($type) {
            self::RESPONSE_INFO_SOURCE => $this->parseSourceInfo($payload),
            self::RESPONSE_INFO_GOLDSRC => $this->parseGoldSrcInfo($payload),
            default => null,
        };
    }

    /** @return ?array<string, mixed> */
    public function parseSourceInfo(string $data): ?array
    {
        if ($data === '') {
            return null;
        }

        $reader = new ByteReader($data);
        $info = [
            'protocol' => $reader->uint8(),
            'hostname' => $reader->cstring(),
            'map' => $reader->cstring(),
            'folder' => $reader->cstring(),
            'description' => $reader->cstring(),
        ];

        if ($reader->remaining() < 2) {
            return $info;
        }

        $info['app_id'] = $reader->uint16le();
        $info['players'] = $reader->uint8();
        $info['max_players'] = $reader->uint8();
        $info['bots'] = $reader->uint8();

        if ($reader->remaining() >= 2) {
            $info['server_type'] = chr($reader->uint8());
            $info['platform'] = chr($reader->uint8());
        }

        if (!$reader->done()) {
            $info['password'] = $reader->uint8();
        }

        if (!$reader->done()) {
            $info['vac'] = $reader->uint8();
        }

        if ($info['app_id'] === self::APP_THE_SHIP && $reader->remaining() >= 3) {
            $info['ship_mode'] = $reader->uint8();
            $info['ship_witnesses'] = $reader->uint8();
            $info['ship_duration'] = $reader->uint8();
        }

        if (!$reader->done()) {
            $info['version'] = $reader->cstring();
        }

        if (!$reader->done()) {
            $info = array_merge($info, $this->extraData($reader));
        }

        return $info;
    }

    /** @return ?array<string, mixed> */
    public function parseGoldSrcInfo(string $data): ?array
    {
        if ($data === '') {
            return null;
        }

        $reader = new ByteReader($data);
        $info = [
            'address' => $reader->cstring(),
            'hostname' => $reader->cstring(),
            'map' => $reader->cstring(),
            'folder' => $reader->cstring(),
            'description' => $reader->cstring(),
        ];

        if ($reader->remaining() < 7) {
            return $info;
        }

        $info['players'] = $reader->uint8();
        $info['max_players'] = $reader->uint8();
        $info['protocol'] = $reader->uint8();
        $info['server_type'] = chr($reader->uint8());
        $info['platform'] = chr($reader->uint8());
        $info['password'] = $reader->uint8();
        $isMod = $reader->uint8();

        if ($isMod === 1 && !$reader->done()) {
            $info['mod_url'] = $reader->cstring();
            $info['mod_download'] = $reader->cstring();
            $reader->skip(1);
            $info['mod_version'] = $reader->uint32le();
            $info['mod_size'] = $reader->uint32le();
            $info['mod_multiplayer_only'] = $reader->uint8();
            $info['mod_custom_dll'] = $reader->uint8();
        }

        if (!$reader->done()) {
            $info['vac'] = $reader->uint8();
        }

        if (!$reader->done()) {
            $info['bots'] = $reader->uint8();
        }

        return $info;
    }

    /**
     * @return list<array{name: string, score: int, time: float}>
     */
    public function parsePlayerList(string $data): array
    {
        $reader = new ByteReader($data);
        $count = $reader->uint8();
        $players = [];

        for ($i = 0; $i < $count && !$reader->done(); $i++) {
            $reader->skip(1);
            $name = $reader->cstring();

            if ($reader->remaining() < 8) {
                break;
            }

            $players[] = ['name' => $name, 'score' => $reader->int32le(), 'time' => $reader->float32le()];
        }

        return $players;
    }

    /**
     * A2S_RULES payload (after the 0x45 byte): count, then name/value C-string pairs.
     *
     * @return array<string, string>
     */
    public function parseRules(string $data): array
    {
        $reader = new ByteReader($data);
        $count = $reader->uint16le();
        $rules = [];

        for ($i = 0; $i < $count && !$reader->done(); $i++) {
            $name = $reader->cstring();
            $rules[$name] = $reader->cstring();
        }

        return $rules;
    }

    /** @return array<string, mixed> */
    private function extraData(ByteReader $reader): array
    {
        $edf = $reader->uint8();
        $extra = [];

        if ($edf & self::EDF_GAME_PORT) {
            $extra['game_port'] = $reader->uint16le();
        }

        if ($edf & self::EDF_STEAM_ID) {
            $extra['steam_id'] = $reader->uint64le();
        }

        if ($edf & self::EDF_SOURCE_TV) {
            $extra['stv_port'] = $reader->uint16le();
            $extra['stv_name'] = $reader->cstring();
        }

        if ($edf & self::EDF_KEYWORDS) {
            $extra['keywords'] = $reader->cstring();
        }

        if ($edf & self::EDF_GAME_ID && $reader->remaining() >= 8) {
            $gameId = $reader->bytes(8);
            $extra['game_id'] = ( new ByteReader($gameId) )->uint64le();

            // The 16-bit field truncates app ids above 65535 (Rust is 252490); the game id's low 24 bits hold it whole.
            $fullAppId = ( new ByteReader($gameId) )->uint32le() & 0xFFFFFF;
            if ($fullAppId > 0) {
                $extra['app_id'] = $fullAppId;
            }
        }

        return $extra;
    }
}
