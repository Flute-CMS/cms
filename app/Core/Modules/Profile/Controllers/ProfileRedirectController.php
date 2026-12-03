<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Profile\Controllers;

use Flute\Core\Database\Entities\UserSocialNetwork;
use Flute\Core\Modules\Profile\Events\ProfileSearchEvent;
use Flute\Core\Support\BaseController;
use Flute\Core\Support\FluteRequest;
use Nette\Utils\Validators;
use Symfony\Component\HttpFoundation\Response;

class ProfileRedirectController extends BaseController
{
    public function search(FluteRequest $request, string|int $value): Response
    {
        $redirectUrl = $request->input('else-redirect', null);
        $redirectUrl = is_string($redirectUrl) ? $redirectUrl : null;
        $stringValue = (string) $value;

        if (preg_match('/^\d{1,9}$/', $stringValue) === 1) {
            $fastUser = user()->get((int) $stringValue);
            if ($this->isValidUser($fastUser)) {
                return redirect((string) url(route('profile.show', ['id' => $fastUser->getUrl()])));
            }
        }

        $event = events()->dispatch(new ProfileSearchEvent($stringValue), ProfileSearchEvent::NAME);
        $candidate = $event->getUser();
        $user = $this->isValidUser($candidate) ? $candidate : null;

        if (!$this->isValidUser($user)) {
            $user = $this->onlyOwnerOf($stringValue);
        }

        $safeRedirectUrl = $this->sanitizeRedirectTarget($redirectUrl);

        if ($safeRedirectUrl !== null && empty($user)) {
            return redirect($safeRedirectUrl);
        } elseif (empty($user)) {
            return $this->error(__('def.user_not_found'), 404);
        }

        if (!$this->isValidUser($user)) {
            return $this->error(__('def.user_not_found'), 404);
        }

        if (
            $user->hidden === true
            && !user()->can('admin.users')
            && !user()->can('admin.users.view')
            && $user->id !== user()->id
        ) {
            return $this->error(__('profile.profile_hidden'));
        }

        return redirect((string) url(route('profile.show', ['id' => $user->getUrl()])));
    }

    private function sanitizeRedirectTarget(?string $target): ?string
    {
        if ($target === null) {
            return null;
        }

        $target = (string) preg_replace('/\A[\pZ\pC]+|[\pZ\pC]+\z/u', '', $target);

        if ($target === '') {
            return null;
        }

        if (str_starts_with($target, '//')) {
            return null;
        }

        if (!preg_match('/^[a-zA-Z][a-zA-Z0-9+.-]*:/', $target)) {
            $normalized = ltrim($target, '/');

            return url($normalized === '' ? '/' : $normalized)->get();
        }

        if (!Validators::isUrl($target)) {
            return null;
        }

        $scheme = strtolower((string) parse_url($target, PHP_URL_SCHEME));

        if (!in_array($scheme, ['http', 'https'], true)) {
            return null;
        }

        $targetHost = parse_url($target, PHP_URL_HOST);
        $targetPort = parse_url($target, PHP_URL_PORT);

        $appUrl = config('app.url');
        $appHost = parse_url($appUrl, PHP_URL_HOST);
        $appPort = parse_url($appUrl, PHP_URL_PORT);
        $appScheme = strtolower((string) parse_url($appUrl, PHP_URL_SCHEME));

        if (!is_string($targetHost) || !is_string($appHost)) {
            return null;
        }

        if ($scheme !== $appScheme) {
            return null;
        }

        if (strcasecmp($targetHost, $appHost) !== 0) {
            return null;
        }

        if (
            $this->normalizePort($scheme, is_int($targetPort) ? $targetPort : null) !== $this->normalizePort(
                $appScheme,
                is_int($appPort) ? $appPort : null,
            )
        ) {
            return null;
        }

        return $target;
    }

    private function normalizePort(string $scheme, ?int $port): ?int
    {
        if ($port !== null) {
            return $port;
        }

        return match ($scheme) {
            'http' => 80,
            'https' => 443,
            default => null,
        };
    }

    private function isValidUser(mixed $user): bool
    {
        return (
            $user instanceof \Flute\Core\Database\Entities\User
            && isset($user->id)
            && is_int($user->id)
            && $user->id > 0
        );
    }

    /**
     * Ids of different networks collide (a Discord id can equal a VK id): a value linked to more than one account
     * finds nobody rather than a stranger's profile.
     */
    private function onlyOwnerOf(string $value): ?\Flute\Core\Database\Entities\User
    {
        $owners = [];
        $usable = false;

        foreach (UserSocialNetwork::query()->where('value', $value)->load('user')->limit(10)->fetchAll() as $network) {
            $owner = $network->user ?? null;
            if (!$this->isValidUser($owner)) {
                continue;
            }

            $owners[$owner->id] = $owner;
            $usable = $usable || $this->canUseSocialNetworkForLookup($network);
        }

        return count($owners) === 1 && $usable ? reset($owners) : null;
    }

    private function canUseSocialNetworkForLookup(UserSocialNetwork $network): bool
    {
        if (!$network->hidden) {
            return true;
        }

        $owner = $network->user ?? null;

        return (
            $this->isValidUser($owner)
            && ( user()->can('admin.users') || user()->can('admin.users.view') || $owner->id === user()->id )
        );
    }
}
