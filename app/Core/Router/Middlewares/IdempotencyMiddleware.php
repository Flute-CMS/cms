<?php

declare(strict_types = 1);

namespace Flute\Core\Router\Middlewares;

use Closure;
use Flute\Core\Api\Envelope\ApiResponse;
use Flute\Core\Api\Exceptions\ApiException;
use Flute\Core\Api\GameLink\LinkGuard;
use Flute\Core\Cache\Contracts\CacheInterface;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Http\ApiActor;
use Flute\Core\Resilience\Locks;
use Flute\Core\Support\BaseMiddleware;
use Flute\Core\Support\FluteRequest;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

/**
 * Idempotency-Key middleware for the API.
 *
 * INERT by default: it only does anything when a route opts in (attach the
 * `idempotency` alias to a route/group) AND the inbound request carries an
 * "Idempotency-Key" header on an unsafe method (POST/PUT/PATCH/DELETE). With
 * no header — or on a safe method — the request passes straight through with
 * zero behaviour change, exactly like the unattached default.
 *
 * Contract:
 *  - FIRST request for a key: run the handler, then cache
 *    {status, headers-subset, body} under the key for `api.idempotency_ttl`s.
 *  - REPLAY (same key + same fingerprint): return the stored response verbatim
 *    plus header "Idempotent-Replay: true"; the handler does NOT re-run.
 *  - REUSED key + DIFFERENT fingerprint (body/method/path/actor mismatch):
 *    409 conflict via the JSON error-envelope (the site's error page for a plain form).
 *  - Only answers below 400 are stored: a refused request changed nothing and runs again.
 *  - In-flight: an exclusive per-scope lock ({@see Locks}: shared by every host
 *    on a Redis cache, one host otherwise), held across the handler, guards
 *    against two concurrent requests with the same key both executing — the
 *    second gets 409 "request in progress".
 *  - Fail-soft: if the cache READ is unavailable the request proceeds WITHOUT
 *    idempotency (never breaks the API). The in-flight lock, however, fails
 *    SAFE: a request that cannot take the lock is rejected with 409 rather than
 *    risk a double-execution.
 *
 * The fingerprint binds key+method+path+body-hash+actor so that replaying the
 * same key with a different payload is rejected rather than silently served the
 * old response.
 */
class IdempotencyMiddleware extends BaseMiddleware
{
    public const HEADER = 'Idempotency-Key';
    public const REPLAY_HEADER = 'Idempotent-Replay';

    /** Hidden field an HTML form carries the key in: a plain form cannot set a header. */
    public const FIELD = '_idempotency_key';

    /** Cache key namespace for stored responses. */
    // No ':' — PSR-6 reserves it; the pool rejected every key and idempotency silently never engaged.
    private const STORE_PREFIX = 'idem.resp.';

    public const LOCK_PREFIX = 'idem.';

    /** A worker that died mid-request frees its key after this long. */
    private const IN_FLIGHT_TTL = 120;

    /** Methods whose effects we deduplicate. Safe methods are never touched. */
    private const UNSAFE_METHODS = ['POST', 'PUT', 'PATCH', 'DELETE'];

    /** Max accepted Idempotency-Key length (DoS guard for the cache key). */
    private const MAX_KEY_LENGTH = 255;

    /**
     * Response headers worth replaying. We deliberately keep this tight:
     * content negotiation + correlation, never hop-by-hop or auth headers.
     *
     * @var array<int, string>
     */
    private const REPLAYABLE_HEADERS = ['Content-Type', 'X-Request-Id', 'Location'];

    /** A larger answer is not kept: its repeat runs the handler again. */
    private const MAX_STORED_BODY = 1_048_576;

    /** A guest mints sessions and keys at will: what it may leave behind is smaller and shorter-lived. */
    private const GUEST_MAX_STORED_BODY = 65_536;

    private const GUEST_TTL = 3600;

    private ?CacheInterface $cache;

    private ?bool $enabledOverride;

    private ?int $ttlOverride;

    /** Every argument is for tests: the cache defaults to `cache()`, the other two to the `api.idempotency_*` config. */
    public function __construct(?CacheInterface $cache = null, ?bool $enabled = null, ?int $ttl = null)
    {
        $this->cache = $cache ?? $this->resolveCache();
        $this->enabledOverride = $enabled;
        $this->ttlOverride = $ttl;
    }

