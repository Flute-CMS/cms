<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\ApiIntegrations\Handlers;

use Flute\Admin\Packages\ApiIntegrations\Support\IntegrationAudit;
use Flute\Admin\Packages\ApiIntegrations\Support\OAuthClientOptions;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Api\OAuth\OAuthServer;
use Flute\Core\Database\Entities\OAuthClient;

/**
 * Rotates a confidential client's secret: only its hash is stored; the plaintext is revealed once, via an event.
 * Public (PKCE) clients have no secret. Per-record authorization is enforced upstream.
 */
final class RegenerateOAuthSecretAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = (int) $ctx->input('id');
        $client = $id > 0 ? OAuthClient::findByPK($id) : null;

        if ($client === null) {
            return ActionResult::make()->toast(__('admin-api-integrations.oauth.messages.not_found'), 'error');
        }

        // Not isPublic(): a client switched to confidential has no secret yet and gets its first one here.
        if (!$client->confidential) {
            return ActionResult::make()->toast(__('admin-api-integrations.oauth.messages.public_no_secret'), 'info');
        }

        $secret = OAuthClientOptions::generateSecret();
        $client->secret = OAuthClient::hashSecret($secret);
        $client->saveOrFail();
        app(OAuthServer::class)->revokeClientTokens($client->clientId, includeUserTokens: false);

        IntegrationAudit::record('oauth.secret_rotated', 'oauth_client', $client->id, [
            'name' => $client->name,
            'client_id' => $client->clientId,
        ]);

        return ActionResult::make()
            ->toast(__('admin-api-integrations.oauth.messages.secret_rotated'), 'success')
            ->event('flute:oauth.client.revealed', [
                'name' => $client->name,
                'client_id' => $client->clientId,
                'client_secret' => $secret,
                'public' => false,
            ])
            ->reload('oauth-clients-table')
            ->withDedicatedAudit();
    }
}
