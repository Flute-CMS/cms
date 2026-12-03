<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Http;

use Flute\Core\Modules\Studio\Revisions\FrozenView;
use Flute\Core\Modules\Studio\Revisions\ShareLinks;
use Flute\Core\Router\Annotations\Route;
use Flute\Core\Support\BaseController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * A valid token stores the link id in the visitor's session and sends them to the page it was made on.
 * Rate-limited per IP: tokens are 256-bit, the limit keeps the log quiet.
 */
final class StudioShareController extends BaseController
{
    public function __construct(
        private readonly ShareLinks $links,
    ) {
    }

    /** @mago-ignore analysis:non-existent-class — Symfony HttpFoundation sits outside the analysed sources */
    #[Route(
        uri: '/share/{token}',
        methods: ['GET'],
        name: 'studio.share',
        where: ['token' => '[A-Za-z0-9_-]{1,64}'],
        middleware: ['throttle:ip,30,60'],
    )]
    public function open(string $token): Response
    {
        $link = $this->links->resolve($token);

        $response = $link === null
            ? $this->error(__('studio-versions.share.dead'), 410)
            : new RedirectResponse($link['path'], 302);

        if ($link !== null) {
            FrozenView::remember($link['id']);
        }

        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }
}
