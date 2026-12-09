<?php

declare(strict_types = 1);

namespace Flute\Core\ServerQuery;

/**
 * Keys are stored in `servers.mod`: never rename one. `query` is an offset from the game port (int) or a
 * fixed port (`['port' => N]`); an explicit `query_port` setting always wins. `token` says whether the protocol
 * reads the `query_token` setting (`required` or `optional`); `notes` are hint ids (`admin-server.query_notes.<id>`) for an address that does not answer, `answer_notes` for one that does.
 */
final class GameCatalog
{
    public const VALVE = 'valve';

    public const XASH = 'xash';

    public const MINECRAFT = 'minecraft';

    public const BEDROCK = 'minecraft_bedrock';

    public const GAMESPY1 = 'gamespy1';

    public const GAMESPY2 = 'gamespy2';

    public const GAMESPY3 = 'gamespy3';

    public const ASE = 'ase';

    public const QUAKE3 = 'quake3';

    public const UNREAL2 = 'unreal2';

    public const TEEWORLDS = 'teeworlds';

    public const TERRARIA = 'terraria';

    public const SATISFACTORY = 'satisfactory';

    public const PALWORLD = 'palworld';

    public const FIVEM = 'fivem';

    public const SAMP = 'samp';

    public const SCPSL = 'scpsl';

    /** Status only through the publisher's online service with game-embedded credentials: not queried. */
    public const EOS = 'eos';

    public const TOKEN_SETTING = 'query_token';

