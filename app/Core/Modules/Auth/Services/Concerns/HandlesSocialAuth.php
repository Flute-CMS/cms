<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Auth\Services\Concerns;

use DateTimeImmutable;
use Exception;
use Flute\Core\Auth\SocialTokens;
use Flute\Core\Authorization\ElevationService;
use Flute\Core\Database\Entities\SocialNetwork;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\UserSocialNetwork;
use Flute\Core\Exceptions\NeedRegistrationException;
use Flute\Core\Exceptions\SocialBindException;
use Flute\Core\Modules\Auth\Events\SocialProviderAddedEvent;
use Flute\Core\Modules\Auth\Events\UserRegisteredEvent;
use Flute\Core\Router\Middlewares\BanCheckMiddleware;
use Flute\Core\Services\DiscordService;
use Hybridauth\Adapter\AdapterInterface;
use Hybridauth\User\Profile;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Throwable;

trait HandlesSocialAuth
{
    use KnowsSpokenLocale;

    /**
     * @throws Exception
     */
    public function authenticateWithRegister(string $providerName): User
    {
        $social = $this->retrieveSocialNetwork($this->normalizeProviderName($providerName));

        $this->ensureRegistrationAllowed($social);

        $authData = $this->authenticate($providerName);

        $authData['adapter']->disconnect();

        try {
            $authData['adapter']->getStorage()->clear();
        } catch (Throwable $e) {
            logs()->warning($e);
        }

        $link = $this->findSocialLink($authData['profile'], $social['entity']->key);
        $elevation = app(ElevationService::class);

        if ($link !== null) {
            $existingUser = $link->user;
            $this->updateAvatarFromProfileIfNeeded($existingUser, $authData['profile']);
            $this->updateBannerFromProfileIfNeeded($existingUser, $authData['profile']);
            $elevation->rememberSocialSignIn($existingUser->id, !$link->linkedSignedIn());

            return $existingUser;
        }

        $elevation->rememberSocialSignIn(0, false);

        // An address banned for another account signs in to existing accounts only.
        $banned = app(BanCheckMiddleware::class)->addressBlockReason(request()->getClientIp());
        if ($banned !== null) {
            throw new AccessDeniedHttpException(BanCheckMiddleware::message($banned));
        }

        if ($this->requiresAdditionalRegistration()) {
            throw new NeedRegistrationException($authData['profile'], $social['entity']);
        }

        $user = $this->registerNewUser($authData['profile'], $social['entity']);
        // A concurrent request may have attached this identity first: what it left decides.
        $link = $this->findSocialLink($authData['profile'], $social['entity']->key);
        $elevation->rememberSocialSignIn($user->id, $link !== null && !$link->linkedSignedIn());

        return $user;
    }

    /**
     * The account link of the identity the provider just named, for a sign-in that changes no account; null when
     * no account has it.
     *
     * @throws Exception
     */
    public function signedInLink(string $providerName): ?UserSocialNetwork
    {
        $social = $this->retrieveSocialNetwork($this->normalizeProviderName($providerName));
        $authData = $this->authenticate((string) $social['entity']->key);
        $authData['adapter']->disconnect();

        return $this->findSocialLink($authData['profile'], $social['entity']->key);
    }

    /**
     * @throws Exception
     * @return array{profile: Profile, adapter: AdapterInterface, tokens: array<string, mixed>}
     */
    public function authenticate(string $providerName, bool $bind = false): array
    {
        $this->initializeHybridAuth($providerName, $bind);

        try {
            $adapter = $this->hybridauth->authenticate($this->normalizeProviderName($providerName));

            try {
                $userProfile = $adapter->getUserProfile();
            } catch (\Hybridauth\Exception\UnexpectedApiResponseException $e) {
                try {
                    $adapter->getStorage()->clear();
                } catch (Throwable $inner) {
                    logs()->warning($inner);
                }

                try {
                    $adapter->disconnect();
                } catch (Throwable $inner) {
                    logs()->warning($inner);
                }

                throw $e;
            }
        } catch (\Hybridauth\Exception\UnexpectedApiResponseException $e) {
            logs()->warning('Social authenticate UnexpectedApiResponseException: ' . $e->getMessage());

            throw $e;
        }

        // Read before the adapters are cleared below.
        $tokens = $adapter->getAccessToken();
        $this->clearAuthData();

        if (!$userProfile) {
            throw new Exception('Failed to load user profile.');
        }

        return [
            'profile' => $userProfile,
            'adapter' => $adapter,
            'tokens' => is_array($tokens) ? $tokens : [],
        ];
    }

