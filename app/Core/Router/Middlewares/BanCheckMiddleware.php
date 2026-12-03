<?php

declare(strict_types = 1);

namespace Flute\Core\Router\Middlewares;

use Closure;
use Flute\Core\Api\Http\Middleware\AuthTokenMiddleware;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\UserBlock;
use Flute\Core\Http\ApiActor;
use Flute\Core\Kernel\BlockedAddresses;
use Flute\Core\Support\BaseMiddleware;
use Flute\Core\Support\FluteRequest;
use Flute\Core\Wire\Contracts\SignInSurface;
use Flute\Core\Wire\WireContext;
use Flute\Core\Wire\WireRegistry;

/**
 * A signed-in account, or a request with a valid API token or key, is refused for its own block only. A guest on an address an account with a block in force has
 * used reaches only the routes marked `ban.check:sign-in`, or `/wire` (`ban.check:surface`) for a {@see SignInSurface}.
 */
class BanCheckMiddleware extends BaseMiddleware
{
    public const SIGN_IN = 'sign-in';

    public const SURFACE = 'surface';

    protected const CACHE_TIME = 600;

    public function handle(
        FluteRequest $request,
        Closure $next,
        mixed ...$args,
    ): \Symfony\Component\HttpFoundation\Response {
        if (!is_installed()) {
            return $next($request);
        }

        $reason = $this->refusal($request, $args);
        if ($reason !== null) {
            return $this->error()->forbidden(self::message($reason));
        }

        return $next($request);
    }

    public static function message(string $reason): string
    {
        return __('def.you_are_blocked', [':reason' => $reason]);
    }

    /**
     * The reason of a block in force on an account that used this address, null when there is none.
     */
    public function addressBlockReason(?string $ipAddress): ?string
    {
        if (!$ipAddress) {
            return null;
        }

        $block = $this->resolveIpBlock($ipAddress);

        return $block['blocked'] ? $block['reason'] ?? __('def.unknown_reason') : null;
    }

    /** A block or unblock of the account takes effect on its addresses at once, not when the cached verdict runs out. */
    public static function forgetAddresses(User $user): void
    {
        BlockedAddresses::forget();
        $addresses = db()->select('ip')->from('user_devices')->where('user_id', $user->id)->distinct()->fetchAll();

        foreach (array_column($addresses, 'ip') as $ip) {
            cache()->delete(self::cacheKey((string) $ip));
        }
    }

    /** @param array<mixed> $marks */
    protected function refusal(FluteRequest $request, array $marks): ?string
    {
        // The token middleware before this one already refused a token of a blocked account or of a blocked key owner.
        if (
            $request->attributes->has(ApiActor::REQUEST_ATTRIBUTE)
            || $request->attributes->has(AuthTokenMiddleware::REQUEST_ATTRIBUTE)
        ) {
            return null;
        }

        if ($request->hasAuthenticationCookie() && user()->isLoggedIn()) {
            if (!user()->isBlocked() || user()->can('admin.boss')) {
                return null;
            }

            return user()->getCurrentUser()->getBlockInfo()['reason'] ?? __('def.unknown_reason');
        }

        $reason = $this->addressBlockReason($request->getClientIp());
        if (
            $reason === null
            || in_array(self::SIGN_IN, $marks, true)
            || in_array(self::SURFACE, $marks, true) && self::signInSurface()
        ) {
            return null;
        }

        return $reason;
    }

    private static function signInSurface(): bool
    {
        $id = WireContext::fromRequest()->input('_surface');

        return is_string($id) && app(WireRegistry::class)->get($id) instanceof SignInSurface;
    }

    /** @return array{blocked:bool,reason:?string,until?:?int} */
    protected function resolveIpBlock(string $ipAddress): array
    {
        $cacheKey = self::cacheKey($ipAddress);

        try {
            $verdict = cache()->callback($cacheKey, fn() => $this->lookupIpBlock($ipAddress), self::CACHE_TIME);

            // A block that ran out by itself is not announced: its cached verdict ends with it.
            if (is_int($verdict['until'] ?? null) && $verdict['until'] <= time()) {
                $verdict = $this->lookupIpBlock($ipAddress);
                cache()->set($cacheKey, $verdict, self::CACHE_TIME);
            }

            return $verdict;
        } catch (\Throwable $e) {
            logs('database')->error('IP block lookup failed, letting the request through: ' . $e->getMessage(), [
                'exception' => $e,
            ]);

            return ['blocked' => false, 'reason' => null, 'until' => null];
        }
    }

    /**
     * Any account that used the address and is blocked now bans it, whatever the order of their rows.
     *
     * @return array{blocked:bool,reason:?string,until?:?int}
     */
    protected function lookupIpBlock(string $ipAddress): array
    {
        $block = UserBlock::inForce()
            ->where('user_id', 'IN', db()->select('user_id')->from('user_devices')->where('ip', $ipAddress))
            ->orderBy('id')
            ->fetchOne();

        return (
            $block instanceof UserBlock
                ? ['blocked' => true, 'reason' => $block->reason, 'until' => $block->blockedUntil?->getTimestamp()]
                : ['blocked' => false, 'reason' => null, 'until' => null]
        );
    }

    private static function cacheKey(string $ipAddress): string
    {
        return 'flute.ip_block_info.' . md5($ipAddress);
    }
}
