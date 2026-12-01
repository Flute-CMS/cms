<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\ApiKey\Handlers;

use Flute\Admin\Packages\ApiKey\Support\ApiKeyMinter;
use Flute\Admin\Packages\ApiKey\Support\ApiKeyPermissions;
use Flute\Admin\Packages\ApiKey\Support\ApiKeyScopes;
use Flute\Admin\Packages\ApiKey\Surfaces\ApiKeyEditSurface;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\ApiKey;

/**
 * The secret is never touched here; regenerate is a separate action.
 */
final class UpdateApiKeyAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = (int) $ctx->input('id');
        $apiKey = $id > 0 ? ApiKey::findByPK($id) : null;

        if ($apiKey === null) {
            return ActionResult::make()->toast(__('admin-apikey.messages.key_not_found'), 'error');
        }

        $name = trim((string) $ctx->input('name', ''));
        $permissions = ApiKeyPermissions::normalize($ctx->input('permissions', []));

        $errors = [];
        if ($name === '') {
            $errors['name'] = __('validator.required');
        } else {
            $existing = ApiKey::findOne(['name' => $name]);
            if ($existing !== null && (int) $existing->id !== (int) $apiKey->id) {
                $errors['name'] = __('admin-apikey.messages.name_taken');
            }
        }

        if ($errors !== []) {
            return ActionResult::make()->validationErrors($errors);
        }

        $apiKey->name = $name;
        ApiKeyPermissions::sync($apiKey, $permissions);
        ApiKeyScopes::syncFromInput($apiKey, $ctx->input('access', 'custom'), $ctx->input('scope_state', []));
        $apiKey->saveOrFail();

        ApiKeyMinter::audit('authz.api_key_updated', $apiKey, [
            'name' => $apiKey->name,
            'permissions' => ApiKeyPermissions::selected($apiKey),
        ]);

        return ActionResult::make()
            ->toast(__('admin-apikey.messages.save_success'), 'success')
            ->closeSurface(ApiKeyEditSurface::ID)
            ->reload('api-keys-table')
            ->withDedicatedAudit();
    }
}
