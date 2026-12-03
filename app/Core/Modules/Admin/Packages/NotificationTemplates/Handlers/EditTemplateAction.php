<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\NotificationTemplates\Handlers;

use Flute\Admin\Packages\NotificationTemplates\Pages\NotificationTemplateEditPage;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\NotificationTemplate;

/** Opens the template's editor page from the list's edit button. */
final class EditTemplateAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = (int) $ctx->input('id');
        $template = $id > 0 ? NotificationTemplate::findByPK($id) : null;

        if ($template === null) {
            return ActionResult::make()->toast(__('admin-notifications.errors.not_found'), 'error');
        }

        return ActionResult::make()->location(NotificationTemplateEditPage::url((int) $template->id));
    }
}
