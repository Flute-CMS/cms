<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Integrations;

/**
 * SwiftlyS2 keeps named connections in configs/database.jsonc; a plugin names the one it uses in configs/plugins/<plugin>/config.json(c).
 */
final class SwiftlyDatabases
{
    /**
     * @param list<string> $plugins plugin folders under swiftlys2/plugins
     * @return array<string, array{host: string, port: int, database: string, user: string, password: string, guessed: bool}> plugin folder => its MySQL connection
     */
    public static function byPlugin(ServerFiles $files, string $root, array $plugins): array
    {
        $base = $root . '/swiftlys2/configs';
        $config = self::decode($files->read($base . '/database.jsonc'));
        $connections = is_array($config['connections'] ?? null) ? $config['connections'] : [];
        $default = is_string($config['default_connection'] ?? null) && $config['default_connection'] !== ''
            ? $config['default_connection']
            : (string) ( array_key_first($connections) ?? '' );

        $out = [];
        foreach ($plugins as $plugin) {
            $own = self::decode($files->read(
                $base . '/plugins/' . $plugin . '/config.jsonc',
            )) ?? self::decode($files->read($base . '/plugins/' . $plugin . '/config.json'));
            $name = $own !== null ? self::connectionName($own) : null;
            // A plugin that names no connection in its config asks for one by a name built into it: often its
            // folder in lower case, otherwise one that is not here, and SwiftlyS2 then gives it the default. That
            // default is only a guess, since a plugin without any database gets it as well.
            $named = $name ?? strtolower($plugin);
            $connection = self::parse($connections[$named] ?? $connections[$default] ?? null);
            if ($connection !== null) {
                $out[$plugin] = $connection + ['guessed' => $name === null && !isset($connections[$named])];
            }
        }

        return $out;
    }

    /** @return array{host: string, port: int, database: string, user: string, password: string}|null */
    public static function parse(mixed $connection): ?array
    {
        if (is_array($connection)) {
            $driver = strtolower((string) ( $connection['driver'] ?? 'mysql' ));

            return (
                in_array($driver, ['mysql', 'mariadb'], true)
                    ? [
                        'host' => (string) ( $connection['host'] ?? 'localhost' ),
                        'port' => (int) ( $connection['port'] ?? 0 ),
                        'database' => (string) ( $connection['database'] ?? '' ),
                        'user' => (string) ( $connection['user'] ?? '' ),
                        'password' => (string) ( $connection['pass'] ?? '' ),
                    ]
                    : null
            );
        }

        // mysql://user:pass@host:port/database; the password may hold "@", the host part never does.
        if (!is_string($connection) || preg_match('~^(mysql|mariadb)://(.*)$~i', $connection, $m) !== 1) {
            return null;
        }

        $at = strrpos($m[2], '@');
        $credentials = $at === false ? '' : substr($m[2], 0, $at);
        $address = $at === false ? $m[2] : substr($m[2], $at + 1);
        [$user, $password] = array_pad(explode(':', $credentials, 2), 2, '');
        [$hostPort, $database] = array_pad(explode('/', $address, 2), 2, '');
        $colon = strrpos($hostPort, ':');

        return [
            'host' => $colon === false ? $hostPort : substr($hostPort, 0, $colon),
            'port' => $colon === false ? 0 : (int) substr($hostPort, $colon + 1),
            'database' => $database,
            'user' => $user,
            'password' => $password,
        ];
    }

    /** First string under a key named "connection" or ending so ("DatabaseConnection"), at any depth: plugins nest it differently. */
    private static function connectionName(array $config): ?string
    {
        foreach ($config as $key => $value) {
            if (
                is_string($key)
                && str_ends_with(strtolower($key), 'connection')
                && is_string($value)
                && $value !== ''
            ) {
                return $value;
            }
            if (is_array($value) && ( $found = self::connectionName($value) ) !== null) {
                return $found;
            }
        }

        return null;
    }

    /** JSON with // and block comments and trailing commas, as .NET's configuration reader takes it. */
    private static function decode(?string $raw): ?array
    {
        if ($raw === null) {
            return null;
        }

        $json = preg_replace('~("(?:[^"\\\\]|\\\\.)*")|//[^\r\n]*|/\*.*?\*/|,(?=\s*[}\]])~s', '$1', $raw);
        $data = is_string($json) ? json_decode($json, true) : null;

        return is_array($data) ? $data : null;
    }
}
