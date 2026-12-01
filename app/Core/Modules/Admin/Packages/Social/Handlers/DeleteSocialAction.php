<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Social\Handlers;

use Flute\Admin\Packages\Social\Support\ClearsSocialCache;
use Flute\Admin\Support\ContentAuditRecorder;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\SocialNetwork;

/**
 * Per-record authorization runs upstream in ActionExecutor (authorizeRecord); this handler only deletes.
 */
final class DeleteSocialAction
{
    use ClearsSocialCache;

    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = (int) $ctx->input('id');
        $social = $id > 0 ? SocialNetwork::findByPK($id) : null;

        if ($social === null) {
            return ActionResult::make()->toast(__('admin-social.messages.delete_error'), 'error');
        }

        ( new ContentAuditRecorder() )->social('admin.social.deleted', $social);

        $social->delete();

        $this->clearSocialCache();

        return ActionResult::make()
            ->toast(__('admin-social.messages.delete_success'), 'success')
            ->reload('socials-providers')
            ->withDedicatedAudit();
    }
}
