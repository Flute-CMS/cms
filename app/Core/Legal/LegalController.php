<?php

declare(strict_types = 1);

namespace Flute\Core\Legal;

use Flute\Core\Router\Annotations\Post;
use Flute\Core\Support\BaseController;
use Flute\Core\Support\FluteRequest;
use Symfony\Component\HttpFoundation\Response;

final class LegalController extends BaseController
{
    public function __construct(
        private readonly LegalDocuments $documents,
    ) {
    }

    /**
     * Counts the choice (statistics, not proof of consent). A guest's csrf token is
     * stateless, so the one in a page-cached page is still good and no session is opened;
     * only a refused token starts one, to bind the fresh token the client replays with.
     */
    #[Post('/legal/cookie-consent', name: 'legal.cookie_consent', middleware: ['csrf', 'throttle:ip,20,60'])]
    public function logCookieChoice(FluteRequest $request): Response
    {
        CookieConsent::log((string) $request->input('choice', ''), (string) $request->input('visitor', ''));

        return new Response('', Response::HTTP_NO_CONTENT);
    }

    public function show(string $document): Response
    {
        if (!LegalDocuments::exists($document)) {
            return $this->error(__('def.page_not_found'), 404);
        }

        return response()->view('flute::pages.legal', [
            'document' => $document,
            'title' => $this->documents->title($document),
            'html' => $this->documents->render($document),
        ]);
    }
}
