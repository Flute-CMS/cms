<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin\UI;

use Flute\Admin\Packages;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Tests\Support\FluteTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;

/**
 * Pins the per-record gate on actions that name one record: the string permission alone cannot tell a policy-covered
 * record apart, so dropping authorizeRecord() is invisible to the permission walk and is caught here.
 */
final class RecordGatedActionsTest extends FluteTestCase
{
    /** @return array<string, array{class-string<Page>, string, string, string}> */
    public static function gated(): array
    {
        $theme = Packages\Theme\Pages\ThemeListPage::class;
        $module = Packages\Modules\Pages\ModuleListPage::class;
        $market = Packages\Marketplace\Pages\MarketplaceListPage::class;
        $roles = Packages\Roles\Pages\RoleEditorPage::class;
        $servers = Packages\Server\Pages\ServerListPage::class;
        $keys = Packages\ApiKey\Pages\ApiKeyListPage::class;
        $currency = Packages\Currency\Pages\CurrencyListPage::class;
        $gateway = Packages\Payment\Pages\GatewayEditPage::class;
        $payments = Packages\Payment\Pages\PaymentListPage::class;
        $social = Packages\Social\Pages\SocialListPage::class;
        $backup = Packages\Backup\Pages\BackupListPage::class;
        $redirects = Packages\Redirects\Pages\RedirectListPage::class;

        return [
            'theme install' => [$theme, 'installTheme', 'themes.install', 'admin.boss'],
            'theme activate' => [$theme, 'activateTheme', 'themes.activate', 'admin.boss'],
            'theme uninstall' => [$theme, 'uninstallTheme', 'themes.uninstall', 'admin.boss'],
            'module install' => [$module, 'installModule', 'modules.install', 'admin.boss'],
            'module activate' => [$module, 'activateModule', 'modules.activate', 'admin.boss'],
            'module disable' => [$module, 'disableModule', 'modules.disable', 'admin.boss'],
            'module update' => [$module, 'updateModule', 'modules.update', 'admin.boss'],
            'module uninstall' => [$module, 'uninstallModule', 'modules.uninstall', 'admin.boss'],
            'marketplace install' => [$market, 'installModule', 'modules.install', 'admin.boss'],
            'marketplace uninstall' => [$market, 'uninstallModule', 'modules.uninstall', 'admin.boss'],
            'role delete' => [$roles, 'deleteRole', 'roles.delete', 'admin.roles'],
            'role save' => [$roles, 'updateRole', 'roles.update', 'admin.roles'],
            'role members add' => [$roles, 'addRoleMembers', 'roles.update', 'admin.roles'],
            'role member remove' => [$roles, 'removeRoleMember', 'roles.update', 'admin.roles'],
            'server delete' => [$servers, 'deleteServer', 'servers.delete', 'admin.servers'],
            'server group delete' => [$servers, 'deleteServerGroup', 'servers.delete', 'admin.servers'],
            'api key delete' => [$keys, 'deleteApiKey', 'api_keys.delete', 'admin.boss'],
            'api key regenerate' => [$keys, 'regenerateApiKey', 'api_keys.regenerate', 'admin.boss'],
            'api key toggle' => [$keys, 'toggleApiKey', 'api_keys.update', 'admin.boss'],
            'currency delete' => [$currency, 'deleteCurrency', 'currency.delete', 'admin.currency'],
            'currency edit' => [$currency, 'editCurrency', 'currency.update', 'admin.currency'],
            'gateway update' => [$gateway, 'updateGateway', 'payment-gateways.update', 'admin.payments'],
            'gateway delete' => [$gateway, 'deleteGateway', 'payment-gateways.delete', 'admin.payments'],
            'gateway toggle' => [$gateway, 'toggleGateway', 'payment-gateways.toggle', 'admin.payments'],
            'gateway list delete' => [$payments, 'deleteGateway', 'payment-gateways.delete', 'admin.payments'],
            'gateway list toggle' => [$payments, 'toggleGateway', 'payment-gateways.toggle', 'admin.payments'],
            'social delete' => [$social, 'deleteSocial', 'socials.delete', 'admin.socials'],
            'social toggle' => [$social, 'toggleSocial', 'socials.toggle', 'admin.socials'],
            'social edit' => [$social, 'editSocial', 'socials.update', 'admin.socials'],
            'backup restore' => [$backup, 'restoreBackup', 'backup.restore', 'admin.boss'],
            'backup delete' => [$backup, 'deleteBackup', 'backup.delete', 'admin.boss'],
            'backup download' => [$backup, 'downloadBackup', 'backup.download', 'admin.boss'],
            'redirect delete' => [$redirects, 'deleteRedirect', 'redirects.delete', 'admin.redirects'],
            'redirect edit' => [$redirects, 'openEditRedirect', 'redirects.update', 'admin.redirects'],
        ];
    }

    /**
     * @param class-string<Page> $class
     */
    #[DataProvider('gated')]
    public function test_action_declares_its_record_gate(
        string $class,
        string $action,
        string $ability,
        string $fallback,
    ): void {
        $ctx = new PageContext([], [], static fn(): bool => true);
        $descriptor = (new ReflectionClass($class))
            ->newInstanceWithoutConstructor()
            ->actions($ctx)
            ->get($action);

        self::assertNotNull($descriptor, "{$class}::{$action} is not registered");
        self::assertSame(
            ['ability' => $ability, 'fallback' => $fallback],
            array_intersect_key($descriptor->recordGuard() ?? [], ['ability' => 1, 'fallback' => 1]),
            "{$class}::{$action} lost or changed authorizeRecord()",
        );
    }
}