    public function handle(FluteRequest $request, Closure $next, mixed ...$args): Response
    {
        if (!$this->isEnabled()) {
            return $next($request);
        }

        $method = strtoupper($request->getMethod());
        if (!in_array($method, self::UNSAFE_METHODS, true)) {
            return $next($request);
        }

        $key = $this->extractKey($request);
        if ($key === null) {
            return $next($request);
        }

        $cache = $this->cache;
        if (!$cache instanceof CacheInterface) {
            $this->warn('IdempotencyMiddleware: cache unavailable; proceeding without idempotency.');

            return $next($request);
        }

        $actor = $this->actorIdentity($request);
        if ($actor === null) {
            // Nobody to scope the answer by: one shared scope would hand a visitor another's answer.
            return $next($request);
        }

        $fingerprint = $this->fingerprint($key, $method, $request, $actor);
        // Scope storage by actor so two API keys reusing the same client-chosen
        // Idempotency-Key value never collide into a false conflict.
        $scope = hash('sha256', $actor . "\0" . $key);
        $storeKey = self::STORE_PREFIX . $scope;

        $replayIfStored = function () use ($cache, $storeKey, $fingerprint, $request): ?Response {
            try {
                $stored = $cache->get($storeKey);
            } catch (Throwable $e) {
                $this->warn('IdempotencyMiddleware: cache read failed; proceeding without idempotency.', $e);

                return null;
            }

            if (is_array($stored) && isset($stored['fingerprint'])) {
                return hash_equals((string) $stored['fingerprint'], $fingerprint)
                    ? $this->replay($stored)
                    : $this->conflict(__('def.idempotency_key_reuse'), $request);
            }

            return null;
        };

        if (( $hit = $replayIfStored() ) !== null) {
            return $hit;
        }

        // No stored response yet — claim an atomic in-flight lock for the whole
        // request. has()+set() on the cache is NOT atomic, so two concurrent
        // first-requests would both slip through.
        $lock = Locks::acquire(self::LOCK_PREFIX . $scope, self::IN_FLIGHT_TTL);

        if ($lock === null) {
            // Lock is held by a concurrent request (or the lock dir is unusable).
            // Re-read the store first: the first request may have just finished,
            // in which case we replay rather than 409.
            if (( $hit = $replayIfStored() ) !== null) {
                return $hit;
            }

            return $this->conflict(__('def.idempotency_in_progress'), $request);
        }

        try {
            // Re-check inside the lock: the first request may have completed
            // between our store miss above and acquiring the lock.
            if (( $hit = $replayIfStored() ) !== null) {
                return $hit;
            }

            $response = $next($request);
            $this->store($cache, $storeKey, $fingerprint, $response, str_starts_with($actor, 'session:'));

            return $response;
        } finally {
            $lock->release();
        }
    }

    /** Lets ops switch the feature off on routes that already carry it. */
    protected function isEnabled(): bool
    {
        if ($this->enabledOverride !== null) {
            return $this->enabledOverride;
        }

        return (bool) config('api.idempotency_enabled', true);
    }

    protected function ttl(): int
    {
        $ttl = $this->ttlOverride ?? (int) config('api.idempotency_ttl', 86400);

        return $ttl > 0 ? $ttl : 86400;
    }

    /**
     * Read + validate the key: the Idempotency-Key header, else the form field (the header wins
     * when both are sent). Null when absent or
     * malformed (malformed is treated as absent → passthrough, never a hard
     * error, to avoid surprising existing clients).
     */
    protected function extractKey(FluteRequest $request): ?string
    {
        $raw = $request->headers->get(self::HEADER) ?? $request->request->get(self::FIELD);
        if (!is_string($raw)) {
            return null;
        }

        $key = trim($raw);
        if ($key === '' || strlen($key) > self::MAX_KEY_LENGTH) {
            return null;
        }

        return $key;
    }

    protected function fingerprint(string $key, string $method, FluteRequest $request, string $actor): string
    {
        // A multipart form has no raw body: its fields and files are the body.
        $files = [];
        $uploads = $request->files->all();
        array_walk_recursive($uploads, static function (mixed $file) use (&$files): void {
            if ($file instanceof UploadedFile) {
                $files[] = [
                    $file->getClientOriginalName(),
                    $file->getSize(),
                    @hash_file('sha256', $file->getPathname()),
                ];
            }
        });
        $bodyHash = hash(
            'sha256',
            $request->getContent() . "\0" . serialize($request->request->all()) . "\0" . serialize($files),
        );

        return hash('sha256', implode("\0", [
            $key,
            $method,
            $request->getPathInfo(),
            (string) $request->getQueryString(),
            $bodyHash,
            $actor,
        ]));
    }

