<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Support;

use Flute\Admin\Packages\Server\Services\PanelImportService;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Settings\SettingsPersister;
use Flute\Core\Database\Entities\PanelConnection;

/**
 * Maps submitted credentials onto PanelConnection columns per credential kind.
 * Column usage by kind:
 *   panel        → url + application_key/client_key (by ptla_/ptlc_ prefix)
 *   url_token    → url + client_key (token)
 *   url_user_key → url + application_key (username) + client_key (key)
 *   token        → fixed url + client_key (token)
 */
final class PanelConnectionBuilder
{
    /**
     * Wizard field names: panel_url, api_key, token, username, key.
     */
    public static function applyWizard(PanelConnection $connection, PanelType $type, PageContext $ctx): void
    {
        $connection->type = $type->key;

        switch ($type->credentialKind) {
            case PanelTypeCatalog::KIND_PANEL:
                $connection->url = rtrim(trim((string) $ctx->input('panel_url')), '/');
                $key = trim((string) $ctx->input('api_key'));
                if (PanelImportService::isClientKey($key)) {
                    $connection->client_key = $key;
                } else {
                    $connection->application_key = $key;
                }

                break;
            case PanelTypeCatalog::KIND_URL_TOKEN:
                $connection->url = rtrim(trim((string) $ctx->input('panel_url')), '/');
                $connection->client_key = trim((string) $ctx->input('token'));

                break;
            case PanelTypeCatalog::KIND_URL_USER_KEY:
                $connection->url = rtrim(trim((string) $ctx->input('panel_url')), '/');
                $connection->application_key = trim((string) $ctx->input('username'));
                $connection->client_key = trim((string) $ctx->input('key'));

                break;
            case PanelTypeCatalog::KIND_TOKEN:
                $connection->url = (string) $type->fixedBaseUrl;
                $connection->client_key = trim((string) $ctx->input('token'));

                break;
        }
    }

    /**
     * Connection-form field names: url, application_key, client_key, username,
     * key, token. Empty secret fields keep the stored value (edit never echoes
     * secrets back) unless `{field}__clear` is ticked.
     *
     * @return list<string> secret fields to type again: the address changed and none of them was typed
     */
    public static function applySurface(PanelConnection $connection, PanelType $type, PageContext $ctx): array
    {
        $previousUrl = isset($connection->url) ? $connection->baseUrl() : '';
        $connection->type = $type->key;

        switch ($type->credentialKind) {
            case PanelTypeCatalog::KIND_PANEL:
                $connection->url = rtrim(trim((string) $ctx->input('url')), '/');
                self::setIfPresent($ctx, 'application_key', static fn(string $v) => $connection->application_key = $v);
                self::setIfPresent($ctx, 'client_key', static fn(string $v) => $connection->client_key = $v);

                break;
            case PanelTypeCatalog::KIND_URL_TOKEN:
                $connection->url = rtrim(trim((string) $ctx->input('url')), '/');
                self::setIfPresent($ctx, 'token', static fn(string $v) => $connection->client_key = $v);

                break;
            case PanelTypeCatalog::KIND_URL_USER_KEY:
                $connection->url = rtrim(trim((string) $ctx->input('url')), '/');
                self::setIfPresent($ctx, 'username', static fn(string $v) => $connection->application_key = $v);
                self::setIfPresent($ctx, 'key', static fn(string $v) => $connection->client_key = $v);

                break;
            case PanelTypeCatalog::KIND_TOKEN:
                $connection->url = (string) $type->fixedBaseUrl;
                self::setIfPresent($ctx, 'token', static fn(string $v) => $connection->client_key = $v);

                break;
        }

        foreach (self::secretFields($type) as $field => $column) {
            if (
                trim((string) $ctx->input($field)) === ''
                && filter_var($ctx->input($field . SettingsPersister::CLEAR_SUFFIX, false), FILTER_VALIDATE_BOOLEAN)
            ) {
                $connection->{$column} = null;
            }
        }

        if ($previousUrl === '' || $connection->baseUrl() === $previousUrl) {
            return [];
        }

        // A kept secret must never follow the connection to another host.
        $secrets = self::secretFields($type);
        $empty = [];
        foreach ($secrets as $field => $column) {
            if (trim((string) $ctx->input($field)) === '') {
                $connection->{$column} = null;
                $empty[] = $field;
            }
        }

        return count($empty) === count($secrets) ? $empty : [];
    }

    /** @return array<string, string> form field => column holding a secret */
    private static function secretFields(PanelType $type): array
    {
        return match ($type->credentialKind) {
            PanelTypeCatalog::KIND_PANEL => ['application_key' => 'application_key', 'client_key' => 'client_key'],
            PanelTypeCatalog::KIND_URL_USER_KEY => ['key' => 'client_key'],
            default => ['token' => 'client_key'],
        };
    }

    private static function setIfPresent(PageContext $ctx, string $field, callable $set): void
    {
        $value = trim((string) $ctx->input($field));
        if ($value !== '') {
            $set($value);
        }
    }
}
