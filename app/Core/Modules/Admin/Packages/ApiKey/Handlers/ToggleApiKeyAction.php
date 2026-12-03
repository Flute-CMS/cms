<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\ApiKey\Handlers;

use Flute\Admin\Packages\ApiKey\Support\ApiKeyMinter;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\ApiKey;

/**
 * Enables or disables a key without destroying it: a disabled key stops authenticating at once, keeping its scopes and audit trail.
 */
final class ToggleApiKeyAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = (int) $ctx->input('id');
        $apiKey = $id > 0 ? ApiKey::findByPK($id) : null;

        if ($apiKey === null) {
            return ActionResult::make()->toast(__('admin-apikey.messages.key_not_found'), 'error');
        }

        $apiKey->isActive = !$apiKey->isActive;
        $apiKey->saveOrFail();

        ApiKeyMinter::audit($apiKey->isActive ? 'authz.api_key_enabled' : 'authz.api_key_disabled', $apiKey, [
            'name' => $apiKey->name,
        ]);

        return ActionResult::make()
            ->toast(
                __($apiKey->isActive ? 'admin-apikey.messages.enabled' : 'admin-apikey.messages.disabled'),
                'success',
            )
            ->reload('api-keys-table')
            ->withDedicatedAudit();
    }
}
