<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Pages\Handlers;

use Flute\Admin\Packages\Pages\Pages\LegalDocumentsPage;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Legal\LegalDocuments;

final class ResetLegalDocumentAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $document = (string) $ctx->input('document', '');
        if (!LegalDocuments::exists($document)) {
            return ActionResult::make()->toast(__('def.page_not_found'), 'error');
        }

        app(LegalDocuments::class)->reset($document);

        return ActionResult::make()
            ->toast(__('admin-pages.legal.reset_done'), 'success')
            ->reload(LegalDocumentsPage::formId($document));
    }
}
