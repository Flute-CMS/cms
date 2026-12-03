<?php

declare(strict_types = 1);

namespace Flute\Core\Runtime;

use Cycle\ORM\ORMInterface;
use DI\Container;
use Flute\Core\Http\ContentNegotiator;
use Flute\Core\Modules\Auth\Services\AuthenticationService;
use Flute\Core\Modules\Auth\Services\AuthService;
use Flute\Core\Modules\Translation\Services\TranslationService;
use Flute\Core\Router\ActiveRouter\ActiveRouter;
use Flute\Core\Services\BreadcrumbService;
use Flute\Core\Services\CookieService;
use Flute\Core\Services\CrashReportService;
use Flute\Core\Services\FlashService;
use Flute\Core\Services\SessionService;
use Flute\Core\Services\ToastService;
use Flute\Core\Services\UserService;
use Flute\Core\Support\FluteRequest;
use Psr\Http\Message\RequestInterface;
use ReflectionClass;
use ReflectionException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Flash\FlashBagInterface;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Symfony\Component\Security\Csrf\CsrfTokenManager;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Security\Csrf\TokenGenerator\UriSafeTokenGenerator;
use Symfony\Component\Security\Csrf\TokenStorage\SessionTokenStorage;
use Throwable;

/**
 * Worker-mode only. FrankenPHP keeps one booted {@see \Flute\Core\App} alive
 * across requests, so every entry that really belongs to a single HTTP request
 * MUST be rebuilt here — otherwise one visitor is answered with another
 * visitor's session, cookies or user.
 *
 * Adding a service that captures the request, the session or the current user
 * in its constructor WITHOUT listing it here is a cross-user data leak.
 *
 * A long-lived service that only memoises something about the request (not the
 * request itself) can hold a {@see RequestMark} instead of being rebuilt here.
 */
final class RequestScope
{
    use Concerns\ForgetsRequestState;

