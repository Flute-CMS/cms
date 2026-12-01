<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Social\Handlers;

use Flute\Admin\Packages\Social\Support\ClearsSocialCache;
use Flute\Admin\Support\ContentAuditRecorder;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\SocialNetwork;

/**
 * Flips a social network's enabled flag; per-record authorization runs upstream in ActionExecutor.
 */
final class ToggleSocialAction
{
    use ClearsSocialCache;

    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = (int) $ctx->input('id');
        $social = $id > 0 ? SocialNetwork::findByPK($id) : null;

        if ($social === null) {
            return ActionResult::make()->toast(__('admin-social.messages.toggle_error'), 'error');
        }

        $social->enabled = !$social->enabled;
        $social->save();

        ( new ContentAuditRecorder() )->social('admin.social.toggled', $social);

        $this->clearSocialCache();

        return ActionResult::make()
            ->toast(__('admin-social.messages.toggle_success'), 'success')
            ->reload('socials-providers')
            ->withDedicatedAudit();
    }
}
