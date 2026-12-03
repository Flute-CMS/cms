<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\ApiIntegrations\Handlers;

use Flute\Admin\Packages\ApiIntegrations\Support\IntegrationAudit;
use Flute\Admin\Packages\ApiIntegrations\Support\OAuthClientOptions;
use Flute\Admin\Packages\ApiIntegrations\Surfaces\OAuthClientEditSurface;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Api\OAuth\OAuthServer;
use Flute\Core\Database\Entities\OAuthClient;

final class UpdateOAuthClientAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = (int) $ctx->input('id');
        $client = $id > 0 ? OAuthClient::findByPK($id) : null;

        if ($client === null) {
            return ActionResult::make()->toast(__('admin-api-integrations.oauth.messages.not_found'), 'error');
        }

        $name = trim((string) $ctx->input('name', ''));
        $redirects = OAuthClientOptions::sanitizeRedirects($ctx->input('redirect_uris', ''));

        $errors = [];
        if ($name === '') {
            $errors['name'] = __('validator.required');
        }
        if ($redirects === [] || OAuthClientOptions::hasRejectedRedirect($ctx->input('redirect_uris', ''))) {
            $errors['redirect_uris'] = __('admin-api-integrations.oauth.messages.redirect_required');
        }

        if ($errors !== []) {
            return ActionResult::make()->validationErrors($errors);
        }

        $scopes = OAuthClientOptions::sanitizeScopes($ctx->input('scopes', []));
        $confidential = (bool) $ctx->input('confidential', $client->confidential);
        $narrowed =
            array_diff($client->scopes, $scopes) !== []
            || array_diff($client->redirectUris, $redirects) !== []
            || $client->confidential !== $confidential;

        $client->name = $name;
        $client->redirectUris = $redirects;
        $client->scopes = $scopes;
        $client->grants = OAuthClientOptions::sanitizeGrants($ctx->input('grants', []));
        $client->confidential = $confidential;
        if (!$confidential) {
            $client->secret = null;
        }
        $client->saveOrFail();

        if ($narrowed) {
            app(OAuthServer::class)->revokeClientTokens($client->clientId, includeUserTokens: true);
        }

        IntegrationAudit::record('oauth.client_updated', 'oauth_client', $client->id, [
            'name' => $client->name,
            'client_id' => $client->clientId,
            'scopes' => $client->scopes,
            'grants' => $client->grants,
        ]);

        return ActionResult::make()
            ->toast(__('admin-api-integrations.oauth.messages.updated'), 'success')
            ->closeSurface(OAuthClientEditSurface::ID)
            ->reload('oauth-clients-table')
            ->withDedicatedAudit();
    }
}
