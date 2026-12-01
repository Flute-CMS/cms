<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Profile\Middlewares;

use Closure;
use Flute\Core\Support\BaseMiddleware;
use Flute\Core\Support\FluteRequest;

class UserExistsMiddleware extends BaseMiddleware
{
    public function handle(
        FluteRequest $request,
        Closure $next,
        mixed ...$args,
    ): \Symfony\Component\HttpFoundation\Response {
        $profileId = $this->normalizeProfileIdentifier($request->input('id'));
        if ($profileId === null) {
            return $this->error()->notFound();
        }

        // The same read the profile controller makes next: it takes the account from the request's cache.
        $found = is_int($profileId) ? user()->get($profileId) : user()->getByRoute($profileId);

        if (empty($found)) {
            return $this->error()->notFound();
        }

        if (
            $found->hidden === true
            && (
                !user()->isLoggedIn()
                || !user()->can('admin.users')
                && !user()->can('admin.users.view')
                && user()->id !== $found->id
            )
        ) {
            return $this->error()->custom(__('profile.profile_hidden'), 404);
        }

        return $next($request);
    }

    protected function normalizeProfileIdentifier(mixed $profileId): int|string|null
    {
        if (is_int($profileId)) {
            return $profileId > 0 ? $profileId : null;
        }

        if (!is_string($profileId)) {
            return null;
        }

        $profileId = trim($profileId);
        if ($profileId === '') {
            return null;
        }

        if (ctype_digit($profileId)) {
            $id = (int) $profileId;

            return $id > 0 ? $id : null;
        }

        return $profileId;
    }
}
