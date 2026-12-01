<?php

declare(strict_types = 1);

namespace Flute\Core\Servers;

use Flute\Core\Database\Entities\Server;
use Flute\Core\Localization\LocaleText;

/**
 * Addresses a player may connect through, primary first; the browser picks one, so cached pages stay correct.
 * Status query, RCON and GameLink always use the primary address.
 */
final class ConnectAddresses
{
    public const ADDRESS_PATTERN = '~^[A-Za-z0-9.\-]+:\d{1,5}$~';

    public const COUNTRIES_PATTERN = '~^\s*[A-Za-z]{2}(\s*,\s*[A-Za-z]{2})*\s*$~';

    public const CHECK_PATTERN = '~^https?://[^\s<>"\']+$~i';

    /**
     * @return list<array{address: string, label: string, countries: list<string>, check: string, primary: bool}>
     */
    public static function of(Server $server): array
    {
        $primary = $server->getConnectionString();
        $check = $server->getSetting('check_url');
        $out = [self::row($primary, '', [], is_string($check) ? $check : '', true)];
        $seen = [strtolower($primary) => true];

        foreach ($server->proxies ?? [] as $row) {
            if (!is_array($row)) {
                continue;
            }
            $address = is_scalar($row['address'] ?? null) ? trim((string) $row['address']) : '';
            if (preg_match(self::ADDRESS_PATTERN, $address) !== 1 || isset($seen[strtolower($address)])) {
                continue;
            }
            $seen[strtolower($address)] = true;
            $out[] = self::row(
                $address,
                self::label($row['label'] ?? ''),
                self::countries($row['countries'] ?? ''),
                is_scalar($row['check'] ?? null) ? (string) $row['check'] : '',
                false,
            );
        }

        return $out;
    }

    /** `steam://connect/<address>` for a Steam game (numeric app id), else null. */
    public static function connectUrl(string $mod, string $address): ?string
    {
        return ctype_digit($mod) ? self::steamLink($address) : null;
    }

    public static function steamLink(string $address): ?string
    {
        return preg_match('~^[A-Za-z0-9.\-]+(?::\d{1,5})?$~', $address) === 1 ? 'steam://connect/' . $address : null;
    }

    /**
     * Plain data for <x-server-connect> and the Studio/API, so it survives a cache.
     *
     * @return array{id: int, steam: bool, addresses: list<array{address: string, label: string, countries: list<string>, check: string, primary: bool}>}
     */
    public static function payload(Server $server): array
    {
        return [
            'id' => (int) $server->id,
            'steam' => ctype_digit((string) $server->mod),
            'addresses' => self::of($server),
        ];
    }

    /**
     * How long the browser keeps a pick and waits for a check (settings «Connecting to servers»).
     *
     * @return array{auto_hours: int, own_days: int, check_ms: int}
     */
    public static function timing(): array
    {
        $read = static function (string $key, int $default, int $min, int $max): int {
            $value = function_exists('config') ? config('servers.' . $key) : null;

            return is_numeric($value) ? max($min, min($max, (int) $value)) : $default;
        };

        return [
            'auto_hours' => $read('connect_auto_hours', 12, 1, 720),
            'own_days' => $read('connect_own_days', 30, 1, 365),
            'check_ms' => $read('connect_check_ms', 2500, 500, 10000),
        ];
    }

    /** @return list<string> upper-case ISO codes from "ru, kz" */
    public static function countries(mixed $raw): array
    {
        $text = is_scalar($raw) ? (string) $raw : '';
        if (preg_match(self::COUNTRIES_PATTERN, $text) !== 1) {
            return [];
        }

        return array_values(array_unique(array_map(
            static fn(string $code): string => strtoupper(trim($code)),
            explode(',', $text),
        )));
    }

    /** A translatable cell: a plain string on a one-language site, a locale map otherwise. */
    private static function label(mixed $cell): string
    {
        return is_string($cell) ? $cell : LocaleText::pick(LocaleText::toMap($cell));
    }

    /**
     * @param list<string> $countries
     * @return array{address: string, label: string, countries: list<string>, check: string, primary: bool}
     */
    private static function row(string $address, string $label, array $countries, string $check, bool $primary): array
    {
        return [
            'address' => $address,
            'label' => trim($label),
            'countries' => $countries,
            'check' => preg_match(self::CHECK_PATTERN, trim($check)) === 1 ? trim($check) : '',
            'primary' => $primary,
        ];
    }
}