    public function registerNewUser(Profile $userProfile, SocialNetwork $socialNetwork): User
    {
        // An address the provider did not vouch for could be someone else's, who would later recover this account through it.
        $email = $userProfile->emailVerified ?: null;

        if ($email) {
            $existingUser = User::query()->where(['email' => $email])->fetchOne();

            if ($existingUser) {
                $email = null;
            }
        }

        $avatarPath = $userProfile->photoURL ?? config('profile.default_avatar');

        $identifier = (string) $userProfile->identifier;

        $this->findAndDeleteTemporaryUser($socialNetwork->key, $identifier);
        $socialNetwork = $this->managedSocialNetwork($socialNetwork);

        $user = new User();
        $user->name = mb_substr($userProfile->displayName, 0, 255);
        $user->email = $email;
        $user->uri = null;
        $user->login = null;
        $user->avatar = $avatarPath;
        $user->verified = true;
        $user->locale = $this->spokenLocale();

        $userSocialNetwork = new UserSocialNetwork();
        $userSocialNetwork->value = $identifier;
        $userSocialNetwork->url = $userProfile->profileURL;
        $userSocialNetwork->name = $userProfile->displayName;
        $userSocialNetwork->user = $user;
        $userSocialNetwork->socialNetwork = $socialNetwork;
        $userSocialNetwork->linkedAt = new DateTimeImmutable();

        if ($socialNetwork->key === 'Discord' && !empty($userSocialNetwork->value)) {
            $userSocialNetwork->url = 'https://discord.com/users/' . $userSocialNetwork->value;
        }

        $additionalData = [];
        if (!empty($userProfile->photoURL)) {
            $additionalData['photoUrl'] = $userProfile->photoURL;
        }
        if (!empty($userProfile->data) && is_array($userProfile->data)) {
            $additionalData = array_merge($additionalData, $userProfile->data);
        }
        if (!empty($additionalData)) {
            $userSocialNetwork->setAdditional($additionalData);
        }

        try {
            transaction([$user, $userSocialNetwork])->run();
        } catch (\Cycle\Database\Exception\StatementException\ConstrainException $e) {
            logs()->warning($e);

            $existingUser = $this->findUserBySocialProfile($userProfile, $socialNetwork->key);
            if ($existingUser) {
                return $existingUser;
            }

            throw $e;
        }

        if ($socialNetwork->key === 'Telegram') {
            $extra = $userSocialNetwork->getAdditional() ?? [];
            $extra['user_id'] = $user->id;
            $userSocialNetwork->setAdditional($extra);
            $userSocialNetwork->save();
        }

        // @mago-ignore analysis:non-existent-function
        events()->dispatch(new UserRegisteredEvent($user), UserRegisteredEvent::NAME);
        // @mago-ignore analysis:non-existent-function
        // @mago-ignore analysis:possibly-invalid-argument
        // @mago-ignore analysis:no-value
        events()->dispatch(new SocialProviderAddedEvent($socialNetwork, $user), SocialProviderAddedEvent::NAME);

        if ($socialNetwork->key === 'Discord') {
            app()->get(DiscordService::class)->linkRoles($user, $user->roles);
        }

        $this->updateBannerFromProfileIfNeeded($user, $userProfile);

        return $user;
    }

