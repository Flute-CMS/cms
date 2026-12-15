<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\ApiKey\Handlers;

use Flute\Admin\Packages\ApiKey\Support\ApiKeyMinter;
use Flute\Admin\Packages\ApiKey\Support\ApiKeyPermissions;
use Flute\Admin\Packages\ApiKey\Support\ApiKeyScopes;
use Flute\Admin\Packages\ApiKey\Support\SecretReveal;
use Flute\Admin\Packages\ApiKey\Surfaces\ApiKeyCreateSurface;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\ApiKey;

/**
 * Only the hash is persisted; the one-time plaintext is printed into the reveal card, the only moment it is readable.
 */
final class SaveApiKeyAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $name = trim((string) $ctx->input('name', ''));
        $permissions = ApiKeyPermissions::normalize($ctx->input('permissions', []));

        $errors = [];
        if ($name === '') {
            $errors['name'] = __('validator.required');
        } elseif (ApiKey::findOne(['name' => $name]) !== null) {
            $errors['name'] = __('admin-apikey.messages.name_taken');
        }

        if ($errors !== []) {
            return ActionResult::make()->validationErrors($errors);
        }

        $apiKey = new ApiKey();
        $apiKey->name = $name;
        $apiKey->ownerId = user()->getCurrentUser()?->id;
        $plain = ApiKeyMinter::mintInto($apiKey);
        $apiKey->saveOrFail();

        ApiKeyPermissions::sync($apiKey, $permissions);
        ApiKeyScopes::syncFromInput($apiKey, $ctx->input('access', 'custom'), $ctx->input('scope_state', []));
        $apiKey->saveOrFail();

        ApiKeyMinter::audit('authz.api_key_created', $apiKey, [
            'name' => $apiKey->name,
            'permissions' => ApiKeyPermissions::selected($apiKey),
        ]);

        return SecretReveal::into(
            ActionResult::make(),
            __('admin-apikey.created_alert.title'),
            __('admin-apikey.created_alert.description', ['name' => $apiKey->name]),
            $plain,
        )
            ->toast(__('admin-apikey.messages.save_success'), 'success')
            ->closeSurface(ApiKeyCreateSurface::ID)
            ->reload('api-keys-table')
            ->withDedicatedAudit();
    }
}
