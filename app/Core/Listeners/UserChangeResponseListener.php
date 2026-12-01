<?php

declare(strict_types = 1);

namespace Flute\Core\Listeners;

use Flute\Core\Database\Entities\User;
use Flute\Core\Events\ResponseEvent;
use Flute\Core\Events\UserChangedEvent;
use Symfony\Component\HttpFoundation\Response;

class UserChangeResponseListener
{
    private static ?User $changedUser = null;

    public static function onUserChanged(UserChangedEvent $event): void
    {
        self::$changedUser = $event->getUser();
    }

    public static function onResponse(ResponseEvent $event): void
    {
        if (!self::$changedUser) {
            return;
        }

        $response = $event->getResponse();
        self::addUserChangeTrigger($response, self::$changedUser);
        self::$changedUser = null;
    }

    private static function addUserChangeTrigger(Response $response, User $user): void
    {
        $userData = [
            'id' => $user->id,
            'name' => $user->name ?? '',
            'avatar' => $user->getAvatarUrl(),
            'banner' => $user->banner ?? '',
            'balance' => $user->balance,
            'uri' => $user->uri ?? '',
            'email' => $user->email ?? '',
        ];

        $userData['online'] = $user->isOnline();

        // Appearance, so open pages can repaint avatars/frames/cards without a reload.
        $userData['frame'] = $user->getAvatarFrame() ?? '';
        $userData['effect'] = $user->getProfileEffectUrl() ?? '';
        $effectSpec = $user->getProfileEffectSpec();
        $userData['effectFx'] = $effectSpec === null ? '' : (string) json_encode($effectSpec, JSON_UNESCAPED_SLASHES);
        $userData['profileFrame'] = $user->getProfileFrame() ?? '';
        $userData['nickStyle'] = $user->getNicknameStyleClass();
        $userData['themeStyle'] = $user->getProfileThemeStyle();
        $userData['autoSource'] = self::autoColorSource($user);
        $userData['bannerUrl'] = self::ownBannerUrl($user);

        $triggerData = json_encode(['user-change' => $userData], JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);

        if ($response->headers->has('HX-Trigger')) {
            $existingTrigger = $response->headers->get('HX-Trigger');

            $existingData = json_decode($existingTrigger, true);

            if (is_array($existingData)) {
                $existingData['user-change'] = $userData;
                $triggerData = json_encode($existingData, JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
            }
        }

        $response->headers->set('HX-Trigger', $triggerData);
    }

    /** Image the "auto" profile colour is sampled from: own banner, else own avatar, else '' (theme accent). */
    private static function autoColorSource(User $user): string
    {
        $banner = self::ownBannerUrl($user);
        if ($banner !== '') {
            return $banner;
        }

        $avatar = (string) ( $user->avatar ?? '' );
        if ($avatar !== '' && $avatar !== (string) config('profile.default_avatar', 'assets/img/no_avatar.webp')) {
            return $user->getAvatarUrl();
        }

        return '';
    }

    /** Absolute URL of the user's own banner; '' for none/default. */
    private static function ownBannerUrl(User $user): string
    {
        $banner = (string) ( $user->banner ?? '' );

        return $banner !== '' && $banner !== (string) config('profile.default_banner', 'assets/img/no_banner.webp')
            ? (string) asset($banner)
            : '';
    }
}
