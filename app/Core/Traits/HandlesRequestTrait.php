<?php

declare(strict_types = 1);

namespace Flute\Core\Traits;

use DI\DependencyException;
use DI\NotFoundException;
use Exception;
use Flute\Core\Cache\CacheMaintenance;
use Flute\Core\Cache\SWRQueue;
use Flute\Core\Debug\Profiler\DevIndicator;
use Flute\Core\Debug\Profiler\Profiler;
use Flute\Core\Debug\Profiler\ProfileSummary;
use Flute\Core\Delivery\DeliveryCheck;
use Flute\Core\Delivery\DeliveryState;
use Flute\Core\Delivery\EarlyHints;
use Flute\Core\Delivery\ServerEnvironment;
use Flute\Core\Events\ResponseEvent;
use Flute\Core\Kernel\PageCacheStore;
use Flute\Core\Kernel\ResponseCompressor;
use Flute\Core\Platform\Services\SiteEnvironment;
use Flute\Core\Router\Contracts\RouterInterface;
use Flute\Core\Support\FluteEventDispatcher;
use Flute\Core\Support\FluteRequest;
use Flute\Core\Template\Precompressed;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

trait HandlesRequestTrait
{
    private ResponseCompressor $responseCompressor;

    private PageCacheStore $pageCacheStore;

    private bool $servedStoredPage = false;

    /** True when the stored copy went out. */
    private function serveStoredPage(): bool
    {
        if (is_cli()) {
            return false;
        }

        try {
            $request = $this->get(FluteRequest::class);
            $response = $this->pageCacheStore->tryServeFront($request);

            if ($response === null) {
                // The page will be rendered: its preloads go out now, ahead of the rest of the boot.
                $this->sendEarlyHints();

                return false;
            }

            $this->responseCompressor->compress($response, $request);
        } catch (Throwable) {
            return false;
        }

        header_remove('X-Powered-By');
        $response->send();

        if (function_exists('fastcgi_finish_request')) {
            @fastcgi_finish_request();
        }

        return $this->servedStoredPage = true;
    }

    private function sendEarlyHints(): void
    {
        try {
            $request = $this->get(FluteRequest::class);
            EarlyHints::send($request, ServerEnvironment::detect($request->server->all()));
        } catch (Throwable) {
            // @mago-expect lint:no-empty-catch-clause — a hint is an optimisation: the page goes out without it.
        }
    }

    /**
     * @throws Exception
     */
    public function runCli(): void
    {
        $console = $this->getConsole();

        $console->run();
    }

