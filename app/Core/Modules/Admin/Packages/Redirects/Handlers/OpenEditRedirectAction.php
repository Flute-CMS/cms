<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Redirects\Handlers;

use Flute\Admin\Packages\Redirects\Surfaces\RedirectFormSurface;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\Redirect;

/**
 * The surface re-authorizes the record on render, so the forwarded id cannot leak a foreign record.
 */
final class OpenEditRedirectAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = (int) $ctx->input('id');
        $redirect = $id > 0 ? Redirect::findByPK($id) : null;

        if ($redirect === null) {
            return ActionResult::make()->toast(__('admin-redirects.messages.not_found'), 'error');
        }

        return ActionResult::make()->openSurface(RedirectFormSurface::ID, [
            'type' => 'modal',
            'record' => $id,
        ]);
    }
}