    /**
     * @throws Exception
     */
    public function bindSocialNetwork(User $user, string $socialNetworkName): void
    {
        $normalized = $this->normalizeProviderName($socialNetworkName);
        // An unknown or switched-off provider is refused before Hybridauth is asked about it.
        $social = $this->retrieveSocialNetwork($normalized);
        // The return address is built from the saved key: it is the one shown to the admin to register.
        $authData = $this->authenticate((string) $social['entity']->key, true);

        $socialNetworkEntity = $social['entity'];

        $userSocialNetwork = UserSocialNetwork::query()
            ->where([
                'user.id' => $user->id,
                'socialNetwork.id' => $social['entity']->id,
                'user.isTemporary' => false,
            ])
            ->fetchOne();

        $profile = $authData['profile'];
        $identifier = (string) $profile->identifier;
        $existingSocials = UserSocialNetwork::query()
            ->where([
                'value' => $identifier,
                'socialNetwork.id' => $social['entity']->id,
            ])
            ->fetchAll();

        foreach ($existingSocials as $existingSocial) {
            $existingUser = isset($existingSocial->user) ? $existingSocial->user : null;

            if ($existingUser && $existingUser->id === $user->id) {
                continue;
            }

            if (!$existingUser || $existingUser->isTemporary()) {
                try {
                    transaction($existingSocial, 'delete')->run();
                    if ($existingUser) {
                        transaction($existingUser, 'delete')->run();
                    }
                } catch (Throwable $e) {
                    logs()->error('Error deleting orphaned social binding: ' . $e->getMessage());

                    throw new Exception('Failed to reassign social account. Please try again.');
                }
            } else {
                throw new SocialBindException(__('profile.errors.social_binded'));
            }
        }
        $now = new DateTimeImmutable();

        if ($userSocialNetwork) {
            $lastLinked = $userSocialNetwork->linkedAt;
            // Another identity in an existing slot is as new as a fresh link; the same one keeps what it had.
            $linkedSignedIn = $userSocialNetwork->linkedSignedIn() || $userSocialNetwork->value !== $identifier;

            if (
                $social['entity']->cooldownTime > 0
                && $lastLinked
                && ( $now->getTimestamp() - $lastLinked->getTimestamp() ) < $social['entity']->cooldownTime
            ) {
                throw new SocialBindException(__('profile.errors.social_delay'));
            }

            $userSocialNetwork->value = $identifier;
            $userSocialNetwork->url = $profile->profileURL;
            $userSocialNetwork->name = $profile->displayName;
            $userSocialNetwork->linkedAt = new DateTimeImmutable();

            if ($socialNetworkEntity->key === 'Discord' && !empty($userSocialNetwork->value)) {
                $userSocialNetwork->url = 'https://discord.com/users/' . $userSocialNetwork->value;
            }

            $additionalData = [];
            if (!empty($profile->photoURL)) {
                $additionalData['photoUrl'] = $profile->photoURL;
            }
            if (!empty($profile->data) && is_array($profile->data)) {
                $additionalData = array_merge($additionalData, $profile->data);
            }
            if ($social['entity']->key === 'Telegram') {
                $additionalData['user_id'] = $user->id;
            }
            $additionalData = app(SocialTokens::class)->keep(
                $additionalData,
                $social['entity']->key,
                $authData['tokens'],
            );
            if ($linkedSignedIn) {
                $additionalData[UserSocialNetwork::LINKED_SIGNED_IN] = true;
            }
            if (!empty($additionalData)) {
                $userSocialNetwork->setAdditional($additionalData);
            }

            try {
                transaction($userSocialNetwork)->run();
            } catch (\Cycle\Database\Exception\StatementException\ConstrainException $e) {
                logs()->warning($e);

                throw new SocialBindException(__('profile.errors.social_binded'));
            }
        } else {
            $userSocialNetwork = new UserSocialNetwork();
            $userSocialNetwork->value = $identifier;
            $userSocialNetwork->url = $profile->profileURL;
            $userSocialNetwork->name = $profile->displayName;
            $userSocialNetwork->user = $user;
            $userSocialNetwork->socialNetwork = $socialNetworkEntity;
            $userSocialNetwork->linkedAt = new DateTimeImmutable();

            if ($social['entity']->key === 'Discord' && !empty($userSocialNetwork->value)) {
                $userSocialNetwork->url = 'https://discord.com/users/' . $userSocialNetwork->value;
            }

            $additionalData = [];
            if (!empty($profile->photoURL)) {
                $additionalData['photoUrl'] = $profile->photoURL;
            }
            if (!empty($profile->data) && is_array($profile->data)) {
                $additionalData = array_merge($additionalData, $profile->data);
            }
            if ($social['entity']->key === 'Telegram') {
                $additionalData['user_id'] = $user->id;
            }
            $additionalData = app(SocialTokens::class)->keep(
                $additionalData,
                $social['entity']->key,
                $authData['tokens'],
            );
            $additionalData[UserSocialNetwork::LINKED_SIGNED_IN] = true;
            $userSocialNetwork->setAdditional($additionalData);

            try {
                transaction($userSocialNetwork)->run();
            } catch (\Cycle\Database\Exception\StatementException\ConstrainException $e) {
                logs()->warning($e);

                throw new SocialBindException(__('profile.errors.social_binded'));
            }
        }

        if ($socialNetworkEntity->key === 'Discord') {
            app()->get(DiscordService::class)->linkRoles($user, $user->roles);
        }

        $this->updateAvatarFromProfileIfNeeded($user, $profile);

        // @mago-ignore analysis:non-existent-function
        events()->dispatch(new SocialProviderAddedEvent($socialNetworkEntity, $user), SocialProviderAddedEvent::NAME);

        $authData['adapter']->disconnect();

        try {
            $authData['adapter']->getStorage()->clear();
        } catch (Throwable $e) {
            logs()->warning($e);
        }
    }

    public function clearAuthData(): void
    {
        try {
            if ($this->hybridauth) {
                foreach ($this->hybridauth->getConnectedAdapters() as $adapter) {
                    $adapter->disconnect();

                    try {
                        $adapter->getStorage()->clear();
                    } catch (Throwable $e) {
                        logs()->warning($e); // @mago-expect analysis:mixed-method-access
                    }
                }
            }
        } catch (\Hybridauth\Exception\InvalidArgumentException $e) {
            logs()->warning($e); // @mago-expect analysis:mixed-method-access
        }
    }
}
