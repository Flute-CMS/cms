<?php

declare(strict_types = 1);

namespace Flute\Core\Support\Htmx;

use Flute\Core\Support\Htmx\Response\HtmxClientRedirectResponse;
use Flute\Core\Support\Htmx\Response\HtmxClientRefreshResponse;
use Flute\Core\Support\Htmx\Response\HtmxStopPollingResponse;

trait HtmxControllerTrait
{
    protected function htmxRedirect(string $url): HtmxClientRedirectResponse
    {
        return new HtmxClientRedirectResponse($url);
    }

    protected function htmxRefresh(): HtmxClientRefreshResponse
    {
        return new HtmxClientRefreshResponse();
    }

    protected function htmxStopPolling(): HtmxStopPollingResponse
    {
        return new HtmxStopPollingResponse();
    }
}
