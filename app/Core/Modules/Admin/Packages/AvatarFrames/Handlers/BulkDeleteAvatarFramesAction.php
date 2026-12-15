<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\AvatarFrames\Handlers;

use Flute\Admin\Support\SelectedIdNormalizer;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Authorization\AdminAuthorization;
use Flute\Core\Enums\CosmeticKind;
use Throwable;

/**
 * Each id is authorized per record, so one forbidden row never fails the batch.
 */
final class BulkDeleteAvatarFramesAction
{
    public function __construct(
        private readonly CosmeticKind $kind = CosmeticKind::Frame,
    ) {
    }

    public function __invoke(PageContext $ctx): ActionResult
    {
        $ids = SelectedIdNormalizer::normalize($ctx->input('selected'));
        if ($ids === []) {
            return ActionResult::make()->toast(__('admin-avatar-frames.messages.nothing_selected'), 'info');
        }

        $auth = app(AdminAuthorization::class);
        $done = 0;
        $skipped = 0;

        foreach ($ids as $id) {
            $item = $this->kind->find((int) $id);
            if ($item === null) {
                $skipped++;
                continue;
            }

            try {
                $auth->authorizeRecord($item, 'avatar_frames.delete', 'admin.boss');
            } catch (Throwable) {
                $skipped++;
                continue;
            }

            $item->delete();
            $done++;
        }

        $this->kind->flushCache();

        return ActionResult::make()
            ->toast(
                sprintf('%s: %d (skipped %d)', __('admin-avatar-frames.messages.deleted'), $done, $skipped),
                $done > 0 ? 'success' : 'info',
            )
            ->reload('avatar-frames-header')
            ->reload('avatar-frames-table');
    }
}
