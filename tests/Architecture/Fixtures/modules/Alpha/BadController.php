<?php

declare(strict_types = 1);

namespace Flute\Modules\Alpha;

// VIOLATION (private_import): Beta\Internal is not part of Beta's public surface.
use Flute\Modules\Beta\Internal\SecretEngine;
// VIOLATION (undeclared_dependency + private_import): Gamma is not declared and
// Repositories is private.
// OK: Beta\Services is public and Beta is declared in module.json.
use Flute\Modules\Beta\Services\BetaService;
use Flute\Modules\Gamma\Repositories\GammaRepository;

final class BadController
{
    public function __construct(
        private SecretEngine $engine,
        private GammaRepository $repo,
        private BetaService $service,
    ) {
    }
}