    /**
     * Per-request statics: class => [property => value it must be reset to].
     * Private on purpose in their own classes, so they are reset by reflection instead of a reset API.
     *
     * @var array<class-string, array<string, mixed>>
     */
    private const REQUEST_STATICS = [
        \Flute\Core\Listeners\UserChangeResponseListener::class => ['changedUser' => null],
        \Flute\Core\Template\BalanceSignal::class => ['users' => []],
        \Flute\Core\Cache\SWRQueue::class => ['tasks' => [], 'ran' => false, 'taskEpochs' => []],
        \Flute\Core\Database\DatabaseTimingLogger::class => ['totalTime' => 0.0, 'totalCount' => 0, 'queries' => []],
        \Flute\Core\Database\Entities\ApiKey::class => ['lastUsedTouches' => []],
        \Flute\Core\Database\Entities\PersonalAccessToken::class => ['lastUsedTouches' => []],
        \Flute\Core\Debug\RuntimeMetrics::class => ['cacheHits' => 0, 'cacheMisses' => 0, 'cacheWrites' => 0],
        \Flute\Core\Debug\FluteDebugErrors::class => ['errors' => []],
        \Flute\Core\Debug\FluteDebugMessages::class => ['entries' => [], 'timers' => [], 'running' => []],
        \Flute\Core\Debug\Profiler\Profiler::class => ['instance' => null],
        \Flute\Core\Debug\Profiler\Collector\DumpCollector::class => ['captured' => []],
        \Flute\Core\Router\Middlewares\RequestIdMiddleware::class => ['currentId' => ''],
        \Flute\Admin\UI\Support\PickerSources::class => ['roles' => null],
        \Flute\Admin\Packages\MainSettings\Services\Settings\SectionProvider::class => ['roleNames' => null],
        // What one admin's home showed, with that admin's permissions.
        \Flute\Admin\UI\Home\HomeAssembler::class => ['cache' => null],
        \Flute\Admin\Packages\Payment\Support\PaymentProviders::class => ['catalog' => null],
        // Rows and entities read for one request; another process may have changed them since.
        \Flute\Core\Modules\Profile\Controllers\ProfileRedirectController::class => ['resolveCache' => []],
        \Flute\Core\Modules\Notifications\Services\NotificationTemplateService::class => ['syncedThisRequest' => []],
        \Flute\Core\Services\ProfileEffectService::class => ['map' => null],
        \Flute\Core\Services\NicknameStyleService::class => ['map' => null],
        \Flute\Core\Services\AvatarFrameService::class => ['map' => null],
        \Flute\Core\Players\PlayerService::class => ['linkedUsers' => [], 'identities' => []],
        \Flute\Core\Support\UserData::class => ['stamps' => []],
        \Flute\Core\Support\RequestMemo::class => ['values' => []],
        \Flute\Core\Services\DatabaseService::class => ['modesCache' => [], 'connectionsCache' => []],
        \Flute\Core\Servers\RankPack::class => ['usage' => null],
        \Flute\Core\Servers\ServerPlayerHistory::class => ['lastSamples' => []],
        \Flute\Core\Services\SteamService::class => [
            'deferreds' => [],
            'isBatchScheduled' => false,
            'collectedSteamIds' => [],
            'requestCache' => [],
        ],
        \Flute\Core\Services\EmailService::class => ['sentMessages' => []],
        \Flute\Core\Cache\DiskGuard::class => ['low' => null],
        \Flute\Core\Delivery\DeliveryState::class => ['memo' => []],
        // An editor's review language, and the language config a request rewrote.
        \Flute\Core\Modules\Sections\Document\DocumentTranslations::class => ['forced' => null],
        \Flute\Core\Localization\LocaleText::class => ['changed' => false],
        // Timings shown for one request.
        \Flute\Core\Template\TemplateRenderTiming::class => ['times' => []],
        // Which extensions' stylesheets this page needs.
        \Flute\Core\Template\ScopedStyles::class => ['used' => []],
        \Flute\Core\Template\TemplateAssets::class => ['assetsCompileTime' => 0.0],
        \Flute\Core\Router\RoutingTiming::class => ['segments' => []],
        \Flute\Core\Modules\Page\Services\WidgetRenderTiming::class => ['times' => [], 'counts' => []],
        \Flute\Core\Services\PerformanceStatsService::class => ['saved' => false],
        \Flute\Core\Support\Media\ImageVariants::class => ['facts' => []],
    ];

    /**
     * Registries the boot fills and a request adds to — an admin package registers its widgets, sources and
     * commands for the user it was loaded for. Before each request they go back to what the boot left.
     *
     * @var array<class-string, list<string>>
     */
    private const BOOT_STATICS = [
        \Flute\Admin\UI\Home\TrendWidget::class => ['trends'],
        \Flute\Admin\UI\Home\StatWidget::class => ['stats'],
        \Flute\Admin\UI\Support\PickerSources::class => ['sources'],
        \Flute\Admin\UI\Support\ChartSources::class => ['sources', 'described'],
        \Flute\Admin\Packages\Search\Services\AdminActionsRegistry::class => ['actions'],
        \Flute\Admin\Packages\Search\Services\SlashCommandsRegistry::class => ['commands'],
        \Flute\Admin\Support\AbstractAdminPackage::class => ['flushedLocales'],
        \Flute\Core\Webhooks\WebhookEvents::class => ['registered'],
        \Flute\Core\Services\AvatarFallback::class => ['providers'],
        \Flute\Core\Modules\Sections\Renderer\ZoneRenderer::class => ['draftView'],
    ];

    /** @var array<array-key, true>|null container entries the boot built */
    private ?array $builtAtBoot = null;

    /** @var array<class-string, array<string, mixed>>|null what {@see BOOT_STATICS} held after the boot */
    private ?array $bootStatics = null;

    private const SESSION_ID_PATTERN = '/^[A-Za-z0-9,\-]{16,128}$/';

