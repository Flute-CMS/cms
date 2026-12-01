<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Cosmetics\Handlers;

use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Services\CosmeticPackService;
use RuntimeException;

/**
 * Saves the admin override of a built-in pack's git source; reset=1 drops it, removeToken=1 clears the access token.
 */
final class SaveCosmeticPackSourceAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $service = new CosmeticPackService();
        $packId = (string) $ctx->input('packId');

        try {
            if ((string) $ctx->input('reset') === '1') {
                $service->resetSource($packId);
            } elseif ((string) $ctx->input('removeToken') === '1') {
                $service->setToken($packId, null);
            } else {
                $service->saveSource($packId, [
                    'repo' => (string) $ctx->input('repo'),
                    'branch' => (string) $ctx->input('branch'),
                    'path' => (string) $ctx->input('path'),
                ]);
                // Blank keeps the stored token; it is never echoed back into the form.
                $token = trim((string) $ctx->input('token'));
                if ($token !== '') {
                    $service->setToken($packId, $token);
                }
            }
        } catch (RuntimeException $e) {
            return ActionResult::make()->toast($e->getMessage(), 'error');
        }

        return ActionResult::make()
            ->toast(__('admin-cosmetics.source.saved'), 'success')
            ->location((string) url('/admin/cosmetic-packs'));
    }
}
