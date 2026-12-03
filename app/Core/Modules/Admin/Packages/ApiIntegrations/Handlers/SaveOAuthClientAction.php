<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\ApiIntegrations\Handlers;

use DateTimeImmutable;
use Flute\Admin\Packages\ApiIntegrations\Support\IntegrationAudit;
use Flute\Admin\Packages\ApiIntegrations\Support\OAuthClientOptions;
use Flute\Admin\Packages\ApiIntegrations\Surfaces\OAuthClientCreateSurface;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\OAuthClient;

final class SaveOAuthClientAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $name = trim((string) $ctx->input('name', ''));
        $redirects = OAuthClientOptions::sanitizeRedirects($ctx->input('redirect_uris', ''));
        $scopes = OAuthClientOptions::sanitizeScopes($ctx->input('scopes', []));
        $grants = OAuthClientOptions::sanitizeGrants($ctx->input('grants', []));
        $confidential = (bool) $ctx->input('confidential', false);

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

        $secret = $confidential ? OAuthClientOptions::generateSecret() : null;

        $client = new OAuthClient();
        $client->clientId = OAuthClientOptions::generateClientId();
        $client->secret = $secret !== null ? OAuthClient::hashSecret($secret) : null;
        $client->name = $name;
        $client->redirectUris = $redirects;
        $client->scopes = $scopes;
        $client->grants = $grants;
        $client->confidential = $confidential;
        $client->createdAt = new DateTimeImmutable();
        $client->saveOrFail();

        IntegrationAudit::record('oauth.client_created', 'oauth_client', $client->id, [
            'name' => $client->name,
            'client_id' => $client->clientId,
            'scopes' => $client->scopes,
            'grants' => $client->grants,
            'confidential' => $client->confidential,
        ]);

        return ActionResult::make()
            ->toast(
                __('admin-api-integrations.oauth.messages.' . ( $secret === null ? 'created_public' : 'created' )),
                'success',
            )
            ->event('flute:oauth.client.revealed', [
                'name' => $client->name,
                'client_id' => $client->clientId,
                'client_secret' => $secret ?? '',
                'public' => $secret === null,
            ])
            ->closeSurface(OAuthClientCreateSurface::ID)
            ->reload('oauth-clients-table')
            ->withDedicatedAudit();
    }
}
