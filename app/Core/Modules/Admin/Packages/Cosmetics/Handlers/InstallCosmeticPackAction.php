<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Cosmetics\Handlers;

use Flute\Admin\Packages\AvatarFrames\Support\CosmeticAdmin;
use Flute\Admin\Packages\Cosmetics\Pages\CosmeticPackListPage;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Services\CosmeticPackService;
use RuntimeException;

/**
 * The one install flow: sync and seed are idempotent, then the chosen price mode applies to every item of the pack.
 */
final class InstallCosmeticPackAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $packId = (string) $ctx->input('packId');
        $service = new CosmeticPackService();

        $mode = (string) $ctx->input(CosmeticPackListPage::priceModeField($packId), 'keep');
        $price = trim((string) $ctx->input('price', ''));
        if ($mode === 'set' && !is_numeric($price)) {
            return ActionResult::make()->validationErrors(['price' => __('admin-cosmetics.price.invalid')]);
        }

        try {
            $this->applySource($service, $packId, $ctx);
            $result = $service->install($packId);
        } catch (RuntimeException $e) {
            return ActionResult::make()->toast($e->getMessage(), 'error');
        }

        $message = __('admin-cosmetics.messages.synced', [
            '%downloaded%' => (string) $result['downloaded'],
            '%added%' => (string) $result['added'],
            '%skipped%' => (string) $result['skipped'],
            '%failed%' => (string) count($result['failed']),
        ]);
        if ($result['error'] !== null) {
            $message .= ' ' . __('admin-cosmetics.messages.source_error', ['%error%' => $result['error']]);
        } elseif ($result['failed'] !== []) {
            $message .= ' ' . implode(', ', array_slice($result['failed'], 0, 5));
        }

        // Price last, so items the sync just added get it too.
        if ($mode === 'free' || $mode === 'set') {
            $count = $service->setPackPrice($packId, $mode === 'free' ? 0.0 : CosmeticAdmin::parsePrice($price));
            $message .= ' ' . __('admin-cosmetics.price.updated', ['%count%' => (string) $count]);
        }

        $ok = $result['error'] === null && $result['failed'] === [];

        return ActionResult::make()
            ->toast($message, $ok ? 'success' : 'warning')
            ->location((string) url('/admin/cosmetic-packs'));
    }

    /**
     * Source fields ride along in the same form (under "More options"); they are
     * written only when changed, a blank repository drops the stored source, and
     * a blank token keeps the stored one.
     */
    private function applySource(CosmeticPackService $service, string $packId, PageContext $ctx): void
    {
        if ($ctx->input('repo') === null) {
            return;
        }

        $posted = [
            'repo' => trim((string) $ctx->input('repo')),
            'branch' => trim((string) $ctx->input('branch')),
            'path' => trim((string) $ctx->input('path')),
        ];

        foreach ($service->catalog() as $pack) {
            if ($pack['id'] !== $packId || array_intersect_key($pack['source'], $posted) == $posted) {
                continue;
            }
            if ($posted['repo'] === '') {
                $service->resetSource($packId);
            } else {
                $service->saveSource($packId, $posted);
            }
        }

        $token = trim((string) $ctx->input('token'));
        if ($token !== '') {
            $service->setToken($packId, $token);
        }
    }
}
