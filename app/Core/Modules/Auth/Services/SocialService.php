<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Auth\Services;

use Flute\Core\Database\Entities\SocialNetwork;
use Flute\Core\Modules\Auth\Contracts\SocialServiceInterface;
use Flute\Core\Modules\Auth\Services\Concerns\HandlesProviderInit;
use Flute\Core\Modules\Auth\Services\Concerns\HandlesProviderLookup;
use Flute\Core\Modules\Auth\Services\Concerns\HandlesProviderRegistration;
use Flute\Core\Modules\Auth\Services\Concerns\HandlesProviderSettings;
use Flute\Core\Modules\Auth\Services\Concerns\HandlesSocialAuth;
use Flute\Core\Modules\Auth\Services\Concerns\HandlesSocialProfileSync;
use Hybridauth\Hybridauth;
use Throwable;

class SocialService implements SocialServiceInterface
{
    use HandlesProviderInit;
    use HandlesProviderLookup;
    use HandlesProviderRegistration;
    use HandlesProviderSettings;
    use HandlesSocialAuth;
    use HandlesSocialProfileSync;

    /** @var Hybridauth */
    private $hybridauth;

    /** @var array<string, array{entity: SocialNetwork, ...}> */
    private array $registeredProviders = [];

    private array $nonKeySettingFields = ['scope', 'fields', 'display', 'version', 'service_token', 'proxy'];

    public function __construct()
    {
        $this->registerSocials();
        $this->overrideDefaultProviders();
    }

    /**
     * The provider refused the site's own app (wrong keys, app not set up): an administrator also sees the reason
     * the provider gave, everyone else only that the site is misconfigured.
     */
    public static function refusalMessage(Throwable $e): string
    {
        $message = __('auth.errors.social_misconfigured');
        if (!user()->can('admin')) {
            return $message;
        }

        $body = preg_match('/Raw Provider API response: (.*)\.$/s', $e->getMessage(), $m)
            ? json_decode($m[1], true)
            : null;
        $reason = is_array($body)
            ? $body['detail'] ?? $body['errors'][0]['message'] ?? $body['error_description'] ?? $body['message'] ?? null
            : null;

        if (!is_string($reason) || $reason === '') {
            $reason = strtok($e->getMessage(), "\n") ?: '';
        }

        return $reason !== '' ? $message . ' ' . mb_substr($reason, 0, 300) : $message;
    }
}