    /**
     * Scope idempotency to the acting API key when present, so two different
     * keys cannot collide on a shared client-chosen Idempotency-Key value.
     */
    protected function actorIdentity(FluteRequest $request): ?string
    {
        $actor = $request->attributes->get(ApiActor::REQUEST_ATTRIBUTE);
        if ($actor instanceof ApiActor) {
            return 'key:' . $actor->keyId;
        }

        // Runs before the controller authenticates: scope by the presented bearer
        // so two credentials never share a key space.
        $bearer = $request->getAuthorizationBearerToken();
        if (is_string($bearer) && $bearer !== '') {
            return 'bearer:' . hash('sha256', $bearer);
        }

        // A game server is authenticated by the `link` middleware first; its key id is no
        // secret, so the scope is the server it proved to be.
        $server = $request->attributes->get(LinkGuard::ATTRIBUTE);
        if ($server instanceof Server) {
            return 'server:' . $server->id;
        }

        return $this->sessionIdentity();
    }

    /**
     * The key is chosen by the client, so without the person in the scope one signed-in
     * user who learns another's key is served that user's stored answer.
     */
    protected function sessionIdentity(): ?string
    {
        try {
            if (user()->isLoggedIn()) {
                return 'user:' . user()->id;
            }

            $session = (string) session()->getId();

            return $session !== '' ? 'session:' . $session : null;
        } catch (Throwable) {
            return null;
        }
    }

    protected function store(
        CacheInterface $cache,
        string $storeKey,
        string $fingerprint,
        Response $response,
        bool $guest = false,
    ): void {
        // Only what was done is repeated. A refusal (4xx: a form to correct, no money yet) changed
        // nothing, so the corrected request with the same key runs; a server error is no outcome at all.
        // A streamed or file answer has no body to keep (false): stored, it would replay as an empty page.
        $body = $response->getContent();
        $limit = $guest ? self::GUEST_MAX_STORED_BODY : self::MAX_STORED_BODY;
        if ($response->getStatusCode() >= 400 || !is_string($body) || strlen($body) > $limit) {
            return;
        }

        $headers = [];
        foreach (self::REPLAYABLE_HEADERS as $name) {
            $value = $response->headers->get($name);
            if ($value !== null) {
                $headers[$name] = $value;
            }
        }

        $snapshot = [
            'fingerprint' => $fingerprint,
            'status' => $response->getStatusCode(),
            'headers' => $headers,
            'body' => $body,
        ];

        try {
            $cache->set($storeKey, $snapshot, $guest ? min($this->ttl(), self::GUEST_TTL) : $this->ttl());

            // @mago-expect lint:no-empty-catch-clause — a failed store only
            // means a future replay re-runs the handler; never break this call.
        } catch (Throwable) {
        }
    }

    /**
     * Rebuild a Response from the stored snapshot and tag it as a replay.
     *
     * @param array<string, mixed> $stored
     */
    protected function replay(array $stored): Response
    {
        $status = (int) ( $stored['status'] ?? 200 );
        $body = (string) ( $stored['body'] ?? '' );
        $headers = is_array($stored['headers'] ?? null) ? $stored['headers'] : [];

        $response = new Response($body, $status);
        foreach ($headers as $name => $value) {
            if (is_string($name)) {
                $response->headers->set($name, (string) $value);
            }
        }

        $response->headers->set(self::REPLAY_HEADER, 'true');

        return $response;
    }

    /**
     * 409 in the standard `{data, meta, errors}` envelope, built directly so an API client always gets JSON.
     * A plain form still gets the site's error page.
     */
    protected function conflict(string $message, FluteRequest $request): Response
    {
        if (!$request->headers->has(self::HEADER) && !$request->expectsJson() && !$request->isAjax()) {
            throw new HttpException(409, $message);
        }

        $envelope = ApiResponse::fromException(ApiException::idempotencyConflict($message));

        return new JsonResponse($envelope->toArray(), $envelope->status);
    }

    protected function resolveCache(): ?CacheInterface
    {
        if (!function_exists('cache')) {
            return null;
        }

        try {
            $cache = cache();

            return $cache instanceof CacheInterface ? $cache : null;
        } catch (Throwable) {
            return null;
        }
    }

    protected function warn(string $message, ?Throwable $e = null): void
    {
        if (!function_exists('logs')) {
            return;
        }

        try {
            $context = $e !== null ? ['exception' => $e->getMessage()] : [];
            logs()->warning($message, $context);

            // @mago-expect lint:no-empty-catch-clause — logging must never
            // itself break the request path.
        } catch (Throwable) {
        }
    }
}
