<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Translation\Services;

use Carbon\Carbon;
use Carbon\CarbonInterval;
use Flute\Core\Events\ResponseEvent;
use Flute\Core\Events\RoutingStartedEvent;
use Flute\Core\Localization\CommunityTranslations;
use Flute\Core\Localization\InterfaceOverrides;
use Flute\Core\Modules\Translation\Concerns\LoadsTranslationDirectories;
use Flute\Core\Modules\Translation\Concerns\ResolvesTranslationDomains;
use Flute\Core\Modules\Translation\Events\LangChangedEvent;
use Flute\Core\Seo\SeoHead;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Translation\Translator;
use Throwable;

class TranslationService
{
    use LoadsTranslationDirectories;
    use ResolvesTranslationDomains;

    protected Translator $translator;

    /** @var (\Closure(string, string, ?string): void)|null */
    protected ?\Closure $observer = null;

    /** @var (\Closure(string): array<string, string>)|null a module's layer (Studio texts), over the admin's */
    protected ?\Closure $overrides = null;

    /** Admin edits from Translations → Interface, always under $overrides. */
    protected ?InterfaceOverrides $interface = null;

    /** Community-approved translations, under the admin edits and $overrides. */
    protected ?CommunityTranslations $community = null;

    protected bool $performance;

    protected TranslationFilesystem $fs;

    /**
     * Owner of every translation cache key and invalidation path.
     */
    protected TranslationCache $cache;

    /**
     * [locale => [domain => true]]
     */
    protected array $loadedDomains = [];

    /**
     * @var array<string,bool>
     */
    protected array $loadedFiles = [];

    /**
     * @var array<string,bool>
     */
    protected array $loadedDirectories = [];

    /**
     * Directories registered by loadTranslationsFromDirectory, for lazy domain resolution across modules.
     * @var array<string,bool>
     */
    protected array $translationDirectories = [];

    /**
     * @var array<string,array<string,string>>
     */
    protected array $domainFileIndex = [];

    /**
     * Locales already recompiled this request after dynamic translation directories were registered.
     * @var array<string,bool>
     */
    protected array $recompiledLocales = [];

    /**
     * @var array<string,array<string,int>> path => mtime
     */
    protected array $latestDiscoveredFilesByLocale = [];

    /** The translator whose discovered files are written when the process ends. */
    private static ?self $last = null;

    protected bool $knownTranslationDirectoriesRegistered = false;

    /** @var array{built: int, stamp: array<string,int>, dirs: array<string,array<int,array<string,mixed>>>, core: array<string,array<int,array<string,mixed>>>}|null */
    protected ?array $sources = null;

    /**
     * From the sources manifest: loadTranslationsFromDirectory() does no cache read or glob per dir.
     * @var array<string,array<int,array<string,mixed>>>
     */
    private array $preloadedDirFiles = [];

    protected ?string $primaryFallback = null;

    /**
     * Bulk load: cache invalidation is deferred to one flush per locale at the end.
     */
    protected bool $bulkLoad = false;

    public function __construct(EventDispatcher $eventDispatcher)
    {
        $this->fs = new TranslationFilesystem();
        $this->cache = new TranslationCache($this->fs);

        $availableLangs = (array) config('lang.available');
        $configLocale = (string) ( config('lang.locale') ?? 'en' );

        $defaultLocale = LocaleResolver::resolve(
            $availableLangs,
            [request()->query->get('lang'), cookie()->get('current_lang'), app()->getLang(), $configLocale],
            $configLocale,
        );

        if (app()->getLang() !== $defaultLocale) {
            app()->setLang($defaultLocale);
        }

        $this->translator = $this->buildTranslator($defaultLocale);
        $this->overrideWith(null);

        $this->primaryFallback = LocaleResolver::primaryFallback($availableLangs, $defaultLocale);
        $this->translator->setFallbackLocales($this->primaryFallback ? [$this->primaryFallback] : []);

        $this->listenEvents($eventDispatcher);

        // Registered once: a worker builds a translator per request, and each closure would keep its own alive.
        if (self::$last === null) {
            register_shutdown_function(static function (): void {
                $service = self::$last;

                if ($service !== null && !$service->cache->trusted()) {
                    $service->cache->persistDiscoveredSources($service->latestDiscoveredFilesByLocale);
                }
            });
        }

        self::$last = $this;

        $this->importCoreTranslationsForLocale($defaultLocale);
        if ($this->performance && $this->primaryFallback && $this->primaryFallback !== $defaultLocale) {
            $this->importCoreTranslationsForLocale($this->primaryFallback);
        }

        $this->registerKnownTranslationDirectories();

        Carbon::setLocale(SeoHead::langTag($defaultLocale));
        CarbonInterval::setLocale(SeoHead::langTag($defaultLocale));
    }

