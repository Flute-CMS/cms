<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Installer\Controllers;

use Flute\Core\Modules\Installer\Services\DatabaseProbe;
use Flute\Core\Modules\Installer\Services\InstallerConfig;
use Flute\Core\Modules\Installer\Services\InstallerPage;
use Flute\Core\Modules\Installer\Services\InstallExtras;
use Flute\Core\Modules\Installer\Services\OwnerSetup;
use Flute\Core\Modules\Installer\Services\PanelConnect;
use Flute\Core\Platform\Client\PlatformClient;
use Flute\Core\Router\Annotations\Route;
use Flute\Core\Support\BaseController;
use Flute\Core\Support\FluteRequest;

/**
 * The wizard is one page; these are the page itself and the questions it asks
 * while the owner types. Nothing here writes to the database.
 */
class InstallerController extends BaseController
{
    use GuardsInstaller;

    public function __construct(
        private readonly InstallerConfig $installer,
        private readonly InstallerPage $page,
        private readonly DatabaseProbe $probe,
        private readonly InstallExtras $extras,
        private readonly PanelConnect $panels,
        private readonly OwnerSetup $owner,
    ) {
    }

    #[Route('/install', name: 'installer', methods: ['GET'])]
    public function index(): mixed
    {
        $this->installer->refresh();

        if ($this->installer->isInstalled()) {
            return response()->redirect('/');
        }

        if ($this->installer->isLocked()) {
            return response()->error(403, __('install.locked'));
        }

        // First: an owner the database lost resets the stages the page reads.
        $owned = $this->owner->isOwned();
        $data = $this->page->data()
        + [
            'signedIn' => $owned && $this->owner->isSignedIn(),
            'dbLost' => $owned && $this->owner->databaseLost(),
        ];

        return response()->make(view('installer::page', $data)->render());
    }

    #[Route('/install/language', name: 'installer.language', methods: ['POST'])]
    public function language(FluteRequest $request): mixed
    {
        if ($denied = $this->refuse($request) ?? $this->ownerOnly()) {
            return $denied;
        }

        $this->page->useLanguage((string) $request->input('lang', ''));

        return $this->json(['ok' => true]);
    }

    #[Route('/install/check', name: 'installer.check', methods: ['POST'])]
    public function check(FluteRequest $request): mixed
    {
        if ($denied = $this->refuse($request)) {
            return $denied;
        }

        return $this->json($this->page->requirements());
    }

    #[Route('/install/database', name: 'installer.database', methods: ['POST'], middleware: ['throttle:ip,60,60'])]
    public function database(FluteRequest $request): mixed
    {
        if ($denied = $this->refuse($request)) {
            return $denied;
        }

        $db = DatabaseProbe::fromRequest($request);
        $errors = $this->probe->validate($db);

        if ($errors !== []) {
            return $this->json([
                'ok' => false,
                'message' => __((string) reset($errors)),
                'field' => array_key_first($errors),
            ]);
        }

        return $this->json($this->probe->probe($db, $this->owner->isOwned()));
    }

    /** The Flute key is optional: a wrong one never blocks the install. */
    #[Route('/install/key', name: 'installer.key', methods: ['POST'], middleware: ['throttle:ip,20,60'])]
    public function key(FluteRequest $request): mixed
    {
        if ($denied = $this->refuse($request)) {
            return $denied;
        }

        if ($this->ownerLocked()) {
            return $this->json(['ok' => false, 'message' => __('install.you.err.owner')]);
        }

        $key = trim((string) $request->input('key', ''));

        if (!PlatformClient::looksLikeKey($key)) {
            return $this->json(['ok' => false, 'message' => __('install.you.key_bad')]);
        }

        config()->set('app.flute_key', $key);
        config()->save();

        return $this->json(['ok' => true, 'message' => __('install.you.key_ok')]);
    }

    #[Route('/install/modules', name: 'installer.modules', methods: ['POST'])]
    public function modules(FluteRequest $request): mixed
    {
        return $this->refuse($request) ?? $this->json($this->extras->modules((string) $request->input('game', '')));
    }

    #[Route('/install/server', name: 'installer.server', methods: ['POST'], middleware: ['throttle:ip,30,60'])]
    public function server(FluteRequest $request): mixed
    {
        return (
            $this->refuse($request) ?? $this->json($this->extras->probeServer(
                (string) $request->input('address', ''),
                (string) $request->input('game', ''),
            ))
        );
    }

    /** The panel's login does a chore and is gone with this request: it is neither saved nor logged. */
    #[Route('/install/panel', name: 'installer.panel', methods: ['POST'], middleware: ['throttle:ip,6,60'])]
    public function panel(FluteRequest $request): mixed
    {
        if ($denied = $this->refuse($request)) {
            return $denied;
        }

        // The panel answers before its work is done, and the client waits for it.
        @set_time_limit(120);

        $text = static fn(string $key): string => is_string($value = $request->input($key, '')) ? $value : '';
        $what = $text('what');
        $missing = [];

        if (!in_array($what, ['sites', 'site', 'ext'], true)) {
            return $this->json(['ok' => false, 'message' => __('install.connect.err.unknown')], 422);
        }

        if ($what === 'ext') {
            $missing = array_column(
                array_filter(
                    $this->page->requirements()['problems'],
                    static fn(array $row): bool => $row['kind'] === 'ext',
                ),
                'name',
            );

            if ($missing === []) {
                return $this->json(['ok' => true, 'left' => []]);
            }
        }

        return $this->json($this->panels->run(
            $text('panel'),
            [
                'address' => $text('address'),
                'login' => trim($text('login')),
                'secret' => $text('secret'),
                'site' => $text('site'),
            ],
            $what,
            $missing,
            $this->page->cronLine(),
        ));
    }

    #[Route('/install/cron', name: 'installer.cron', methods: ['POST'])]
    public function cron(FluteRequest $request): mixed
    {
        return $this->refuse($request) ?? $this->ownerOnly() ?? $this->json(['ok' => $this->extras->cronWorks()]);
    }

    /** Once the owner exists, a stage that writes the config is theirs alone. */
    private function ownerLocked(): bool
    {
        return $this->owner->isOwned() && !$this->owner->isSignedIn();
    }

    private function ownerOnly(): mixed
    {
        return (
            $this->ownerLocked()
                ? $this->json([
                    'ok' => false,
                    'message' => __('install.you.err.owner'),
                    'field' => 'password',
                    'step' => 'you',
                ], 409)
                : null
        );
    }

    private function refuse(FluteRequest $request): mixed
    {
        $this->installer->refresh();

        if ($this->installer->isInstalled()) {
            return response()->redirect('/');
        }

        if ($this->installer->isLocked()) {
            return response()->error(403, __('install.locked'));
        }

        return $this->guardInstallerAccess($request);
    }
}
