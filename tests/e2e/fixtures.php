<?php

// CLI fixtures for flow specs: php fixtures.php <command> [args...] — prints JSON.
//   user <login> <password>          creates a verified account
//   reset-token <login>              a raw reset token minted by the service the reset form uses
//   config <key> [json-value]        reads a setting; with a value saves it and prints the previous one
//   sql <query> [param...]           rows of a read query

error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);
use Flute\Core\Database\Entities\User;

define('FLUTE_START', microtime(true));
define('BASE_PATH', dirname(__DIR__, 2) . DIRECTORY_SEPARATOR);
define('FLUTE_IONCUBE_AVAILABLE', false);
define('FLUTE_WORKER', false);
require dirname(__DIR__, 2) . '/vendor/autoload.php';

try {
    $app = require dirname(__DIR__, 2) . '/bootstrap/app.php';
    $args = array_slice($argv, 1);
    $command = array_shift($args);

    $out = match ($command) {
        'user' => ( static function (string $login, string $password): array {
            $user = new User();
            $user->login = $login;
            $user->email = $login . '@example.com';
            $user->name = 'E2E ' . $login;
            $user->uri = $login;
            $user->verified = true;
            $user->approved = true;
            $user->setPassword($password);
            $user->save();

            return ['id' => $user->id];
        } )(...$args),
        'reset-token' => ['token' => auth()->resetPassword($args[0])->rawToken],
        'config' => ( static function (string $key, ?string $value = null): array {
            $previous = config($key);
            if ($value !== null) {
                config()->set($key, json_decode($value, true, flags: JSON_THROW_ON_ERROR));
                config()->saveOne(explode('.', $key)[0]);
            }

            return ['value' => $previous];
        } )(...$args),
        'sql' => ( static function (string $query, string ...$params): array {
            if ($query === '') {
                throw new InvalidArgumentException('empty query');
            }

            return dbal()->database('default')->query($query, $params)->fetchAll();
        } )(...$args),
        default => throw new InvalidArgumentException('unknown command: ' . $command),
    };

    echo json_encode($out, JSON_THROW_ON_ERROR) . "\n";
} catch (\Throwable $e) {
    fwrite(STDERR, 'FAIL: ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine() . "\n");
    exit(1);
}
