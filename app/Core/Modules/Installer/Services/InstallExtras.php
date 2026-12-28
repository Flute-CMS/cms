<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Installer\Services;

use DateTimeImmutable;
use Flute\Admin\Packages\Server\Support\LinkPluginCatalog;
use Flute\Admin\Packages\Server\Support\ServerAddDraft;
use Flute\Admin\Packages\Server\Support\ServerGames;
use Flute\Admin\Packages\Server\Support\ServerSaver;
use Flute\Admin\Packages\Social\Support\SteamAuthProvisioner;
use Flute\Core\Database\Entities\Server;
use Flute\Core\ModulesManager\ModuleInstallRunner;
use Flute\Core\Platform\Client\PlatformClient;
use Flute\Core\Platform\Services\PlatformSyncService;
use Flute\Core\Platform\Storage\PlatformInstallationStore;
use Flute\Core\Scheduler\TaskScheduler;
use Flute\Core\ServerQuery\ServerQueryService;
use Flute\Core\Servers\ServerConnectTokenService;
use Throwable;

/**
 * The wizard's optional steps; none of them may fail the install, the admin finishes what did not work.
 */
final class InstallExtras
{
    /** Starter key → the engine's game key of a server. */
    private const MODS = [
        'cs2' => '730',
        'cs16' => '10',
        'minecraft' => 'minecraft',
        'rust' => '252490',
        'gmod' => '4000',
        'scpsl' => 'scpsl',
    ];

    private const CRON_FRESH = 180;

    public static function mod(string $starter): string
    {
        return self::MODS[$starter] ?? 'other';
    }

    /**
     * The platform's free modules made for this game, the most installed first. Nothing is ticked: what a site needs
     * is the owner's choice.
     *
     * @return array{ok: bool, bare?: bool, modules: list<array{slug: string, name: string, text: string, image: string, recommended: bool}>}
     */
    public function modules(string $starter): array
    {
        if ((string) config('app.flute_key', '') === '') {
            return ['ok' => false, 'modules' => []];
        }

        try {
            $catalog = app(PlatformClient::class)->catalog([
                'type' => 'module',
                'channel' => (string) config('platform.channel', 'stable'),
                'limit' => 200,
                'lang' => app()->getLang(),
            ]);
        } catch (Throwable $e) {
            logs('installer')->info('Module catalogue was not read: ' . $e::class);

            return ['ok' => false, 'modules' => []];
        }

        $rows = ModuleCatalogue::free($catalog['items'] ?? [], $starter);

        return $rows === [] ? ['ok' => false, 'modules' => [], 'bare' => true] : ['ok' => true, 'modules' => $rows];
    }

    /** Binds the site to the platform by the key the wizard took; without it the catalogue installs nothing. */
    public function bind(): bool
    {
        $key = (string) config('app.flute_key', '');

        if ($key === '' || app(PlatformInstallationStore::class)->isActivated()) {
            return $key !== '';
        }

        try {
            app(PlatformSyncService::class)->activate(
                $key,
                (string) parse_url((string) config('app.url'), PHP_URL_HOST),
            );
        } catch (Throwable $e) {
            logs('installer')->warning('The site was not bound to the platform: ' . $e->getMessage());

            return false;
        }

        return true;
    }

    /**
     * Records the ticked modules. Without a queue worker each one installs on the admin's status poll, so the finish screen drives them.
     *
     * @return list<string> the slugs to poll
     */
    public function requestModules(string $slugs): array
    {
        $asked = [];

        foreach (array_unique(array_filter(explode(',', $slugs))) as $slug) {
            if (preg_match('/^[A-Za-z0-9_.-]{1,64}$/', $slug) !== 1) {
                continue;
            }

            try {
                ModuleInstallRunner::request($slug);
                $asked[] = $slug;
            } catch (Throwable $e) {
                logs('installer')->warning("Module «{$slug}» was not asked for: " . $e->getMessage());
            }
        }

        return $asked;
    }

