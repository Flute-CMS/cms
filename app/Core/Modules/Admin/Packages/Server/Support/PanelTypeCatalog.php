<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Support;

use Flute\Admin\Packages\Server\Services\CshostClient;
use Flute\Admin\Packages\Server\Services\MyArenaClient;
use Flute\Admin\Packages\Server\Services\NitradoClient;
use Flute\Core\Database\Entities\PanelConnection;

final class PanelTypeCatalog
{
    /** URL + Application/Client API key (Pterodactyl, Pelican). */
    public const KIND_PANEL = 'panel';

    /** URL + single access token (GameAP). */
    public const KIND_URL_TOKEN = 'url_token';

    /** URL + API username + API key (Multicraft). */
    public const KIND_URL_USER_KEY = 'url_user_key';

    /** A single token, fixed base URL (MyArena, CSHOST, Nitrado). */
    public const KIND_TOKEN = 'token';

    /** @return list<PanelType> */
    public static function all(): array
    {
        return [
            new PanelType(
                PanelConnection::TYPE_PTERODACTYL,
                'Pterodactyl',
                'admin-server::logos.logo-pterodactyl',
                self::KIND_PANEL,
                null,
                'admin-server.import.pterodactyl.desc',
            ),
            new PanelType(
                PanelConnection::TYPE_PELICAN,
                'Pelican',
                'admin-server::logos.logo-pelican',
                self::KIND_PANEL,
                null,
                'admin-server.import.pelican.desc',
            ),
            new PanelType(
                PanelConnection::TYPE_GAMEAP,
                'GameAP',
                'admin-server::logos.logo-gameap',
                self::KIND_URL_TOKEN,
                null,
                'admin-server.import.gameap.desc',
            ),
            new PanelType(
                PanelConnection::TYPE_MULTICRAFT,
                'Multicraft',
                'admin-server::logos.logo-multicraft',
                self::KIND_URL_USER_KEY,
                null,
                'admin-server.import.multicraft.desc',
            ),
            new PanelType(
                PanelConnection::TYPE_PUFFERPANEL,
                'PufferPanel',
                'admin-server::logos.logo-pufferpanel',
                self::KIND_URL_USER_KEY,
                null,
                'admin-server.import.pufferpanel.desc',
                'admin-server.pufferpanel.fields.client_id.label',
                'admin-server.pufferpanel.fields.client_id.help',
                'admin-server.pufferpanel.fields.client_secret.label',
                'admin-server.pufferpanel.fields.client_secret.help',
            ),
            new PanelType(
                PanelConnection::TYPE_AMP,
                'AMP',
                'admin-server::logos.logo-amp',
                self::KIND_URL_USER_KEY,
                null,
                'admin-server.import.amp.desc',
                'admin-server.amp.fields.username.label',
                'admin-server.amp.fields.username.help',
                'admin-server.amp.fields.password.label',
                'admin-server.amp.fields.password.help',
            ),
            new PanelType(
                PanelConnection::TYPE_MCSMANAGER,
                'MCSManager',
                'admin-server::logos.logo-mcsmanager',
                self::KIND_URL_TOKEN,
                null,
                'admin-server.import.mcsmanager.desc',
            ),
            new PanelType(
                PanelConnection::TYPE_NITRADO,
                'Nitrado',
                'admin-server::logos.logo-nitrado',
                self::KIND_TOKEN,
                NitradoClient::BASE_URL,
                'admin-server.import.nitrado.desc',
            ),
            new PanelType(
                PanelConnection::TYPE_MYARENA,
                'MyArena',
                'admin-server::logos.logo-myarena',
                self::KIND_TOKEN,
                MyArenaClient::BASE_URL,
                'admin-server.import.myarena.desc',
            ),
            new PanelType(
                PanelConnection::TYPE_CSHOST,
                'CSHOST',
                'admin-server::logos.logo-cshost',
                self::KIND_TOKEN,
                CshostClient::BASE_URL,
                'admin-server.import.cshost.desc',
            ),
        ];
    }

    /**
     * One "connect this panel" choice per type, opening the import wizard on its connect step.
     *
     * @return list<array{href: string, logoView: string, title: string, desc: string}>
     */
    public static function choices(): array
    {
        return array_map(static fn(PanelType $type): array => [
            'href' => (string) url('/admin/servers/import?step=panel&panel=' . $type->key),
            'logoView' => $type->logoView,
            'title' => $type->label,
            'desc' => $type->descKey,
        ], self::all());
    }

    public static function get(string $key): ?PanelType
    {
        foreach (self::all() as $type) {
            if ($type->key === $key) {
                return $type;
            }
        }

        return null;
    }

    public static function logoView(string $key): string
    {
        return self::get($key)->logoView ?? 'admin-server::logos.logo-pterodactyl';
    }
}