    /**
     * @throws DependencyException
     * @throws NotFoundException
     */
    public function run(): void
    {
        if (is_cli()) {
            $this->runCli();

            return;
        }

        if ($this->servedStoredPage) {
            return;
        }

        if (!defined('FLUTE_ROUTER_START')) {
            define('FLUTE_ROUTER_START', microtime(true));
        }

        if (!defined('FLUTE_DB_SETUP_END')) {
            define('FLUTE_DB_SETUP_END', microtime(true));
        }

        // A resident worker skips the boot where a classic request sent them (serveStoredPage()).
        if (defined('FLUTE_WORKER') && FLUTE_WORKER === true) {
            $this->sendEarlyHints();
        }

        $this->bootRequestProviders();

        /** @var RouterInterface $router */
        $router = $this->get(RouterInterface::class);

        $request = $this->get(FluteRequest::class);

        $cachedResponse = $this->pageCacheStore->tryServe($request);
        if ($cachedResponse !== null) {
            $this->recordProfilerToolbar($request, $cachedResponse);
            $this->responseCompressor->compress($cachedResponse, $request);
            header_remove('X-Powered-By');
            $cachedResponse->send();

            if (function_exists('fastcgi_finish_request')) {
                @fastcgi_finish_request();
            }

            return;
        }

        // A publish during dispatch makes this render ineligible for the current cache generation.
        $pageCacheGeneration = is_performance() ? PageCacheStore::generation() : null;
        Precompressed::defer();

        $dispatchResult = $router->dispatch($request);

        if (!defined('FLUTE_DISPATCH_END')) {
            define('FLUTE_DISPATCH_END', microtime(true));
        }

        $res = $this->responseEvent($dispatchResult);

        if (!defined('FLUTE_EVENTS_END')) {
            define('FLUTE_EVENTS_END', microtime(true));
        }

        if (!defined('FLUTE_ROUTER_END')) {
            define('FLUTE_ROUTER_END', microtime(true));
        }

        $this->get(FluteEventDispatcher::class)->saveDeferredListenersToCache();

        if (!defined('FLUTE_DEFERRED_SAVE_END')) {
            define('FLUTE_DEFERRED_SAVE_END', microtime(true));
        }

        $this->pageCacheStore->store($request, $res, $pageCacheGeneration);

        $this->recordProfilerToolbar($request, $res);
        $this->responseCompressor->compress($res, $request);

        // A file answers Range and HEAD itself: an <audio> or <video> cannot seek without a 206.
        if ($res instanceof BinaryFileResponse) {
            $res->prepare($request);
        }

        header_remove('X-Powered-By');

        // A known length lets the client finish while post-response work still holds the connection.
        $content = $res->getContent(); // @mago-expect analysis:non-existent-method,mixed-assignment — Symfony lives in vendor
        // @mago-expect analysis:non-existent-method
        if (is_string($content) && $content !== '' && !$res->headers->has('Transfer-Encoding')) {
            $res->headers->set('Content-Length', (string) strlen($content));
        }

        $res->send();

        if (function_exists('fastcgi_finish_request')) {
            @fastcgi_finish_request();
        }

        // Post-response work must not hold the session lock: the next request would queue behind it.
        if (session_status() === PHP_SESSION_ACTIVE) {
            @session_write_close();
        }

        SWRQueue::run();
        Precompressed::flush();

        // Post-response cache GC for installs without cron: without it expired cache files fill the disk.
        if (function_exists('is_installed') && is_installed()) {
            try {
                CacheMaintenance::runIfDue();
            } catch (Throwable $e) {
                logs()->warning('Post-response cache maintenance failed: ' . $e->getMessage());
            }

            if (DeliveryState::isStale()) {
                try {
                    DeliveryCheck::facts(ServerEnvironment::detect($request->server->all()));
                } catch (Throwable) {
                    // @mago-expect lint:no-empty-catch-clause — the next stale request tries again.
                }
            }

            try {
                SiteEnvironment::rememberWeb($request->server->all());
            } catch (Throwable $e) {
                logs()->warning('Site environment was not collected: ' . $e->getMessage());
            }
        }
    }

    private function recordProfilerToolbar(FluteRequest $request, Response $response): void
    {
        try {
            $path = $request->getPathInfo() ?: '/';
            foreach (['/_debug', '/_dev', '/_profiler'] as $skip) {
                if (str_starts_with($path, $skip)) {
                    return;
                }
            }

            // Collect, store and stamp X-Debug-Token on every dev response so sub-requests are inspectable.
            $profile = Profiler::record($request, $response);
            if ($profile === null) {
                return;
            }

            // Indicator markup only for full-page HTML: injecting into htmx or Wire fragments or JSON corrupts them.
            if ($request->headers->has('HX-Request') || $path === '/wire') {
                return;
            }
            $contentType = (string) $response->headers->get('Content-Type', 'text/html');
            if ($contentType !== '' && !str_contains($contentType, 'text/html')) {
                return;
            }

            $content = $response->getContent();
            if (!is_string($content)) {
                return;
            }

            $pos = strripos($content, '</body>');
            if ($pos === false) {
                return;
            }

            $indicator = DevIndicator::render(ProfileSummary::of($profile));

            $response->setContent(substr($content, 0, $pos) . $indicator . substr($content, $pos));
        } catch (Throwable) {
            // @mago-expect lint:no-empty-catch-clause — debug tooling must never break a response.
        }
    }

    /**
     * @throws DependencyException
     * @throws NotFoundException
     */
    protected function responseEvent(Response $response): Response
    {
        return $this
            ->get(EventDispatcher::class)
            ->dispatch(new ResponseEvent($response), ResponseEvent::NAME)
            ->getResponse();
    }
}
