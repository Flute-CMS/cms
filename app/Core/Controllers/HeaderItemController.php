<?php

declare(strict_types = 1);

namespace Flute\Core\Controllers;

use Flute\Core\Router\Annotations\Route;
use Flute\Core\Support\BaseController;
use Flute\Core\Support\FluteRequest;
use Flute\Core\Template\HeaderItems;
use Symfony\Component\HttpFoundation\Response;

/** Header elements drawn again on their own, after `flute:balance` (`Template\BalanceSignal`). */
final class HeaderItemController extends BaseController
{
    /** One `HeaderItem` by its view; only registered elements are reachable, never an arbitrary view. */
    #[Route(uri: '/header/item', methods: ['GET'], name: 'header.item', defaults: ['_noindex' => true])]
    public function item(FluteRequest $request, HeaderItems $items): Response
    {
        $view = (string) $request->query->get('view', '');
        foreach ($items->for(user()->getCurrentUser()) as $item) {
            if ($item->view === $view) {
                return self::fresh((string) view($item->view, $item->data)->render());
            }
        }

        return self::fresh('');
    }

    /** The site balance the theme shows in the header. */
    #[Route(uri: '/header/balance', methods: ['GET'], name: 'header.balance', defaults: ['_noindex' => true])]
    public function balance(): Response
    {
        $shown = user()->isLoggedIn() && payments()->isTopUpAvailable();

        return self::fresh($shown ? (string) view('flute::layouts.partials.balance-amount')->render() : '');
    }

    private static function fresh(string $html): Response
    {
        return response()->make($html, 200, ['Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex']);
    }
}
