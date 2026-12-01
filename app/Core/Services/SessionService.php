<?php

declare(strict_types = 1);

namespace Flute\Core\Services;

use Flute\Core\Cache\SWRQueue;
use Flute\Core\Modules\Translation\Events\LangChangedEvent;
use Flute\Core\Support\FluteRequest;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\Session\Flash\FlashBag;
use Symfony\Component\HttpFoundation\Session\Flash\FlashBagInterface;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\SessionBagInterface;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Symfony\Component\HttpFoundation\Session\Storage\MetadataBag;
use Symfony\Component\HttpFoundation\Session\Storage\NativeSessionStorage;

class SessionService implements SessionInterface
{
    private const IDLE_LIFETIME = 10800;

    private Session $session;

    private array $cookieOptions = [];

    private ?FluteRequest $request;

    /** Session storage in use, see getDriver(). */
    private string $driver = 'file';

    /**
     * Set only by close() — the explicit "this request is done with the session"
     * call long-lived streams make up front. Re-opening would re-acquire the
     * session file lock and hold it until the response ends, freezing every other
     * request from that browser. A plain save() does not latch it.
     */
    private bool $closed = false;

    /**
     * Attributes as they were at close(). Symfony re-starts a saved session on
     * the next read (and takes the file lock again), so after close() every
     * accessor answers from this copy instead of touching the session.
     *
     * @var array<string, mixed>
     */
    private array $closedData = [];

    public function __construct(EventDispatcher $eventDispatcher, ?FluteRequest $request = null)
    {
        $this->request = $request;
        $this->cookieOptions = $this->buildCookieOptions();
        $this->applyCookieConfiguration();

        $this->session = $this->createSession();
        $this->setSessionLanguage();

        $this->listen($eventDispatcher);

        $this->releaseForPrefetch();
    }

    /**
     * A prefetch only reads state (its cookies are dropped, see HeadersListener).
     * Read the session and release the lock at once: with the native file handler
     * a burst of hover/viewport prefetches otherwise holds the browser's session
     * file for their whole render, and the real navigation queues behind them in
     * whichever provider touches the session first (UIKit's template boot).
     */
    private function releaseForPrefetch(): void
    {
        // Not $this->request: the container leaves that optional argument null.
        $request = request();

        if (!$request->isPrefetch() || !$request->isMethodSafe()) {
            return;
        }

        if ($request->hasSessionCookie()) {
            $this->session->start();
        }

        $this->close();
    }

    public function listen(EventDispatcher $eventDispatcher): void
    {
        $eventDispatcher->addListener(LangChangedEvent::NAME, [$this, 'onLangChanged']);
    }

    /**
     * @param LangChangedEvent $event The LangChangedEvent instance.
     */
    public function onLangChanged(LangChangedEvent $event): void
    {
        $this->set('lang', $event->getNewLang());
    }

    public function getFlashBag(): FlashBagInterface
    {
        // The Symfony session would re-start (and re-lock) on bag access after close().
        return $this->closed ? new FlashBag() : $this->session->getFlashBag();
    }

    public function start(): bool
    {
        if ($this->closed) {
            return false;
        }

        if (!$this->session->isStarted()) {
            // Another SessionService in this process already owns PHP's session — it
            // happens in worker mode when an instance built during boot outlives the
            // pass. Hand the session over instead of letting Symfony throw
            // "already started by PHP"; both instances read the same id from the cookie.
            if (session_status() === PHP_SESSION_ACTIVE) {
                @session_write_close();
            }

            $this->applyCookieConfiguration();
            $started = $this->session->start();
        } else {
            $started = true;
        }

        return $started;
    }

    public function set(string $name, mixed $value): void
    {
        if ($this->closed) {
            $this->closedData[$name] = $value;

            return;
        }

        $this->session->set($name, $value);
    }

    public function get(string $name, mixed $default = null): mixed
    {
        if ($this->closed) {
            return array_key_exists($name, $this->closedData) ? $this->closedData[$name] : $default;
        }

        if ($this->nothingStored()) {
            return $default;
        }

        return $this->session->get($name, $default);
    }

    /**
     * A visitor who sent no session cookie has nothing stored. Reading must not start a session for them:
     * a started session puts Set-Cookie on the response, which keeps every guest page out of the page cache.
     */
    private function nothingStored(): bool
    {
        return !$this->session->isStarted() && !request()->cookies->has($this->session->getName());
    }

