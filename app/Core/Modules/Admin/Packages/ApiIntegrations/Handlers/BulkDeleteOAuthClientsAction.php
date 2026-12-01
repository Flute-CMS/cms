<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\ApiIntegrations\Handlers;

use Flute\Admin\Packages\ApiIntegrations\Support\IntegrationAudit;
use Flute\Admin\Support\SelectedIdNormalizer;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Api\OAuth\OAuthServer;
use Flute\Core\Authorization\AdminAuthorization;
use Flute\Core\Database\Entities\OAuthClient;
use Throwable;

/**
 * Bulk-delete the selected OAuth clients; each id is authorized per record, so one forbidden row never fails the batch.
 */
final class BulkDeleteOAuthClientsAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $ids = SelectedIdNormalizer::normalize($ctx->input('selected'));
        if ($ids === []) {
            return ActionResult::make()->toast(__('admin-api-integrations.messages.nothing_selected'), 'info');
        }

        $auth = app(AdminAuthorization::class);
        $done = 0;
        $skipped = 0;

        foreach ($ids as $id) {
            $client = OAuthClient::findByPK($id);
            if ($client === null) {
                $skipped++;
                continue;
            }

            try {
                $auth->authorizeRecord($client, 'oauth_clients.delete', 'admin.boss');
            } catch (Throwable) {
                $skipped++;
                continue;
            }

            IntegrationAudit::record('oauth.client_deleted', 'oauth_client', $client->id, [
                'name' => $client->name,
                'client_id' => $client->clientId,
            ]);

            app(OAuthServer::class)->revokeClientTokens($client->clientId, includeUserTokens: true);
            $client->delete();
            $done++;
        }

        return ActionResult::make()
            ->toast(
                sprintf('%s: %d (skipped %d)', __('admin-api-integrations.oauth.messages.deleted'), $done, $skipped),
                $done > 0 ? 'success' : 'info',
            )
            ->reload('oauth-clients-table')
            ->withDedicatedAudit();
    }
}