    /**
     * @var array<array-key, array{
     *     name: string,
     *     protocol: string,
     *     port: int,
     *     query?: int|array{port: int},
     *     steam?: string,
     *     gamebanana?: int,
     *     rules?: bool,
     *     players?: bool,
     *     token?: 'required'|'optional',
     *     notes?: list<string>,
     *     answer_notes?: list<string>,
     * }>
     */
    private const GAMES = [
        '730' => [
            'name' => 'CS 2 / CS:GO',
            'protocol' => self::VALVE,
            'port' => 27015,
            'answer_notes' => ['cs2_players'],
            'gamebanana' => 18134,
        ],
        '240' => ['name' => 'CS:S', 'protocol' => self::VALVE, 'port' => 27015, 'gamebanana' => 2],
        '10' => ['name' => 'Counter-Strike 1.6', 'protocol' => self::VALVE, 'port' => 27015, 'gamebanana' => 4254],
        '440' => ['name' => 'Team Fortress 2', 'protocol' => self::VALVE, 'port' => 27015, 'gamebanana' => 297],
        '550' => ['name' => 'Left 4 Dead 2', 'protocol' => self::VALVE, 'port' => 27015, 'gamebanana' => 3456],
        '4000' => ['name' => 'Garry\'s Mod', 'protocol' => self::VALVE, 'port' => 27015, 'gamebanana' => 73],
        '252490' => [
            'name' => 'Rust',
            'protocol' => self::VALVE,
            'port' => 28015,
            'query' => 1,
            'notes' => ['rust_query_port'],
        ],
        '221100' => [
            'name' => 'DayZ',
            'protocol' => self::VALVE,
            'port' => 2302,
            'query' => ['port' => 27016],
            'players' => false,
            'notes' => ['steam_query_port'],
        ],
        '107410' => ['name' => 'Arma 3', 'protocol' => self::VALVE, 'port' => 2302, 'query' => 1],
        'arma_reforger' => [
            'name' => 'Arma Reforger',
            'protocol' => self::VALVE,
            'port' => 2001,
            'query' => ['port' => 17777],
            'steam' => '1874880',
            'players' => false,
            'notes' => ['reforger_a2s'],
        ],
        '346110' => [
            'name' => 'ARK: Survival Evolved',
            'protocol' => self::VALVE,
            'port' => 7777,
            'query' => ['port' => 27015],
        ],
        'ark_asa' => [
            'name' => 'ARK: Survival Ascended',
            'protocol' => self::EOS,
            'port' => 7777,
            'steam' => '2399830',
            'notes' => ['eos'],
        ],
        '251570' => ['name' => '7 Days to Die', 'protocol' => self::VALVE, 'port' => 26900],
        '304930' => ['name' => 'Unturned', 'protocol' => self::VALVE, 'port' => 27015, 'query' => 1],
        'valheim' => [
            'name' => 'Valheim',
            'protocol' => self::VALVE,
            'port' => 2456,
            'query' => 1,
            'steam' => '892970',
            'notes' => ['valheim_public'],
        ],
        '108600' => ['name' => 'Project: Zomboid', 'protocol' => self::VALVE, 'port' => 16261],
        'squad' => [
            'name' => 'Squad',
            'protocol' => self::VALVE,
            'port' => 7787,
            'query' => ['port' => 27165],
            'steam' => '393380',
            'rules' => true,
        ],
        '244850' => ['name' => 'Space Engineers', 'protocol' => self::VALVE, 'port' => 27016],
        'conan_exiles' => [
            'name' => 'Conan Exiles',
            'protocol' => self::VALVE,
            'port' => 7777,
            'query' => ['port' => 27015],
            'steam' => '440900',
            'players' => false,
        ],
        'insurgency_sandstorm' => [
            'name' => 'Insurgency: Sandstorm',
            'protocol' => self::VALVE,
            'port' => 27102,
            'query' => ['port' => 27131],
            'steam' => '581320',
            'gamebanana' => 6848,
        ],
        'mordhau' => [
            'name' => 'Mordhau',
            'protocol' => self::VALVE,
            'port' => 7777,
            'query' => ['port' => 27015],
            'steam' => '629760',
        ],
        'vrising' => [
            'name' => 'V Rising',
            'protocol' => self::VALVE,
            'port' => 9876,
            'query' => 1,
            'steam' => '1604030',
        ],
        'enshrouded' => [
            'name' => 'Enshrouded',
            'protocol' => self::VALVE,
            'port' => 15637,
            'steam' => '1203620',
        ],
        'soulmask' => [
            'name' => 'Soulmask',
            'protocol' => self::VALVE,
            'port' => 8777,
            'query' => ['port' => 27015],
            'steam' => '2646460',
            'rules' => true,
        ],
        'sons_of_the_forest' => [
            'name' => 'Sons of the Forest',
            'protocol' => self::VALVE,
            'port' => 8766,
            'query' => ['port' => 27016],
            'steam' => '1326470',
        ],
        'the_front' => [
            'name' => 'The Front',
            'protocol' => self::VALVE,
            'port' => 27015,
            'query' => 15,
            'steam' => '2285150',
            'answer_notes' => ['the_front_name'],
        ],
        'killing_floor_2' => [
            'name' => 'Killing Floor 2',
            'protocol' => self::VALVE,
            'port' => 7777,
            'query' => ['port' => 27015],
            'steam' => '232090',
        ],
        'palworld' => [
            'name' => 'Palworld',
            'protocol' => self::PALWORLD,
            'port' => 8211,
            'query' => ['port' => 8212],
            'steam' => '1623730',
            'token' => 'required',
            'notes' => ['palworld_rest'],
        ],
        'satisfactory' => [
            'name' => 'Satisfactory',
            'protocol' => self::SATISFACTORY,
            'port' => 7777,
            'steam' => '526870',
            'token' => 'optional',
            'notes' => ['satisfactory_api'],
        ],
        'terraria' => [
            'name' => 'Terraria (TShock)',
            'protocol' => self::TERRARIA,
            'port' => 7777,
            'query' => 101,
            'steam' => '105600',
            'token' => 'required',
            'notes' => ['terraria_rest'],
        ],
        'minecraft' => [
            'name' => 'Minecraft',
            'protocol' => self::MINECRAFT,
            'port' => 25565,
            'notes' => ['minecraft_query'],
        ],
        'minecraft_bedrock' => ['name' => 'Minecraft: Bedrock Edition', 'protocol' => self::BEDROCK, 'port' => 19132],
        'gta5' => ['name' => 'GTA 5', 'protocol' => self::FIVEM, 'port' => 30120, 'steam' => '271590'],
        'redm' => ['name' => 'RedM', 'protocol' => self::FIVEM, 'port' => 30120, 'steam' => '1174180'],
        'samp' => ['name' => 'SAMP', 'protocol' => self::SAMP, 'port' => 7777, 'steam' => '12120'],
        'mta' => [
            'name' => 'MTA: San Andreas',
            'protocol' => self::ASE,
            'port' => 22003,
            'query' => 123,
            'steam' => '12120',
            'notes' => ['mta_ase'],
        ],
        'scpsl' => ['name' => 'SCP: Secret Laboratory', 'protocol' => self::SCPSL, 'port' => 7777, 'steam' => '700330'],
        '282440' => ['name' => 'Quake Live', 'protocol' => self::VALVE, 'port' => 27960],
        'cod4' => [
            'name' => 'Call of Duty 4: Modern Warfare',
            'protocol' => self::QUAKE3,
            'port' => 28960,
            'steam' => '7940',
        ],
        'cod2' => ['name' => 'Call of Duty 2', 'protocol' => self::QUAKE3, 'port' => 28960, 'steam' => '2630'],
        'cod' => ['name' => 'Call of Duty', 'protocol' => self::QUAKE3, 'port' => 28960, 'steam' => '2620'],
        'quake3' => ['name' => 'Quake III Arena', 'protocol' => self::QUAKE3, 'port' => 27960, 'steam' => '2200'],
        'urban_terror' => ['name' => 'Urban Terror', 'protocol' => self::QUAKE3, 'port' => 27960],
        'wolfenstein_et' => ['name' => 'Wolfenstein: Enemy Territory', 'protocol' => self::QUAKE3, 'port' => 27960],
        'battlefield2' => [
            'name' => 'Battlefield 2',
            'protocol' => self::GAMESPY3,
            'port' => 16567,
            'query' => ['port' => 29900],
        ],
        'battlefield2142' => [
            'name' => 'Battlefield 2142',
            'protocol' => self::GAMESPY3,
            'port' => 16567,
            'query' => ['port' => 29900],
        ],
        'crysis' => ['name' => 'Crysis', 'protocol' => self::GAMESPY3, 'port' => 64087, 'steam' => '17300'],
        'battlefield1942' => [
            'name' => 'Battlefield 1942',
            'protocol' => self::GAMESPY1,
            'port' => 14567,
            'query' => ['port' => 23000],
        ],
        'ut99' => [
            'name' => 'Unreal Tournament',
            'protocol' => self::GAMESPY1,
            'port' => 7777,
            'query' => 1,
            'steam' => '13240',
        ],
        'halo' => ['name' => 'Halo: Combat Evolved', 'protocol' => self::GAMESPY2, 'port' => 2302],
        'ut2004' => [
            'name' => 'Unreal Tournament 2004',
            'protocol' => self::UNREAL2,
            'port' => 7777,
            'query' => 1,
            'steam' => '13230',
        ],
        'killing_floor' => [
            'name' => 'Killing Floor',
            'protocol' => self::UNREAL2,
            'port' => 7707,
            'query' => 1,
            'steam' => '1250',
            'gamebanana' => 3370,
        ],
        'teeworlds' => ['name' => 'Teeworlds', 'protocol' => self::TEEWORLDS, 'port' => 8303, 'steam' => '380840'],
        'ddnet' => ['name' => 'DDraceNetwork', 'protocol' => self::TEEWORLDS, 'port' => 8303, 'steam' => '412220'],
        // Rarely hosted: kept last so the picker opens on the games people actually run.
        '115300' => ['name' => 'Call of Duty: Modern Warfare 3', 'protocol' => self::VALVE, 'port' => 27015],
        '162107' => ['name' => 'DeadPoly', 'protocol' => self::VALVE, 'port' => 27015, 'steam' => '1621070'],
        '211820' => ['name' => 'Starbound', 'protocol' => self::VALVE, 'port' => 21025],
        '1002' => ['name' => 'Rag Doll Kung Fu', 'protocol' => self::VALVE, 'port' => 27015],
        '2400' => ['name' => 'The Ship', 'protocol' => self::VALVE, 'port' => 27015],
        '17710' => ['name' => 'Nuclear Dawn', 'protocol' => self::VALVE, 'port' => 27015],
        '70000' => ['name' => 'Dino D-Day', 'protocol' => self::VALVE, 'port' => 27015],
        'all_hl_games_mods' => [
            'name' => 'HL1 / HL2 Game',
            'protocol' => self::VALVE,
            'port' => 27015,
            'steam' => '220',
        ],
        'xash3d' => ['name' => 'Xash3D FWGS', 'protocol' => self::XASH, 'port' => 27015, 'steam' => '70'],
        'other' => ['name' => '', 'protocol' => self::VALVE, 'port' => 27015],
    ];

