<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Installer\Controllers;

use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Installer\Services\CacheBackend;
use Flute\Core\Modules\Installer\Services\DatabaseProbe;
use Flute\Core\Modules\Installer\Services\GameStarters;
use Flute\Core\Modules\Installer\Services\InstallerConfig;
use Flute\Core\Modules\Installer\Services\InstallExtras;
use Flute\Core\Modules\Installer\Services\OwnerSetup;
use Flute\Core\Modules\Installer\Services\SchemaInstaller;
use Flute\Core\Router\Annotations\Route;
use Flute\Core\Services\FileLockService;
use Flute\Core\Support\BaseController;
use Flute\Core\Support\FluteRequest;
use Throwable;

/**
 * The install itself, one request per stage so the page can show which one is
 * running. A finished stage is remembered: a reload continues after it.
 */
class InstallRunController extends BaseController
{
    use GuardsInstaller;

    /** Stage → the stage that must have run before it. */
    private const STAGES = [
        'database' => null,
        'schema' => 'database',
        'tables' => 'schema',
        'account' => 'tables',
        'starter' => 'account',
        'extras' => 'account',
        'finish' => 'account',
    ];

    /** Stages that ran once and hold nothing to answer again: repeated after a lost response, they are only confirmed. */
    private const ONCE = ['schema', 'tables', 'starter', 'extras'];

    public function __construct(
        private readonly InstallerConfig $installer,
        private readonly DatabaseProbe $probe,
        private readonly SchemaInstaller $schema,
        private readonly OwnerSetup $owner,
        private readonly GameStarters $starters,
        private readonly InstallExtras $extras,
        private readonly CacheBackend $cache,
    ) {
    }

