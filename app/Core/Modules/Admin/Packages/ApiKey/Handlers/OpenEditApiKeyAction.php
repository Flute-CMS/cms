<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\ApiKey\Handlers;

use Flute\Admin\Packages\ApiKey\Surfaces\ApiKeyEditSurface;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\ApiKey;

/** IDOR gate runs upstream (descriptor authorizeRecord); SurfaceController re-authorizes before rendering. */
final class OpenEditApiKeyAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = (int) $ctx->input('id');
        $apiKey = $id > 0 ? ApiKey::findByPK($id) : null;

        if ($apiKey === null) {
            return ActionResult::make()->toast(__('admin-apikey.messages.key_not_found'), 'error');
        }

        return ActionResult::make()->openSurface(ApiKeyEditSurface::ID, [
            'type' => 'modal',
            'url' => (string) url('/admin/ui/surface?_surface=' . ApiKeyEditSurface::ID . '&id=' . $apiKey->id),
        ]);
    }
}
