<?php

declare(strict_types = 1);

namespace Flute\Core\Database\Seeders;

use DateTimeImmutable;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Database\Entities\SocialNetwork;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\UserSocialNetwork;
use Flute\Core\Players\PlayerAccountLinker;
use Flute\Core\Players\PlayerService;
use Flute\Core\Players\Values\IdentityRef;
use Flute\Core\Support\ElapsedTime;

/**
 * What every demo seeder builds on: one shared crowd of sample players, the site's servers and its owner.
 */
final class DemoContext
{
    public const LOGIN_PREFIX = 'demo_';

    private const NAMES = [
        's1mple_fan',
        'Кирпич',
        'NightOwl',
        'Тапок',
        'HeadHunter',
        'Морковка',
        'z1ggy',
        'Призрак',
        'ShadowFox',
        'Бурундук',
        'Raven',
        'Лёха_АК',
        'frostbyte',
        'Пельмень',
        'Viper',
        'Жнец',
        'kotik228',
        'Mamba',
        'Сова',
        'Blaze',
        'Батон',
        'Hydra',
        'Ёжик',
        'Nomad',
        'Шайтан',
        'pixelkid',
        'Зубр',
        'Echo',
        'Кактус',
        'Wolfram',
        'Глеб',
        'Spectre',
        'Рыжий',
        'Odin',
        'Сникерс',
        'Taiga',
        'Барсук',
        'Quasar',
        'Шмель',
        'Kraken',
    ];

    /** @var list<User>|null */
    private ?array $players = null;

    public function __construct()
    {
        mt_srand(20261019);
    }

    /**
     * Sample players, each a site account with a Steam link and a game identity, signed up over the last 120 days.
     *
     * @return list<User>
     */
    public function players(int $count = 40): array
    {
        $this->players ??= $this->crowd();

        return array_slice($this->players, 0, min($count, count($this->players)));
    }

    public function player(): User
    {
        $players = $this->players();

        return $players[mt_rand(0, count($players) - 1)];
    }

    /** The account that runs the site: sample staff actions are signed by it. */
    public function owner(): User
    {
        return (
            User::query()->where('login', 'admin')->fetchOne() ?? User::query()->orderBy('id')->fetchOne()
            ?? $this->players()[0]
        );
    }

    /** @return list<Server> */
    public function servers(): array
    {
        return array_values(Server::query()->where('enabled', true)->orderBy('id')->fetchAll());
    }

    /** A moment within the last $days days, never in the future. */
    public function past(int $days = 60): DateTimeImmutable
    {
        return ElapsedTime::shift(new DateTimeImmutable(), -mt_rand(60, max(60, $days * 86400)));
    }

    public function steamId(User $user): string
    {
        return (string) ( 76561198100000000 + $user->id );
    }

    /** @return list<User> */
    private function crowd(): array
    {
        $steam = SocialNetwork::query()->where('key', 'Steam')->fetchOne();
        $crowd = [];
        foreach (self::NAMES as $i => $name) {
            $login = self::LOGIN_PREFIX . ( $i + 1 );
            $user = User::query()->where('login', $login)->fetchOne();
            if ($user === null) {
                $user = new User();
                $user->login = $login;
                $user->name = $name;
                $user->email = $login . '@demo.invalid';
                $user->verified = true;
                $user->balance = (float) ( mt_rand(0, 40) * 50 );
                $user->save();
                db()->update(
                    'users',
                    ['created_at' => $this->past(120)->format('Y-m-d H:i:s')],
                    ['id' => $user->id],
                )->run();
                $this->link($user, $steam);
            }
            // The account identity a real sign-up makes; modules that count accounts read it.
            app(PlayerAccountLinker::class)->link($user);
            $crowd[] = $user;
        }

        return $crowd;
    }

    private function link(User $user, ?SocialNetwork $steam): void
    {
        $id = $this->steamId($user);
        if ($steam !== null) {
            $link = new UserSocialNetwork();
            $link->value = $id;
            $link->url = 'https://steamcommunity.com/profiles/' . $id;
            $link->name = $user->name;
            $link->linkedAt = new DateTimeImmutable();
            $link->socialNetwork = $steam;
            $link->user = $user;
            $link->save();
        }

        app(PlayerService::class)->findOrCreate(new IdentityRef('steam', $id), $user->name);
    }
}
