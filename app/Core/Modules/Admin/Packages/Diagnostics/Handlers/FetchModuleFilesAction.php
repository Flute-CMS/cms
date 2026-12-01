<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Diagnostics\Handlers;

use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\ModulesManager\ModuleRemoteFiles;

final class FetchModuleFilesAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $left = app(ModuleRemoteFiles::class)->fetchMissing();

        return ( $left === 0
            ? ActionResult::make()->toast(__('admin-diagnostics.module_files.fetched'), 'success')
            : ActionResult::make()->toast(__('admin-diagnostics.module_files.still_missing', [
                ':count' => $left,
            ]), 'error') )->location((string) url('/admin/diagnostics/module-files'));
    }
}