    public function reset(Container $container): void
    {
        // The FLUTE_* timing constants are define()d once during bootstrap, so in a
        // worker they freeze at boot and every later request reports a longer and
        // longer duration. A superglobal is per-request by nature; consumers that
        // see it know the constants are stale.
        $_SERVER['FLUTE_REQUEST_START'] = microtime(true);

        $this->forgetWhatTheRequestBuilt($container);
        $this->rebindSession();
        $this->resetStatics();
        // An admin request replaces kit components, a theme check adds a draft theme's: a view compiled later in
        // this worker must see the boot's table, and the compiled files are kept per table.
        $compiler = \Flute\Core\Template\Template::getInitializedInstance()?->getBlade()->compiler();
        if ($compiler instanceof \Flute\Core\Template\TemplateCompiler) {
            $compiler->restoreBootTable();
        }
        \Flute\Core\Debug\Profiler\Collector\LogsCollector::forgetRecords();
        $this->resetCacheMemory();

        foreach ($this->definitions() as $key => $definition) {
            $container->set($key, $definition);
        }

        $this->forgetLanguage();

        // Deliberately nothing is resolved eagerly here: PHP-DI already shares one
        // instance across an alias and its target, and forcing all of them warm cost
        // ~0.12s of every request for services most routes never touch.
        $this->clearSectionPushes($container);
        $this->cleanOrmHeap($container);
        $this->rewireRequest($container);
        $this->syncModuleOverrides($container);
    }

    public function finish(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            @session_write_close();
        }

