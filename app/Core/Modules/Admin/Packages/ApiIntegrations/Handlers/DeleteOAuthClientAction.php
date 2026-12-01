<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\ApiIntegrations\Handlers;

use Flute\Admin\Packages\ApiIntegrations\Support\IntegrationAudit;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Api\OAuth\OAuthServer;
use Flute\Core\Database\Entities\OAuthClient;

final class DeleteOAuthClientAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = (int) $ctx->input('id');
        $client = $id > 0 ? OAuthClient::findByPK($id) : null;

        if ($client === null) {
            return ActionResult::make()->toast(__('admin-api-integrations.oauth.messages.not_found'), 'error');
        }

        IntegrationAudit::record('oauth.client_deleted', 'oauth_client', $client->id, [
            'name' => $client->name,
            'client_id' => $client->clientId,
        ]);

        app(OAuthServer::class)->revokeClientTokens($client->clientId, includeUserTokens: true);
        $client->delete();

        return ActionResult::make()
            ->toast(__('admin-api-integrations.oauth.messages.deleted'), 'success')
            ->reload('oauth-clients-table')
            ->withDedicatedAudit();
    }
}
