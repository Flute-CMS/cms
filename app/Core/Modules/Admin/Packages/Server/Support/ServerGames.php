<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Support;

use Flute\Admin\Packages\Server\Services\AdminServersService;
use Flute\Core\ServerQuery\GameCatalog;

final class ServerGames
{
    /**
     * @return array<string, string> appid/mod => human game name
     */
    public static function options(): array
    {
        return app(AdminServersService::class)->getListGames();
    }

    public static function name(string $mod): string
    {
        return self::options()[$mod] ?? mb_ucfirst($mod);
    }

    private const ALIASES = [
        '730' => 'cs cs2 csgo cs:go кс кс2 ксго контра counter-strike',
        '240' => 'css cs source кс соурс контра counter-strike',
        '10' => 'cs 1.6 кс контра counter-strike',
        '440' => 'tf2 тф2 team fortress',
        '550' => 'l4d2 left 4 dead',
        '4000' => 'gmod гмод гаррис',
        '252490' => 'раст',
        'minecraft' => 'mc мк майнкрафт майн java',
        'minecraft_bedrock' => 'mc мк майнкрафт майн bedrock pe бедрок',
        'gta5' => 'gta v fivem гта 5 файвм',
        'samp' => 'sa-mp gta sa гта самп open.mp',
        'redm' => 'red dead rdr2 редм',
        'scpsl' => 'scp sl',
        '221100' => 'дейзи дейз',
        '108600' => 'zomboid зомбоид',
        '346110' => 'ark арк',
        '251570' => '7dtd 7 дней',
        'all_hl_games_mods' => 'half-life hl hl2 халф',
        'xash3d' => 'half-life hl xash fwgs',
        'ark_asa' => 'ark asa арк',
        'valheim' => 'вальхейм',
        'arma_reforger' => 'arma reforger арма',
        'conan_exiles' => 'conan конан',
        'vrising' => 'v rising вампир',
        'sons_of_the_forest' => 'sotf forest лес',
        'killing_floor_2' => 'kf2',
        'killing_floor' => 'kf',
        'palworld' => 'палворлд',
        'satisfactory' => 'сатисфактори',
        'terraria' => 'tshock террария',
        'mta' => 'mta sa gta мта',
        'cod4' => 'cod cod4x колда',
        'cod2' => 'cod колда',
        'cod' => 'колда',
        'quake3' => 'q3 ioquake openarena',
        'urban_terror' => 'urt',
        'wolfenstein_et' => 'et etlegacy',
        'battlefield2' => 'bf2 project reality',
        'battlefield2142' => 'bf2142',
        'battlefield1942' => 'bf1942',
        'ut99' => 'ut',
        'ut2004' => 'ut2k4',
        'ddnet' => 'teeworlds ddrace',
    ];

    public static function steamApp(string $mod): ?string
    {
        return GameCatalog::steamApp($mod);
    }

    public static function aliases(string $mod): string
    {
        return self::ALIASES[$mod] ?? '';
    }

    /**
     * null = no cover, the view shows the name.
     *
     * @return array{webp: string, webp2x: string, avif: string, avif2x: string}|null
     */
    public static function art(string $mod): ?array
    {
        $file = 'assets/img/games/covers/' . $mod;
        if (!preg_match('/^[a-z0-9_]+$/', $mod) || !is_file(public_path($file . '-300.webp'))) {
            return null;
        }

        return [
            'webp' => asset($file . '-300.webp'),
            'webp2x' => asset($file . '-600.webp'),
            'avif' => asset($file . '-300.avif'),
            'avif2x' => asset($file . '-600.avif'),
        ];
    }
}