    public function getLocale(): string
    {
        return $this->translator->getLocale();
    }

    public function getTranslator(): Translator
    {
        return $this->translator;
    }

    /**
     * Seam for runtime overrides: `$overrides(locale)` returns ["domain.key" => text], laid over the file catalogues; null removes it.
     * @param (\Closure(string): array<string, string>)|null $overrides
     */
    public function overrideWith(?\Closure $overrides): void
    {
        $this->overrides = $overrides;

        if ($this->translator instanceof OverridableTranslator) {
            $this->translator->overrideWith(fn(string $locale): array => array_replace(
                $this->communityEnabled() ? $this->community()->forLocale($locale) : [],
                $this->interfaceOverrides()->forLocale($locale),
                $this->overrides !== null ? ( $this->overrides )($locale) : [],
            ));
        }
    }

    public function community(): CommunityTranslations
    {
        return $this->community ??= new CommunityTranslations();
    }

    public function interfaceOverrides(): InterfaceOverrides
    {
        return $this->interface ??= new InterfaceOverrides();
    }

    private function communityEnabled(): bool
    {
        // Bare unit tests have no config helpers; the layer defaults to on there.
        if (!function_exists('config')) {
            return true;
        }

        return (bool) config('lang.community_sync', true);
    }

    /**
     * Every translation file in every locale. Lists only; registers nothing.
     * @return list<array{path: string, locale: string, domain: string}>
     */
    public function catalogueFiles(): array
    {
        $files = [];

        foreach (array_unique([path('i18n'), ...array_keys($this->translationDirectories)]) as $directory) {
            foreach ($this->fs->scanTranslationDirFiles((string) $directory) as $file) {
                if ($file['locale'] !== '' && !str_contains($file['locale'], '/')) {
                    $files[] = ['path' => $file['path'], 'locale' => $file['locale'], 'domain' => $file['domain']];
                }
            }
        }

        return $files;
    }

    /**
     * Seam for editors: the observer gets key, text and template after each resolved key; template is the raw message when replaced.
     *
     * @param (\Closure(string, string, ?string): void)|null $observer
     */
    public function observeWith(?\Closure $observer): void
    {
        $this->observer = $observer;
    }

    /**
     * The file text for `domain.key` (own locale, then the primary fallback), ignoring overrides.
     *
     * @mago-ignore analysis:invalid-method-access,mixed-assignment,mixed-argument,mixed-return-statement,impossible-type-comparison
     */
    public function original(string $key, ?string $locale = null): ?string
    {
        $locale ??= $this->translator->getLocale();
        [$domain, $id] = array_pad(explode('.', $key, 2), 2, '');

        $translator = $this->translator;

        if ($domain === '' || $id === '' || !$translator instanceof OverridableTranslator) {
            return null;
        }

        foreach (array_unique(array_filter([$locale, $this->primaryFallback])) as $candidate) {
            $this->ensureDomainLoaded($domain, $candidate);
            $text = $translator->original($domain, $id, $candidate);

            if ($text !== null) {
                return $text;
            }
        }

        return null;
    }