    /**
     * @return array<array-key, string> key => name in the viewer's language (`def.games.<key>`, else the catalog's),
     *     in picker order ("other" has no name of its own); numeric keys turn into ints
     */
    public static function names(): array
    {
        $names = [];
        foreach (self::GAMES as $key => $game) {
            $names[$key] = $game['name'] === '' ? '' : __('def.games.' . $key, $game['name']);
        }

        return $names;
    }

    /** @return list<array-key> every game key, in picker order; numeric keys are ints */
    public static function keys(): array
    {
        return array_keys(self::GAMES);
    }

    public static function has(string $key): bool
    {
        return isset(self::GAMES[$key]);
    }

    public static function protocol(string $key): string
    {
        return self::GAMES[$key]['protocol'] ?? self::VALVE;
    }

    public static function defaultPort(string $key): int
    {
        return self::GAMES[$key]['port'] ?? 27015;
    }

    /**
     * @param array<string, mixed> $settings
     */
    public static function queryPort(string $key, int $gamePort, array $settings = []): int
    {
        $explicit = (int) ( is_scalar($settings['query_port'] ?? null) ? $settings['query_port'] : 0 );
        if ($explicit > 0 && $explicit <= 65535) {
            return $explicit;
        }

        $query = self::GAMES[$key]['query'] ?? 0;
        $port = is_array($query) ? $query['port'] : $gamePort + $query;

        return $port >= 1 && $port <= 65535 ? $port : $gamePort;
    }