    #[Route(
        '/install/run/{stage}',
        name: 'installer.run',
        methods: ['POST'],
        middleware: ['throttle:ip,60,60'],
        where: ['stage' => '[a-z]+'],
    )]
    public function run(FluteRequest $request, string $stage): mixed
    {
        // A proxy may give up on the answer while the stage is still running; the page asks again until it is done.
        $file = storage_path('app/install-run.lock');
        $lock = FileLockService::acquireLock($file);

        if ($lock === false && FileLockService::isLocked($file)) {
            return $this->json(['ok' => false, 'busy' => true], 409);
        }

        // Released between the two looks: taken now. False again only where the host has no file locks at all.
        $lock = $lock ?: FileLockService::acquireLock($file);

        try {
            return $this->stage($request, $stage);
        } finally {
            if ($lock !== false) {
                FileLockService::releaseLock($lock);
            }
        }
    }

    private function stage(FluteRequest $request, string $stage): mixed
    {
        $this->installer->refresh();

        if ($this->installer->isInstalled()) {
            return $stage === 'finish' && user()->can('admin.boss') && !$this->guardInstallerAccess($request)
                ? $this->json($this->finished($this->asked($request)))
                : response()->redirect('/');
        }

        if ($this->installer->isLocked()) {
            return response()->error(403, __('install.locked'));
        }

        if ($denied = $this->guardInstallerAccess($request)) {
            return $denied;
        }

        if (!array_key_exists($stage, self::STAGES)) {
            return $this->json(['ok' => false, 'message' => __('install.run.err.unknown')], 404);
        }

        // Until the site is installed this page is anyone's: once the owner exists, the install is the owner's.
        if ($this->owner->isOwned()) {
            if ($stage === 'database') {
                $refused = $this->owner->databaseRefusal(
                    (string) $request->input('owner_password', ''),
                    (string) $request->ip(),
                );
                if ($refused !== null) {
                    return $this->json($refused, 409);
                }
            } elseif ($stage !== 'account' && !$this->owner->isSignedIn()) {
                return $this->json([
                    'ok' => false,
                    'message' => __('install.you.err.owner'),
                    'field' => 'password',
                    'step' => 'you',
                ], 409);
            }
        }

        $before = self::STAGES[$stage];

        if ($before !== null && !in_array($before, $this->installer->done(), true)) {
            return $this->json(['ok' => false, 'message' => __('install.run.err.order')], 409);
        }

        if (in_array($stage, self::ONCE, true) && in_array($stage, $this->installer->done(), true)) {
            return $this->json(['ok' => true]);
        }

        // Building a hundred tables on shared hosting outlasts the default 30 seconds.
        @set_time_limit(300);
        ignore_user_abort(true);

        // A page reloaded meanwhile would wait for this request's session.
        if ($stage === 'schema' || $stage === 'tables') {
            session()->close();
        }

        try {
            $result = match ($stage) {
                'database' => $this->database($request),
                'schema' => $this->settled($this->schema->prepare(...)),
                'tables' => $this->tables(),
                'account' => $this->account($request),
                'starter' => $this->starter($request),
                'extras' => $this->extras($request),
                'finish' => $this->finish($request),
            };

            if (( $result['ok'] ?? false ) && !isset($result['more'])) {
                $this->installer->markDone($stage);
            }
        } catch (Throwable $e) {
            logs('installer')->error("Install stage «{$stage}» failed: " . $e->getMessage(), ['exception' => $e]);

            return $this->json(['ok' => false, 'message' => __('install.run.err.' . $stage)], 500);
        }

        return $this->json($result, $result['ok'] ?? false ? 200 : 422);
    }

    /** @return array<string, mixed> */
    private function database(FluteRequest $request): array
    {
        $db = DatabaseProbe::fromRequest($request);
        $saved = $this->installer->getParams('database');

        // A reload keeps the connection but not the password: the saved one stands.
        if (is_array($saved) && $db['password'] === '' && $request->input('keep') === '1') {
            return ['ok' => true, 'csrf' => csrf_token()];
        }

        $errors = $this->probe->validate($db);

        if ($errors !== []) {
            return [
                'ok' => false,
                'message' => __((string) reset($errors)),
                'field' => array_key_first($errors),
                'step' => 'db',
            ];
        }

        $same = is_array($saved) && array_diff_assoc(array_diff_key($db, ['password' => 1]), $saved) === [];
        $probe = $this->probe->probe($db);

        if (!$probe['ok']) {
            return ['ok' => false, 'message' => $probe['message'], 'step' => 'db'];
        }

        try {
            $this->schema->connect($db);
        } catch (\RuntimeException $e) {
            return ['ok' => false, 'message' => $e->getMessage(), 'step' => 'db'];
        }

        unset($db['password']);
        $this->installer->setParam('database', $db);
        // The owner's password proved here renews the session, and with it the page's token.
        $token = ['csrf' => csrf_token()];

        // Another database has none of what the later stages built in the first.
        if (is_array($saved) && !$same) {
            $this->installer->setParams(['done' => [], 'built' => false]);

            return ['ok' => true, 'reset' => true] + $token;
        }

        return ['ok' => true] + $token;
    }

    /**
     * @param \Closure(): void $step
     * @return array<string, mixed>
     */
    private function settled(\Closure $step): array
    {
        $step();

        return ['ok' => true];
    }

    /**
     * Two requests: on a slow disk the tables alone come close to what a gateway waits for.
     *
     * @return array<string, mixed>
     */
    private function tables(): array
    {
        if ($this->installer->getParams('built') !== true) {
            $this->schema->install();
            $this->installer->setParam('built', true);

            return ['ok' => true, 'more' => true];
        }

        $this->schema->seed();

        return ['ok' => true];
    }

    /** @return array<string, mixed> */
    private function account(FluteRequest $request): array
    {
        if ($this->owner->isOwned() && !$this->owner->isSignedIn()) {
            $refused = [
                'ok' => false,
                'message' => __('install.you.err.owner'),
                'field' => 'password',
                'step' => 'you',
            ];

            if (!$this->owner->spendPasswordTry((string) $request->ip())) {
                return ['message' => __('def.too_many_requests')] + $refused;
            }

            if (!$this->owner->proves((string) $request->input('password', ''))) {
                return $refused;
            }
        }

        $email = trim((string) $request->input('email', ''));
        $login = trim((string) $request->input('login', '')) ?: OwnerSetup::loginFrom($email);

        $data = [
            'email' => $email,
            'login' => $login,
            'password' => (string) $request->input('password', ''),
            'name' => trim((string) $request->input('site_name', '')),
            'url' => trim((string) $request->input('site_url', '')),
            'timezone' => self::zone((string) $request->input('timezone', '')),
        ];

        $fields = [
            'email' => 'required|email|max-str-len:255',
            'login' => 'required|regex:/^[a-zA-Z0-9._-]+$/|min-str-len:6|max-str-len:20',
        ];
        // Counted in letters: the validator's lengths are bytes, and a Cyrillic name is twice its length there.
        $wrong = match (true) {
            mb_strlen($data['password']) < 8 => 'password',
            $data['name'] === '' || mb_strlen($data['name']) > 100 => 'name',
            !self::address($data['url']) => 'url',
            default => null,
        };

        foreach ($fields as $field => $rule) {
            if ($this->validate([$field => $data[$field]], [$field => $rule]) !== true) {
                $wrong = $field;

                break;
            }
        }

        if ($wrong !== null) {
            return ['ok' => false, 'message' => __('install.you.err.' . $wrong), 'field' => $wrong, 'step' => 'you'];
        }

        $user = $this->owner->owner($data);
        $this->owner->site($data);

        // Signing in starts a new session, and the page's token belonged to the old one.
        return ['ok' => true, 'signed_in' => $this->owner->signIn($user), 'csrf' => csrf_token()];
    }

    /** @return array<string, mixed> */
    private function starter(FluteRequest $request): array
    {
        $key = (string) $request->input('starter', '');
        $applied = $key !== '' && $this->starters->apply($key);

        $published = $applied && $this->starters->publish($key);
        // Kept for the finish screen of an install that is resumed past this stage.
        $this->installer->setParams(['starter' => $applied ? $key : '', 'starter_published' => $published]);

        return ['ok' => true, 'applied' => $applied, 'published' => $published];
    }

    /**
     * The first server and sign-in through Steam. Neither can stop the install:
     * what did not work out is reported and done later in the admin.
     *
     * @return array<string, mixed>
     */
    private function extras(FluteRequest $request): array
    {
        $server = null;
        $steam = false;

        try {
            $server = $this->extras->addServer(
                (string) $request->input('server', ''),
                (string) $request->input('server_name', ''),
                (string) $request->input('game', ''),
            );
        } catch (Throwable $e) {
            logs('installer')->warning('The first server was not added: ' . $e->getMessage(), ['exception' => $e]);
        }

        // On its own: a server that was not saved is no reason to leave Steam sign-in off.
        try {
            $steam = $this->extras->steam(trim((string) $request->input('steam_key', '')));
        } catch (Throwable $e) {
            logs('installer')->warning('Steam sign-in was not switched on: ' . $e->getMessage(), ['exception' => $e]);
        }

        return ['ok' => true, 'server' => $server, 'steam' => $steam];
    }

    /** @return array<string, mixed> */
    private function finish(FluteRequest $request): array
    {
        $owner = User::query()
            ->load('roles.permissions')
            ->where('verified', true)
            ->where(['roles.permissions.name' => 'admin.boss'])
            ->fetchOne();

        if ($owner === null) {
            return ['ok' => false, 'message' => __('install.run.err.no_owner'), 'step' => 'you'];
        }

        // The first beat often arrives while the owner is on the later steps, not on the cron one.
        $this->extras->cronWorks();
        $wanted = (string) $request->input('modules', '');
        $this->installer->setParam('admin_password_hash', '');
        $this->installer->markAsInstalled();
        // The platform asks the installed site to prove its domain, and the answer lies in the cache of this moment.
        $modules = $this->extras->bind() ? $this->extras->requestModules($wanted) : [];
        try {
            $this->cache->configure();
        } catch (Throwable $e) {
            logs('installer')->warning('The cache was left on files: ' . $e->getMessage(), ['exception' => $e]);
        }

        return $this->finished($modules, $wanted !== '' && $modules === []);
    }

    /** @return list<string> */
    private function asked(FluteRequest $request): array
    {
        return array_values(array_filter(explode(',', (string) $request->input('modules', ''))));
    }

    /**
     * @param list<string> $modules
     * @return array<string, mixed>
     */
    private function finished(array $modules, bool $unbound = false): array
    {
        return [
            'ok' => true,
            // Asked here, not taken from the account stage: an install resumed after a reload skips that stage.
            'signed_in' => user()->isLoggedIn(),
            'applied' => (string) $this->installer->getParams('starter', '') !== '',
            'published' => (bool) $this->installer->getParams('starter_published', false),
            'admin' => url('/admin')->get(),
            'site' => url('/')->get(),
            'studio' => url('/')->get() . '?studio=1',
            'modules' => $modules,
            'unbound' => $unbound,
            'poll' => url('/admin/marketplace/install-status')->get(),
        ];
    }

    /** The zones browsers still call by an old name. */
    private const RENAMED = [
        'Asia/Calcutta' => 'Asia/Kolkata',
        'Europe/Kiev' => 'Europe/Kyiv',
        'Asia/Saigon' => 'Asia/Ho_Chi_Minh',
        'Asia/Katmandu' => 'Asia/Kathmandu',
        'Asia/Rangoon' => 'Asia/Yangon',
        'America/Buenos_Aires' => 'America/Argentina/Buenos_Aires',
    ];

    /**
     * A browser may name its zone by an alias PHP no longer lists (`Europe/Kiev`, `Asia/Calcutta`),
     * and the admin's settings take listed names only: the alias is swapped for its present name,
     * or failing that for a listed zone that keeps the same time all year.
     */
    private static function zone(string $zone): string
    {
        $listed = timezone_identifiers_list();

        foreach ([$zone, self::RENAMED[$zone] ?? ''] as $name) {
            if (in_array($name, $listed, true)) {
                return $name;
            }
        }

        try {
            $alias = new \DateTimeZone($zone);
        } catch (Throwable) {
            return 'UTC';
        }

        $moments = [new \DateTimeImmutable('January 15'), new \DateTimeImmutable('July 15')];
        // Neighbours first: the same hours are kept by zones on other continents too.
        $near = strtok($zone, '/') . '/';
        usort(
            $listed,
            static fn(string $a, string $b): int => str_starts_with($b, $near) <=> str_starts_with($a, $near),
        );
        $time = static fn(\DateTimeZone $in): array => [$in->getOffset($moments[0]), $in->getOffset($moments[1])];

        foreach ($listed as $name) {
            if ($time(new \DateTimeZone($name)) === $time($alias)) {
                return $name;
            }
        }

        return 'UTC';
    }

    /** A site address is http(s) with a host, which may be written in its own alphabet. */
    private static function address(string $url): bool
    {
        if (preg_match('#^https?://#i', $url) !== 1) {
            return false;
        }

        $host = parse_url($url, PHP_URL_HOST);
        $ascii = is_string($host) && function_exists('idn_to_ascii') ? idn_to_ascii($host) : $host;

        return (
            is_string($host)
            && is_string($ascii)
            && filter_var(str_replace($host, $ascii, $url), FILTER_VALIDATE_URL) !== false
        );
    }
}
