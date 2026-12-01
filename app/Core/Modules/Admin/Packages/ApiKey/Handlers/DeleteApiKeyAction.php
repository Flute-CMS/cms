<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\ApiKey\Handlers;

use Flute\Admin\Packages\ApiKey\Support\ApiKeyMinter;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\ApiKey;

/**
 * Per-record authorization (IDOR gate) is enforced upstream by the descriptor's authorizeRecord guard.
 */
final class DeleteApiKeyAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = (int) $ctx->input('id');
        $apiKey = $id > 0 ? ApiKey::findByPK($id) : null;

        if ($apiKey === null) {
            return ActionResult::make()->toast(__('admin-apikey.messages.key_not_found'), 'error');
        }

        ApiKeyMinter::audit('authz.api_key_deleted', $apiKey, [
            'name' => $apiKey->name,
        ]);

        $apiKey->delete();

        return ActionResult::make()
            ->toast(__('admin-apikey.messages.delete_success'), 'success')
            ->reload('api-keys-table')
            ->withDedicatedAudit();
    }
}
