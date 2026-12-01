<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\ApiKey\Handlers;

use Flute\Admin\Packages\ApiKey\Support\ApiKeyMinter;
use Flute\Admin\Support\SelectedIdNormalizer;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Authorization\AdminAuthorization;
use Flute\Core\Database\Entities\ApiKey;
use Throwable;

/**
 * Each id is authorized per record, so one forbidden row never fails the batch.
 */
final class BulkDeleteApiKeysAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $ids = SelectedIdNormalizer::normalize($ctx->input('selected'));
        if ($ids === []) {
            return ActionResult::make()->toast(__('admin-apikey.messages.nothing_selected'), 'info');
        }

        $auth = app(AdminAuthorization::class);
        $done = 0;
        $skipped = 0;

        foreach ($ids as $id) {
            $apiKey = ApiKey::findByPK($id);
            if ($apiKey === null) {
                $skipped++;
                continue;
            }

            try {
                $auth->authorizeRecord($apiKey, 'api_keys.delete', 'admin.boss');
            } catch (Throwable) {
                $skipped++;
                continue;
            }

            ApiKeyMinter::audit('authz.api_key_deleted', $apiKey, [
                'name' => $apiKey->name,
            ]);

            $apiKey->delete();
            $done++;
        }

        $message = __('admin-apikey.messages.bulk_deleted', ['done' => $done, 'skipped' => $skipped]);
        if ($message === 'admin-apikey.messages.bulk_deleted') {
            $message = sprintf('%s: %d (skipped %d)', __('admin-apikey.messages.delete_success'), $done, $skipped);
        }

        return ActionResult::make()
            ->toast($message, $done > 0 ? 'success' : 'info')
            ->reload('api-keys-table')
            ->withDedicatedAudit();
    }
}