    /** Whether `domain.key` has its own text in $locale; the fallback language does not count. */
    public function has(string $key, string $locale): bool
    {
        [$domain, $id] = array_pad(explode('.', $key, 2), 2, '');

        if ($domain === '' || $id === '') {
            return false;
        }

        $this->ensureDomainLoaded($domain, $locale);

        return $this->defines($id, $domain, $locale);
    }

    public function getPreferredLanguage(): string
    {
        return substr((string) request()->getPreferredLanguage((array) app('lang.available')), 0, 2);
    }

    public function onLangChanged(LangChangedEvent $event): void
    {
        $newLang = $event->getNewLang();
        $this->translator->setLocale($newLang);

        if (!isset($this->loadedDomains[$newLang])) {
            $this->importCoreTranslationsForLocale($newLang);
        }

        $this->primaryFallback = LocaleResolver::primaryFallback((array) config('lang.available'), $newLang);
        $this->translator->setFallbackLocales($this->primaryFallback ? [$this->primaryFallback] : []);

        // `br` is Brazilian Portuguese here and Breton to Carbon; `<html lang>` uses the same tag.
        Carbon::setLocale(SeoHead::langTag($newLang));
        CarbonInterval::setLocale(SeoHead::langTag($newLang));
    }

    public function onRoutingStarted(RoutingStartedEvent $routingStartedEvent): void
    {
        if (!app()->getLang()) {
            app()->setLang(config('lang.locale'));
        }

        $this->applyRequestedLangSwitch();
    }

    /**
     * Supports colon placeholders (:name) and percent placeholders (%name%).
     */
    public function trans(string $key, array $replacements = [], ?string $locale = null): string
    {
        $translator = $this->getTranslator();
        $locale ??= $translator->getLocale();

        $extendedReplacements = self::placeholders($replacements);

        if (!str_contains($key, '.')) {
            return PluralForms::render($translator, $key, $extendedReplacements, null, $locale);
        }

        [$domain, $translationKey] = explode('.', $key, 2);

        $this->ensureDomainLoaded($domain, $locale);

        if (
            !$this->defines($translationKey, $domain, $locale)
            && $this->primaryFallback
            && $this->primaryFallback !== $locale
        ) {
            $locale = $this->primaryFallback;
            $this->ensureDomainLoaded($domain, $locale);
        }

        if (!$this->defines($translationKey, $domain, $locale)) {
            return $key;
        }

        $result = PluralForms::render($translator, $translationKey, $extendedReplacements, $domain, $locale);

        if ($this->observer !== null) {
            $this->observe($this->observer, $key, $result, $replacements !== [], $domain, $translationKey, $locale);
        }

        return $result;
    }

    private function defines(string $id, string $domain, string $locale): bool
    {
        if ($this->translator->getCatalogue($locale)->defines($id, $domain)) {
            return true;
        }

        $this->readUnlistedDomain($domain, $locale);

        return $this->translator->getCatalogue($locale)->defines($id, $domain);
    }

    /**
     * A bare key `count` maps to `:count` and `%count%` only; the bare word is never a placeholder.
     * @param array<array-key, mixed> $replacements
     *
     * @return array<string, mixed>
     */
    public static function placeholders(array $replacements): array
    {
        $out = [];
        foreach ($replacements as $rKey => $rValue) {
            if (!is_string($rKey) || $rKey === '') {
                continue;
            }

            // Already a placeholder (`:x`, `%x%`) or a literal token (`{x}`): as given.
            if (preg_match('/^\w+$/', $rKey) !== 1) {
                $out[$rKey] = $rValue;

                continue;
            }

            $out[':' . $rKey] = $rValue;
            $out['%' . $rKey . '%'] = $rValue;
        }

        return $out;
    }

    /** @mago-ignore analysis:invalid-method-access,mixed-method-access */
    private function observe(
        \Closure $observer,
        string $key,
        mixed $result,
        bool $replaced,
        string $domain,
        string $id,
        mixed $locale,
    ): void {
        $template = $replaced ? (string) $this->translator->getCatalogue($locale)->get($id, $domain) : null;
        $observer($key, (string) $result, $template);
    }

