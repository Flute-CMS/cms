<?php

declare(strict_types = 1);

namespace Flute\Core\Players;

final class SteamId
{
    private const BASE = 76561197960265728;

    private const MAX_ACCOUNT_ID = 0xFFFFFFFF;

    public static function toSteam64(string $raw): ?string
    {
        $raw = trim($raw);

        if (preg_match('/^7656(?:119|120)\d{10}$/', $raw)) {
            return $raw;
        }

        if (preg_match('/^STEAM_[0-5]:([01]):(\d{1,10})$/i', $raw, $m)) {
            return self::fromAccountId(( (int) $m[2] * 2 ) + (int) $m[1]);
        }

        if (preg_match('/^\[?U:1:(\d{1,10})\]?$/i', $raw, $m)) {
            return self::fromAccountId((int) $m[1]);
        }

        return null;
    }

    public static function toSteam2(string $steam64): ?string
    {
        $accountId = self::accountId($steam64);

        if ($accountId === null) {
            return null;
        }

        return sprintf('STEAM_1:%d:%d', $accountId % 2, intdiv($accountId, 2));
    }

    public static function accountId(string $steam64): ?int
    {
        if (!preg_match('/^7656(?:119|120)\d{10}$/', $steam64)) {
            return null;
        }

        $accountId = (int) $steam64 - self::BASE;

        return $accountId >= 0 && $accountId <= self::MAX_ACCOUNT_ID ? $accountId : null;
    }

    private static function fromAccountId(int $accountId): ?string
    {
        return $accountId <= self::MAX_ACCOUNT_ID ? (string) ( self::BASE + $accountId ) : null;
    }
}
