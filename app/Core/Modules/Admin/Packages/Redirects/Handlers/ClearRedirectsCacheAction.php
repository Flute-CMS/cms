<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Redirects\Handlers;

use Flute\Admin\Packages\Redirects\Support\ClearsRedirectCache;
use Flute\Admin\Support\ContentAuditRecorder;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;

final class ClearRedirectsCacheAction
{
    use ClearsRedirectCache;

    public function __invoke(PageContext $ctx): ActionResult
    {
        $this->clearRedirectCache();

        ( new ContentAuditRecorder() )->redirectsCacheCleared();

        return ActionResult::make()
            ->toast(__('admin-redirects.messages.cache_cleared'), 'success')
            ->withDedicatedAudit();
    }
}
