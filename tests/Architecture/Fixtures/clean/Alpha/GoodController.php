<?php

declare(strict_types = 1);

namespace Flute\Modules\Alpha;

// OK: Beta\Services is public, and Beta is declared in module.json dependencies.
// OK: Beta\Contracts is public.
use Flute\Modules\Beta\Contracts\BetaServiceInterface;
use Flute\Modules\Beta\Services\BetaService;

final class GoodController
{
    public function __construct(
        private BetaService $service,
        private BetaServiceInterface $contract,
    ) {
    }
}