    /** @param bool $listed the path comes from the sources manifest: already absolute; a file deleted since reads as an empty domain */
    public function registerResource(string $file, string $locale, string $domain, bool $listed = false): void
    {
        $file = $listed ? $file : $this->fs->normalizeTranslationPath($file);
        if ($file === null) {
            return;
        }

        if (isset($this->loadedFiles[$file])) {
            return;
        }
        $this->loadedFiles[$file] = true;

        $this->translator->addResource('file', $file, $locale, $domain);

        $this->loadedDomains[$locale][$domain] = true;
        $this->domainFileIndex[$locale][$domain] = $file;
    }

    public function flushLocaleCache(string $locale): void
    {
        $this->cache->flushCompiledCatalogue($locale);
        unset($this->loadedDomains[$locale]);
    }

    /**
     * Recompile stale locales at most once per request.
     *
     * @param array<int,string> $locales
     */
    protected function recompileLocalesOnce(array $locales): void
    {
        $recompiled = false;

        foreach ($locales as $locale) {
            if (isset($this->recompiledLocales[$locale])) {
                continue;
            }

            $this->flushLocaleCache($locale);
            $this->recompiledLocales[$locale] = true;
            $recompiled = true;
        }

        // The manifest must learn the recompiled state at once: it is otherwise written only when a
        // worker dies, so on a cold cache every trust window flags the same locale stale again and
        // rewrites the multi-megabyte catalogue (a fresh file each time, invisible to opcache).
        if ($recompiled) {
            $this->cache->persistDiscoveredSources($this->latestDiscoveredFilesByLocale);
        }
    }

    /** @mago-ignore analysis:non-existent-method,invalid-return-statement */
    protected function buildTranslator(string $locale): Translator
    {
        $cacheDir = TranslationCache::catalogueDirectory();

        if (!class_exists('Symfony\\Component\\Config\\ConfigCacheFactory')) {
            $cacheDir = null;
        }

        $this->performance = $cacheDir !== null;

        // Keyed by its source files: a file added later changes the name, so no process reads a stale catalogue.
        $translator = new OverridableTranslator($locale, $cacheDir, is_debug() || is_development(), [
            'files' => TranslationCache::fingerprint($this->sources()),
        ]);
        $translator->addLoader('file', new LangFileLoader());
        $translator->setLocale($locale);

        return $translator;
    }

    protected function importCoreTranslationsForLocale(string $locale): void
    {
        $domains = $this->sources()['core'][$locale] ?? [];

        foreach ($domains as $domainInfo) {
            $this->registerResource($domainInfo['path'], $locale, $domainInfo['domain'], listed: true);
        }
    }

    protected function listenEvents(EventDispatcher $eventDispatcher): void
    {
        $eventDispatcher->addListener(RoutingStartedEvent::NAME, [$this, 'onRoutingStarted']);
        $eventDispatcher->addListener(LangChangedEvent::NAME, [$this, 'onLangChanged']);
    }

    /**
     * Only the query string switches language: a POST field named "lang" must not flip it.
     */
    public function applyRequestedLangSwitch(): void
    {
        $lang = request()->query->get('lang');

        if (LocaleResolver::isValidSwitch($lang, (array) app('lang.available'))) {
            app()->setLang($lang);
            cookie()->set('current_lang', $lang);
            // Routing starts before the session user is known: store it once the response is built.
            events()->addListener(ResponseEvent::NAME, fn() => $this->rememberForUser((string) $lang));
        }
    }

    /** A signed-in visitor's switch is also the language of their e-mails and notifications. */
    private function rememberForUser(string $lang): void
    {
        try {
            $user = user()->getCurrentUser();
            if ($user !== null && $user->locale !== $lang) {
                $user->locale = $lang;
                $user->saveOrFail();
            }
        } catch (Throwable $e) {
            logs()->warning('Could not store the user language: ' . $e->getMessage());
        }
    }
}