        // A worker runs its shutdown functions only when it exits: until then reports would wait in memory.
        CrashReportService::flush();
    }

    /**
     * Definitions copied verbatim from the providers that own them; a drift here
     * silently downgrades a service instead of failing loudly.
     *
     * @return array<string, mixed>
     */
    private function definitions(): array
    {
        return [
            FluteRequest::class => \DI\factory(static fn() => FluteRequest::createFromGlobals()),
            Request::class => \DI\get(FluteRequest::class),
            RequestInterface::class => \DI\get(FluteRequest::class),
            RequestStack::class => \DI\factory(static fn() => new RequestStack()),
            ContentNegotiator::class => \DI\autowire(),

            CookieService::class => \DI\autowire(),
            'cookies' => \DI\get(CookieService::class),

            SessionService::class => \DI\autowire(),
            SessionInterface::class => \DI\get(SessionService::class),
            'session' => \DI\get(SessionService::class),
            SessionTokenStorage::class => \DI\autowire(),
            CsrfTokenManagerInterface::class => \DI\create(CsrfTokenManager::class)
                ->constructor(\DI\get(UriSafeTokenGenerator::class), \DI\get(SessionTokenStorage::class)),

            ToastService::class => \DI\autowire(),
            FlashService::class => \DI\autowire(),
            FlashBagInterface::class => \DI\get(FlashService::class),
            'flash' => \DI\get(FlashService::class),

            UserService::class => \DI\autowire(),
            'user' => \DI\get(UserService::class),

            AuthService::class => \DI\autowire(),
            AuthenticationService::class => \DI\autowire(),
            'auth' => \DI\get(AuthService::class),

            TranslationService::class => \DI\autowire(),
            'translation' => \DI\factory(static fn(TranslationService $service) => $service->getTranslator()),
            'getLocale' => \DI\factory(static fn(TranslationService $service) => $service->getLocale()),

            BreadcrumbService::class => \DI\create(),
            'breadcrumb' => \DI\get(BreadcrumbService::class),

            // Remembers which users' name decorations were preloaded for this request.
            \Flute\Core\Modules\Profile\NameDecorations::class => \DI\autowire(),

            // Holds the request and the user it was built for; picks the page of that request's address.
            \Flute\Core\Modules\Page\Services\PageManager::class => \DI\autowire(),
            // Reads the original text from the translator above.
            \Flute\Core\Modules\Studio\Texts\TextOverrides::class => \DI\autowire(),

            ActiveRouter::class => \DI\autowire(),
            'active_router' => \DI\get(ActiveRouter::class),
            // Remembers the current user's unread counts and lists.
            \Flute\Core\Modules\Notifications\Services\NotificationService::class => \DI\autowire(),
            'notification' => \DI\get(\Flute\Core\Modules\Notifications\Services\NotificationService::class),
        ];
    }

    /**
     * PHP keeps the session id in module globals, so a plain session_write_close()
     * would make the next session_start() silently reuse the previous visitor's
     * id instead of reading the incoming cookie. The id is therefore taken from
     * this request's cookie explicitly, or minted fresh for a new visitor.
     */
    private function rebindSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            @session_write_close();
        }

        $_SESSION = [];

        $incoming = $_COOKIE[session_name()] ?? '';

        $id = is_string($incoming) && preg_match(self::SESSION_ID_PATTERN, $incoming) === 1
            ? $incoming
            : session_create_id();
        if ($id !== false) {
            @session_id($id);
        }
    }

    private function resetStatics(): void
    {
        $first = $this->bootStatics === null;
        $this->bootStatics ??= [];

        foreach (self::BOOT_STATICS as $class => $names) {
            foreach ($names as $name) {
                try {
                    $property = new \ReflectionProperty($class, $name);

                    if ($first) {
                        $this->bootStatics[$class][$name] = $property->getValue();
                    } else {
                        $property->setValue(null, $this->bootStatics[$class][$name]);
                    }
                } catch (Throwable) {
                    continue;
                }
            }
        }

        foreach (self::REQUEST_STATICS as $class => $properties) {
            if (!class_exists($class)) {
                continue;
            }

            try {
                $reflection = new ReflectionClass($class);

                foreach ($properties as $name => $value) {
                    if (!$reflection->hasProperty($name)) {
                        continue;
                    }

                    $property = $reflection->getProperty($name);
                    if ($property->isStatic()) {
                        $property->setValue(null, $value);
                    }
                }
            } catch (ReflectionException) {
                continue;
            }
        }
    }

    /**
     * Cycle keeps resolved entities in an identity map. Left alone it would both
     * serve the previous request's stale rows and grow without bound.
     */
    private function cleanOrmHeap(Container $container): void
    {
        try {
            if (!$container->has(ORMInterface::class)) {
                return;
            }

            orm_release();
        } catch (Throwable) {
            // @mago-expect lint:no-empty-catch-clause — a worker without the ORM has no heap to clean.
        }
    }

    /** The template lives across requests; whether theme overrides of module views apply is this request's call. */
    private function syncModuleOverrides(Container $container): void
    {
        try {
            $template = $container->get(\Flute\Core\Template\Template::class);

            if ($template instanceof \Flute\Core\Template\Template) {
                $template->syncModuleOverrides();
                // The admin switches it to its own endpoint for an admin request (AdminServiceProvider).
                $template->useLiveEndpoint(false);
            }
        } catch (Throwable) {
            // @mago-expect lint:no-empty-catch-clause — the request then renders the modules' own views.
        }
    }

    /**
     * Repeats what {@see \Flute\Core\ServiceProviders\SessionServiceProvider::boot}
     * does once at boot: the request, its session and the RequestStack have to be
     * wired together again for every request the worker serves.
     */
    private function rewireRequest(Container $container): void
    {
        try {
            $request = $container->get(FluteRequest::class);

            // Deliberately a factory and not a resolved instance: building SessionService
            // here would start a PHP session for every request before routing even runs,
            // and the request would then fail with "already started by PHP" as soon as
            // anything downstream built its own storage.
            if (!$request->hasSession()) {
                $request->setSessionFactory(static fn() => $container->get(SessionInterface::class));
            }

            $stack = $container->get(RequestStack::class);
            if ($stack->getCurrentRequest() !== $request) {
                $stack->push($request);
            }
        } catch (Throwable) {
            // @mago-expect lint:no-empty-catch-clause — a worker without sessions keeps the request as it came.
        }
    }
}
