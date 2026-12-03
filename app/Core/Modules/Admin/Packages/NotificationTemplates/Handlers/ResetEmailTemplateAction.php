<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\NotificationTemplates\Handlers;

use Flute\Admin\Packages\NotificationTemplates\Pages\EmailTemplateListPage;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Mail\EmailRenderer;

/** Drops the override of one e-mail in one locale; the code default takes over. */
final class ResetEmailTemplateAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $renderer = app(EmailRenderer::class);
        $key = (string) $ctx->routeParam('key', '');
        $locale = (string) $ctx->input('locale', '');

        if ($renderer->catalog()->find($key) === null || !in_array($locale, $renderer->locales(), true)) {
            return ActionResult::make()->toast(__('admin-emails.editor.not_found'), 'error');
        }

        $row = $renderer->override($key, $locale);
        if ($row === null) {
            return ActionResult::make()->toast(__('admin-emails.editor.nothing_to_reset'), 'info');
        }

        $row->delete();

        return ActionResult::make()
            ->toast(__('admin-emails.editor.reset_done'), 'success')
            ->location((string) url(EmailTemplateListPage::URL . '/' . $key));
    }
}