    public function all(): array
    {
        if ($this->closed) {
            return $this->closedData;
        }

        return $this->nothingStored() ? [] : $this->session->all();
    }

    /**
     * @param string $name The name of the session variable.
     * @return bool True if the session variable exists, false otherwise.
     */
    public function has(string $name): bool
    {
        if ($this->closed) {
            return array_key_exists($name, $this->closedData);
        }

        return !$this->nothingStored() && $this->session->has($name);
    }

    /**
     * Remove a session variable.
     *
     * @param string $name The name of the session variable.
     */
    public function remove(string $name): mixed
    {
        if ($this->closed) {
            $value = $this->closedData[$name] ?? null;
            unset($this->closedData[$name]);

            return $value;
        }

        return $this->session->remove($name);
    }

    public function clear(): void
    {
        $this->session->clear();
    }

    public function getId(): string
    {
        return $this->session->getId();
    }

    public function setId(string $id): void
    {
        $this->session->setId($id);
    }

    public function getName(): string
    {
        return $this->session->getName();
    }

    public function setName(string $name): void
    {
        $this->session->setName($name);
    }

    /**
     * Invalidate the session.
     */
    public function invalidate(?int $lifetime = null): bool
    {
        return $this->session->invalidate($lifetime);
    }

    /**
     * Migrate the session to a new session ID.
     */
    public function migrate(bool $destroy = false, ?int $lifetime = null): bool
    {
        return $this->session->migrate($destroy, $lifetime);
    }

    public function save(): void
    {
        if ($this->closed) {
            return;
        }

        $this->session->save();
    }

    /**
     * Flush and release the session lock for the rest of this request. Long-lived
     * streams call this before their first byte: every other request from the same
     * browser stays blocked on the session file until the stream ends otherwise.
     * Data written before the call stays readable in memory; later writes are not
     * persisted.
     */
    public function close(): void
    {
        if ($this->closed) {
            return;
        }

        $this->closed = true;

        if ($this->session->isStarted()) {
            $this->closedData = $this->session->all();
            $this->session->save();
        } elseif (session_status() === PHP_SESSION_ACTIVE) {
            @session_write_close();
        }
    }

    /**
     * True once close() ran: the data is still readable in memory, but the
     * session must not be re-opened for the rest of this request.
     */
    public function isClosed(): bool
    {
        return $this->closed;
    }

    /**
     * Replace session attributes.
     */
    public function replace(array $attributes): void
    {
        $this->session->replace($attributes);
    }

    public function isStarted(): bool
    {
        return $this->session->isStarted();
    }

    public function registerBag(SessionBagInterface $bag): void
    {
        $this->session->registerBag($bag);
    }

    public function getBag(string $name): SessionBagInterface
    {
        return $this->session->getBag($name);
    }

    public function getMetadataBag(): MetadataBag
    {
        return $this->session->getMetadataBag();
    }

    protected function setSessionLanguage(): void
    {
        $availableLanguages = app('lang.available');
        $defaultLanguage = app('lang.locale');
        $currentCookieLang = cookie()->get('current_lang');
        if (cookie()->has('current_lang') && in_array($currentCookieLang, (array) $availableLanguages, true)) {
            $lang = $currentCookieLang;
        } else {
            $lang = in_array($defaultLanguage, (array) $availableLanguages, true)
                ? $defaultLanguage
                : substr((string) request()->getPreferredLanguage((array) $availableLanguages), 0, 2);
        }

        app()->setLang($lang);
    }

    /**
     * The storage actually in use: 'redis', 'memcached' or 'file'. Diagnostics
     * report this, not the configured wish.
     */
    public function getDriver(): string
    {
        return $this->driver;
    }

