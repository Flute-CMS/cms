<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Support;

use Flute\Admin\Packages\Server\Surfaces\ServerFormBuilder;
use Flute\Admin\UI\Form\Fields\Repeater;
use Flute\Admin\UI\Settings\SettingsPersister;
use Flute\Core\Database\Entities\Server;
use Flute\Core\ServerQuery\GameCatalog;
use Flute\Core\Servers\ConnectAddresses;

final class ServerSaver
{
    private const SECRET_SETTINGS = [GameCatalog::TOKEN_SETTING, 'scpsl_api_key', 'scpsl_ftp_pass'];

    /**
     * @param array<string, mixed> $input
     * @return array<string, string> field => error message (empty when persisted)
     */
    public function save(Server $server, array $input): array
    {
        if (isset($server->id)) {
            $server = Server::findByPK($server->id) ?? $server;
        }

        $errors = [];

        $name = trim((string) ( $input['name'] ?? '' ));
        $ip = trim((string) ( $input['ip'] ?? '' ));
        $portRaw = $input['port'] ?? '';
        $mod = trim((string) ( $input['mod'] ?? '' ));

        if ($name === '') {
            $errors['name'] = __('validator.required');
        }

        if ($ip === '') {
            $errors['ip'] = __('admin-server.messages.invalid_ip');
        } elseif (str_contains($ip, ':')) {
            $errors['ip'] = __('admin-server.messages.invalid_ip');
        }

        $port = filter_var($portRaw, FILTER_VALIDATE_INT);
        if ($port === false || $port < 1 || $port > 65535) {
            $errors['port'] = __('admin-server.fields.port.help');
        }

        if ($mod === '') {
            $errors['mod'] = __('validator.required');
        }

        // Only a form that draws the list carries it: the add wizard and the API leave it alone.
        $proxies = null;
        if (array_key_exists('proxies', $input) || array_key_exists('proxies__present', $input)) {
            [$proxies, $refused] = Repeater::parse($input['proxies'] ?? [], ServerFormBuilder::proxyProps());
            if ($refused !== null) {
                $errors['proxies'] = $refused;
            }
        }

        $check = trim(is_scalar($input['settings__check_url'] ?? null) ? (string) $input['settings__check_url'] : '');
        if ($check !== '' && preg_match(ConnectAddresses::CHECK_PATTERN, $check) !== 1) {
            $errors['settings__check_url'] = __('admin-server.fields.check_url.invalid');
        }

        if ($errors !== []) {
            return $errors;
        }

        if ($proxies !== null) {
            $server->proxies = $proxies === [] ? null : $proxies;
        }

        $server->name = $name;
        $server->ip = $ip;
        $server->port = (int) $port;
        $server->mod = $mod;

        $displayIp = trim((string) ( $input['display_ip'] ?? '' ));
        $server->display_ip = $displayIp === '' ? null : $displayIp;

        $rcon = trim((string) ( $input['rcon'] ?? '' ));
        if ($rcon !== '') {
            $server->rcon = $rcon;
        } elseif (self::cleared($input, 'rcon')) {
            $server->rcon = null;
        }

        $server->enabled = filter_var($input['enabled'] ?? false, FILTER_VALIDATE_BOOLEAN);

        // Game-specific options are optional form sections: only touch what
        // the payload actually carries, so a form without them keeps the values.
        if (array_key_exists('ranks_premier', $input)) {
            $server->ranks_premier = filter_var($input['ranks_premier'], FILTER_VALIDATE_BOOLEAN);
        }
        foreach (['ranks' => 'default', 'ranks_format' => 'webp'] as $key => $default) {
            if (array_key_exists($key, $input) && is_scalar($input[$key])) {
                $value = trim((string) $input[$key]);
                $server->{$key} = $value !== '' ? $value : $default;
            }
        }

        $settings = $server->getSettings();
        foreach ($input as $key => $value) {
            if (
                is_string($key)
                && str_starts_with($key, 'settings__')
                && !str_ends_with($key, SettingsPersister::CLEAR_SUFFIX)
                && is_scalar($value)
            ) {
                // Secrets are never echoed back into the form: an empty field keeps the saved one unless cleared.
                if (
                    in_array(substr($key, 10), self::SECRET_SETTINGS, true)
                    && trim((string) $value) === ''
                    && !self::cleared($input, $key)
                ) {
                    continue;
                }
                $settings[substr($key, 10)] = trim((string) $value);
            }
        }
        $server->setSettings(array_filter($settings, static fn($v): bool => $v !== '' && $v !== null));

        $server->saveOrFail(false);

        return [];
    }

    /** @param array<string, mixed> $input */
    private static function cleared(array $input, string $field): bool
    {
        $flag = $input[$field . SettingsPersister::CLEAR_SUFFIX] ?? null;

        return is_scalar($flag) && filter_var($flag, FILTER_VALIDATE_BOOLEAN);
    }
}
