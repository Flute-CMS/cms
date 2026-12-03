<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Cosmetics\Handlers;

use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Services\CosmeticPackService;
use RuntimeException;

/**
 * Downloads a remote zip pack and seeds its images into the catalogue; the service enforces the SSRF guard and archive checks.
 */
final class InstallCosmeticPackFromUrlAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $type = (string) $ctx->input('type', CosmeticPackService::TYPE_FRAMES);
        $name = trim((string) $ctx->input('name'));
        $url = trim((string) $ctx->input('url'));

        if ($name === '' || $url === '') {
            return ActionResult::make()->toast(__('admin-cosmetics.messages.url_required'), 'error');
        }

        try {
            $result = ( new CosmeticPackService() )->installFromUrl($type, $name, $url);
        } catch (RuntimeException $e) {
            return ActionResult::make()->toast($e->getMessage(), 'error');
        }

        return ActionResult::make()
            ->toast(__('admin-cosmetics.messages.installed', [
                '%added%' => (string) $result['added'],
                '%skipped%' => (string) $result['skipped'],
            ]), 'success')
            ->location((string) url('/admin/cosmetic-packs'));
    }
}
