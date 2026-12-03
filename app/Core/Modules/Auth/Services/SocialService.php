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
}