    public static function steamApp(string $key): ?string
    {
        return self::GAMES[$key]['steam'] ?? ( ctype_digit($key) ? $key : null );
    }

    /** The game's id on GameBanana, where its community maps are published. */
    public static function gameBanana(string $key): ?int
    {
        return self::GAMES[$key]['gamebanana'] ?? null;
    }

    public static function wantsRules(string $key): bool
    {
        return self::GAMES[$key]['rules'] ?? false;
    }

    /** False for games whose servers never answer the player list (asking costs a full timeout). */
    public static function hasPlayerList(string $key): bool
    {
        return self::GAMES[$key]['players'] ?? true;
    }

    /** @return 'required'|'optional'|null */
    public static function token(string $key): ?string
    {
        return self::GAMES[$key]['token'] ?? null;
    }

    /** @return list<string> games whose form shows the token field */
    public static function keysWithToken(): array
    {
        return array_keys(array_filter(self::GAMES, static fn(array $game): bool => isset($game['token'])));
    }

    /** @return list<string> */
    public static function notes(string $key): array
    {
        return self::GAMES[$key]['notes'] ?? [];
    }

    /** @return list<string> */
    public static function answerNotes(string $key): array
    {
        return self::GAMES[$key]['answer_notes'] ?? [];
    }
}
