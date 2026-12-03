<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Search\Handlers;

use Flute\Core\Modules\Search\Events\SearchEvent;

class SearchHandler
{
    /**
     * @param string $param Search parameter
     *
     * @return array The results of the emitted search event.
     */
    public function emit(string $param): array
    {
        /** @var SearchEvent $event */
        $event = events()->dispatch(new SearchEvent($param), SearchEvent::NAME);

        return $event->toArray();
    }
}
