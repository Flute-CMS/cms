<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Currency\Handlers;

use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\Currency;

/**
 * Points the shared currency modal at the lazy surface URL; the surface enforces the read-side IDOR gate before rendering.
 */
final class EditCurrencyAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = (int) $ctx->input('id');
        $currency = $id > 0 ? Currency::findByPK($id) : null;

        if ($currency === null) {
            return ActionResult::make()->toast(__('admin-currency.messages.currency_not_found'), 'error');
        }

        return ActionResult::make()->openSurface('currency-surface', [
            'type' => 'modal',
            'width' => 'md',
            'url' => '/admin/ui/surface?_surface=currency.form&id=' . $currency->id,
        ]);
    }
}