    private function createSession(): Session
    {
        [$this->driver, $handler] = SessionHandlerResolver::resolve(
            (string) config('app.session.driver', 'auto'),
            (string) config('cache.driver', 'file'),
            config('cache.client'),
            (string) ( config('app.session.redis_prefix') ?? config('cache.namespace', 'flute') . '_sess:' ),
            $this->savePath(),
        );

        // Symfony stamps `_sf2_meta` every second by default, which changes the data
        // on every request and defeats lazy_write. Nothing here reads that stamp.
        $storage = new NativeSessionStorage(['gc_probability' => 0], $handler, new MetadataBag('_sf2_meta', 86_400));

        // `gc_probability` 0: PHP would collect old sessions inside session_start(): one visitor in a hundred waits for a scan
        // of every session file. The same odds, after the response is sent — and at most once in ten minutes: on a
        // busy site one request in a hundred is a scan of every session file several times a second.
        if (random_int(1, 100) === 1) {
            $stamp = $this->savePath() . '/.gc';

            SWRQueue::queue('session.gc', static function () use ($handler, $stamp): void {
                if ((int) @filemtime($stamp) > ( time() - 600 )) {
                    return;
                }

                @touch($stamp);
                $handler->gc((int) ini_get('session.gc_maxlifetime'));
            });
        }

        return new Session($storage);
    }

    private function savePath(): string
    {
        return rtrim((string) ( config('app.session.save_path') ?: storage_path('framework/sessions') ), '/\\');
    }

    /**
     * Configure cookie and session parameters with secure defaults.
     */
    private function applyCookieConfiguration(): void
    {
        // PHP refuses both calls below once a session is active and raises a warning
        // the error handler turns into an exception. Reachable whenever one process
        // serves several requests (FrankenPHP workers), where an already-started
        // session is normal rather than a bug.
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $options = $this->cookieOptions;
        $this->applyStorageConfiguration($options);

        session_set_cookie_params([
            'lifetime' => $options['lifetime'],
            'path' => $options['path'],
            'domain' => $options['domain'],
            'secure' => $options['secure'],
            'httponly' => $options['httponly'],
            'samesite' => $options['samesite'],
        ]);

        if (!empty($options['name'])) {
            session_name($options['name']);
        }
    }

    /**
     * Align GC (file sessions) and TTL (Redis/Memcached) with the auth lifetime.
     */
    private function applyStorageConfiguration(array $options): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        ini_set('session.gc_maxlifetime', (string) $this->resolveGcMaxLifetime((int) $options['lifetime']));
    }

    private function resolveGcMaxLifetime(int $sessionLifetime): int
    {
        if ($sessionLifetime > 0) {
            return $sessionLifetime;
        }

        // A long sign-in is the remember token's job; a plain session ends when the browser closes or sits idle.
        return max(self::IDLE_LIFETIME, (int) ini_get('session.gc_maxlifetime'));
    }

    private function buildCookieOptions(): array
    {
        $sessionConfig = (array) config('app.session', []);
        $appUrl = config('app.url');
        $appScheme = $appUrl ? parse_url($appUrl, PHP_URL_SCHEME) : null;

        $secureFlag = $sessionConfig['secure'] ?? null;
        $secure = is_bool($secureFlag)
            ? $secureFlag
            : ( $this->request?->isSecure() ?? false ) || $appScheme === 'https';

        $sameSite = $this->normalizeSameSite($sessionConfig['same_site'] ?? 'Lax');
        if ($sameSite === 'None') {
            $secure = true;
        }

        $name = $sessionConfig['name'] ?? 'flute_session';
        $name = is_string($name) && preg_match('/^[A-Za-z0-9,-]+$/', $name) ? $name : 'flute_session';

        $path = $sessionConfig['path'] ?? '/';
        $path = is_string($path) && $path !== '' ? $path : '/';

        $domain = $sessionConfig['domain'] ?? null;
        $domain = is_string($domain) && $domain !== '' ? $domain : null;

        $lifetime = $sessionConfig['lifetime'] ?? 0;
        $lifetime =
            ( is_int($lifetime) || is_string($lifetime) && ctype_digit($lifetime) ) && (int) $lifetime > 0
                ? (int) $lifetime
                : 0;

        return [
            'name' => $name,
            'lifetime' => $lifetime,
            'path' => $path,
            'domain' => $domain,
            'secure' => $secure,
            'httponly' => is_bool($sessionConfig['http_only'] ?? null) ? $sessionConfig['http_only'] : true,
            'samesite' => $sameSite,
        ];
    }

    private function normalizeSameSite(mixed $sameSite): string
    {
        if (!is_string($sameSite)) {
            return 'Lax';
        }

        foreach (['Lax', 'Strict', 'None'] as $allowed) {
            if (strcasecmp($sameSite, $allowed) === 0) {
                return $allowed;
            }
        }

        return 'Lax';
    }
}
