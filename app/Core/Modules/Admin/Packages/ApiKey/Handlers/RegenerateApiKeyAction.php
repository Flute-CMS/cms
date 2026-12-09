<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\ApiKey\Handlers;

use Flute\Admin\Packages\ApiKey\Support\ApiKeyMinter;
use Flute\Admin\Packages\ApiKey\Support\ApiKeyPermissions;
use Flute\Admin\Packages\ApiKey\Support\ApiKeyScopes;
use Flute\Admin\Packages\ApiKey\Support\SecretReveal;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\ApiKey;

/**
 * Regenerates a key's secret: only its hash is persisted and the plaintext is shown once, in the reveal slot.
 * Whoever regenerates takes the key over, so it keeps only what they could grant and acts with their rank.
 */
final class RegenerateApiKeyAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = (int) $ctx->input('id');
        $apiKey = $id > 0 ? ApiKey::findByPK($id) : null;

        if ($apiKey === null) {
            return ActionResult::make()->toast(__('admin-apikey.messages.key_not_found'), 'error');
        }

        $plain = ApiKeyMinter::mintInto($apiKey);
        $apiKey->ownerId = user()->getCurrentUser()?->id;
        ApiKeyPermissions::sync($apiKey, ApiKeyPermissions::selected($apiKey));
        ApiKeyScopes::syncFromState($apiKey, ApiKeyScopes::stateFor($apiKey));
        $apiKey->saveOrFail();

        ApiKeyMinter::audit('authz.api_key_regenerated', $apiKey, [
            'name' => $apiKey->name,
            'permissions' => ApiKeyPermissions::selected($apiKey),
        ]);

        return SecretReveal::into(
            ActionResult::make(),
            __('admin-apikey.created_alert.title'),
            __('admin-apikey.created_alert.description', ['name' => $apiKey->name]),
            $plain,
        )
            ->toast(__('admin-apikey.messages.regenerate_success'), 'success')
            ->reload('api-keys-table')
            ->withDedicatedAudit();
    }
}