    /**
     * Asks the game server whether it is there. An address that is plainly not one is `bad`.
     *
     * @return array{ok: bool, bad?: bool, online?: bool, ip?: string, port?: string, name?: string, map?: string, players?: int, max?: int}
     */
    public function probeServer(string $address, string $starter): array
    {
        $mod = self::mod($starter);
        [$ip, $port] = ServerAddDraft::parseAddress($address, ServerAddDraft::defaultPort($mod));

        if (
            preg_match('/^[a-zA-Z0-9.-]{3,253}$/', $ip) !== 1
            || !ctype_digit($port)
            || (int) $port < 1
            || (int) $port > 65535
        ) {
            return ['ok' => false, 'bad' => true];
        }

        $found = ['ok' => true, 'online' => false, 'ip' => $ip, 'port' => $port];

        try {
            $query = app(ServerQueryService::class);

            if (!$query->hasDriver($mod)) {
                return $found;
            }

            $result = $query->queryRaw($ip, (int) $port, $mod, 3);
        } catch (Throwable $e) {
            logs('installer')->info('Game server was not queried: ' . $e->getMessage());

            return $found;
        }

        return [
            ...$found,
            'online' => $result->online,
            'name' => (string) $result->hostname,
            'map' => (string) $result->map,
            'players' => $result->players,
            'max' => $result->maxPlayers,
        ];
    }

    /**
     * Adds the first server and issues the key its plugin talks to the site with.
     * The key is shown once, so the console lines come back with the answer.
     *
     * @return array{name: string, commands: array<string, string>, builds: list<array<string, mixed>>}|null null — no server was asked for, or it could not be saved
     */
    public function addServer(string $address, string $name, string $starter): ?array
    {
        if (trim($address) === '') {
            return null;
        }

        $mod = self::mod($starter);
        $probe = $this->probeServer($address, $starter);

        if (!$probe['ok'] || !isset($probe['ip'], $probe['port'])) {
            return null;
        }

        $name = trim($name) !== ''
            ? trim($name)
            : ServerGames::name($mod) . ' · ' . $probe['ip'] . ':' . $probe['port'];
        $server = new Server();
        try {
            $errors = ( new ServerSaver() )->save($server, [
                'name' => mb_substr($name, 0, 100),
                'ip' => $probe['ip'],
                'port' => $probe['port'],
                'mod' => $mod,
                'enabled' => true,
            ]);
        } catch (Throwable $e) {
            $errors = [$e->getMessage()];
        }

        if ($errors !== []) {
            logs('installer')->warning('First server was not saved: ' . json_encode($errors));

            return null;
        }

        $commands = [];
        $builds = [];

        try {
            $token = app(ServerConnectTokenService::class)->reset($server);
            $commands = LinkPluginCatalog::commands($mod, rtrim((string) config('app.url'), '/'), $token);
            $builds = $commands !== [] ? LinkPluginCatalog::builds($mod) : [];
        } catch (Throwable $e) {
            logs('installer')->warning('Server link key was not issued: ' . $e->getMessage());
        }

        return ['name' => $name, 'commands' => $commands, 'builds' => $builds];
    }

    public static function steamKeyLooksRight(string $key): bool
    {
        return preg_match('/^[A-Fa-f0-9]{32}$/', $key) === 1;
    }

    /** Saves the Steam Web API key and switches sign-in through Steam on. */
    public function steam(string $key): bool
    {
        if (!self::steamKeyLooksRight($key)) {
            return false;
        }

        config()->set('app.steam_api', strtoupper($key));
        config()->save();
        ( new SteamAuthProvisioner() )->ensureFor($key);

        return true;
    }

    /** Has `cron:run` been called in the last few minutes. */
    public function cronSeen(?TaskScheduler $scheduler = null, ?DateTimeImmutable $now = null): bool
    {
        $beat = ( $scheduler ?? new TaskScheduler() )->lastHeartbeat();

        return (
            $beat !== null
            && ( ( $now ?? new DateTimeImmutable() )->getTimestamp() - $beat->getTimestamp() ) <= self::CRON_FRESH
        );
    }

    /** The scheduler runs: the jobs and the admin's warning that wait on `app.cron_mode` may count on it. */
    public function cronWorks(): bool
    {
        if (!$this->cronSeen()) {
            return false;
        }

        if (!config('app.cron_mode')) {
            config()->set('app.cron_mode', true);
            config()->save();
        }

        return true;
    }
}
