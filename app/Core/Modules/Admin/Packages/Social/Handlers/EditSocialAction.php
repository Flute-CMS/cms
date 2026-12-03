<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Social\Handlers;

use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\SocialNetwork;

/**
 * Opens the edit drawer for a social network via the lazy social.form surface, which enforces the read-side IDOR gate.
 */
final class EditSocialAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = (int) $ctx->input('id');
        $social = $id > 0 ? SocialNetwork::findByPK($id) : null;

        if ($social === null) {
            return ActionResult::make()->toast(__('admin-social.messages.not_found'), 'error');
        }

        return ActionResult::make()->openSurface('social-surface', [
            'type' => 'modal',
            'url' => '/admin/ui/surface?_surface=social.form&id=' . $social->id,
        ]);
    }
}
