<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Search\Providers;

use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Search\Controllers\SearchController;
use Flute\Core\Modules\Search\Events\SearchEvent;
use Flute\Core\Modules\Search\Handlers\SearchHandler;
use Flute\Core\Modules\Search\Handlers\SearchResult;
use Flute\Core\Router\Router;
use Flute\Core\Support\AbstractServiceProvider;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Throwable;

class SearchServiceProvider extends AbstractServiceProvider
{
    public function register(\DI\ContainerBuilder $containerBuilder): void
    {
        $containerBuilder->addDefinitions([
            SearchHandler::class => \DI\create(),
            'search' => \DI\get(SearchHandler::class),
        ]);
    }

    public function boot(\DI\Container $container): void
    {
        if (is_installed()) {
            $container
                ->get(Router::class)
                ->post('api/search/{value}', [SearchController::class, 'search'])
                ->middleware(['csrf', 'throttle']);
            $container->get(EventDispatcher::class)->addListener(SearchEvent::NAME, [$this, 'searchById']);
        }
    }

    public function searchById(SearchEvent $searchEvent): void
    {
        $value = trim($searchEvent->getValue());

        $steamId = null;
        if (preg_match('~steamcommunity\.com/(id|profiles)/([A-Za-z0-9_\-]+)~i', $value, $m)) {
            $steamId = $m[2];
        } elseif (preg_match('~^STEAM_~i', $value) === 1 || preg_match('~^\d{17}$~', $value) === 1) {
            $steamId = $value;
        }

        $foundUsers = User::query()
            ->where('hidden', false)
            ->where('deletedAt', null)
            ->where('name', 'like', str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value) . '%')
            ->limit(20)
            ->fetchAll();

        if (sizeof($foundUsers) > 0) {
            foreach ($foundUsers as $foundUser) {
                if ($searchEvent->isExists($foundUser->id, 'user')) {
                    continue;
                }

                $searchResult = new SearchResult();
                $searchResult->setType('name');
                $searchResult->setId($foundUser->id);
                $searchResult->setImage((string) url($foundUser->avatar));
                $searchResult->setUrl((string) url("profile/{$foundUser->id}"));
                $searchResult->setTitle($foundUser->name);
                $searchResult->setDescription(__('def.profile'));

                $searchEvent->add($searchResult);
            }
        }

        if ($steamId) {
            try {
                $searchResult = new SearchResult();
                $searchResult->setType('steam');
                $searchResult->setId(0);
                $searchResult->setImage('');
                $searchResult->setUrl((string) url('profile/search/' . $steamId));
                $searchResult->setTitle($steamId);
                $searchResult->setDescription(__('def.profile'));
                $searchEvent->add($searchResult);
            } catch (Throwable $e) {
                logs()->warning($e);
            }
        }
    }
}
