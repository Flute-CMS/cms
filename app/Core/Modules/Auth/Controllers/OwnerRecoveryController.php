<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Auth\Controllers;

use Flute\Core\Modules\Auth\Services\OwnerRecovery;
use Flute\Core\Modules\Auth\Wire\OwnerRecoverySurface;
use Flute\Core\Router\Annotations\Get;
use Flute\Core\Support\BaseController;
use Symfony\Component\HttpFoundation\Response;

final class OwnerRecoveryController extends BaseController
{
    public const PATH = '/recover-owner';

    public function __construct(
        private readonly OwnerRecoverySurface $surface,
    ) {
    }

    // no-store is load-bearing: the page carries this browser's code and must never land in the page cache.
    #[Get(self::PATH, name: 'auth.owner-recovery', middleware: ['ban.check:sign-in'], defaults: ['_noindex' => true])]
    public function show(): Response
    {
        if (!is_installed() || !OwnerRecovery::isEnabled()) {
            return response()->make('', 404);
        }

        return response()->make((string) view('flute::pages.owner-recovery', ['card' => $this->surface->card()]), 200, [
            'Cache-Control' => 'no-store, private',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }
}
