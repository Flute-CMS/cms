<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Currency\Handlers;

use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;

/**
 * Opens the shared currency modal at the create form; the SurfaceController renders it lazily.
 */
final class CreateCurrencyAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        return ActionResult::make()->openSurface('currency-surface', [
            'type' => 'modal',
            'width' => 'md',
            'url' => '/admin/ui/surface?_surface=currency.form',
        ]);
    }
}
