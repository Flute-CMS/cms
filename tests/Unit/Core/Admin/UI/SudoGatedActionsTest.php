<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin\UI;

use Flute\Admin\Packages;
use Flute\Admin\Packages\MainSettings\Pages\SettingsPage;
use Flute\Admin\Packages\MainSettings\Services\Settings\FooterSection;
use Flute\Admin\Packages\MainSettings\Services\Settings\MailingSection;
use Flute\Admin\Packages\MainSettings\Services\Settings\SecuritySection;
use Flute\Admin\Packages\MainSettings\Services\Settings\SiteSection;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Settings\SettingsRegistry;
use Flute\Core\Authorization\ElevationClass;
use Flute\Core\Modules\Profile\Controllers\ProfileAdminActionsController;
use Flute\Core\Modules\Studio\Scripts\SiteScript;
use Flute\Core\Modules\Studio\Skeleton\SkeletonStore;
use Flute\Core\Modules\Studio\Wire\StudioScriptsSurface;
use Flute\Core\Modules\Studio\Wire\StudioSiteSurface;
use Flute\Core\Modules\Studio\Wire\StudioSkeletonSurface;
use Flute\Core\Router\Annotations\Post;
use Flute\Core\Wire\Surfaces\TwoFactorWireSurface;
use Flute\Tests\Support\FluteTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Pins the sudo-mode perimeter: every admin action that loads code, hands out
 * credentials or changes who holds power must stay behind
 * ActionDescriptor::requiresElevation(). Removing one is a security change, and so is
 * moving one to the moderation class: only what a second moderator can take back belongs there.
 */
final class SudoGatedActionsTest extends FluteTestCase
{
    /** Rows of {@see self::gated()} asked as moderation; every other row is strict. */
    private const MODERATION = [
        'player card ban',
        'player card unban',
        'player card sessions clear',
        'player card session end',
        'player card email verify',
    ];

    /** @return array<string, array{0: class-string, 1: string, 2?: array<string, mixed>}> */
    public static function gated(): array
    {
        return [
            'module install' => [Packages\Modules\Pages\ModuleListPage::class, 'installModule'],
            'module activate' => [Packages\Modules\Pages\ModuleListPage::class, 'activateModule'],
            'module toggle' => [Packages\Modules\Pages\ModuleListPage::class, 'toggleModule'],
            'module update' => [Packages\Modules\Pages\ModuleListPage::class, 'updateModule'],
            'module bulk activate' => [Packages\Modules\Pages\ModuleListPage::class, 'bulkActivateModules'],
            'module uninstall' => [Packages\Modules\Pages\ModuleListPage::class, 'uninstallModule'],
            'module bulk uninstall' => [Packages\Modules\Pages\ModuleListPage::class, 'bulkUninstallModules'],
            'marketplace install' => [Packages\Marketplace\Pages\MarketplaceListPage::class, 'installModule'],
            'marketplace activate' => [Packages\Marketplace\Pages\MarketplaceListPage::class, 'activateModule'],
            'theme install' => [Packages\Theme\Pages\ThemeListPage::class, 'installTheme'],
            'theme activate' => [Packages\Theme\Pages\ThemeListPage::class, 'activateTheme'],
            'theme delete' => [Packages\Theme\Pages\ThemeListPage::class, 'uninstallTheme'],
            'marketplace uninstall' => [Packages\Marketplace\Pages\MarketplaceListPage::class, 'uninstallModule'],
            'update apply' => [Packages\Update\Pages\UpdateCenterPage::class, 'applyUpdate'],
            'update bulk' => [Packages\Update\Pages\UpdateCenterPage::class, 'bulkApplyUpdates'],
            'update channel' => [Packages\Update\Pages\UpdateCenterPage::class, 'switchChannel'],
            'backup restore' => [Packages\Backup\Pages\BackupListPage::class, 'restoreBackup'],
            'backup download' => [Packages\Backup\Pages\BackupListPage::class, 'downloadBackup'],
            'backup delete' => [Packages\Backup\Pages\BackupListPage::class, 'deleteBackup'],
            'backup bulk delete' => [Packages\Backup\Pages\BackupListPage::class, 'bulkDeleteBackups'],
            'api key regenerate' => [Packages\ApiKey\Pages\ApiKeyListPage::class, 'regenerateApiKey'],
            'api key create' => [Packages\ApiKey\Surfaces\ApiKeyCreateSurface::class, 'save'],
            'api key edit (scopes)' => [Packages\ApiKey\Surfaces\ApiKeyEditSurface::class, 'update'],
            'oauth edit (scopes, redirects)' => [
                Packages\ApiIntegrations\Surfaces\OAuthClientEditSurface::class,
                'update',
            ],
            'oauth secret' => [Packages\ApiIntegrations\Pages\OAuthClientListPage::class, 'regenerateOAuthSecret'],
            'oauth create' => [Packages\ApiIntegrations\Surfaces\OAuthClientCreateSurface::class, 'save'],
            'webhook create' => [Packages\ApiIntegrations\Surfaces\WebhookCreateSurface::class, 'save'],
            'webhook edit' => [Packages\ApiIntegrations\Surfaces\WebhookEditSurface::class, 'update'],
            'gateway create (wizard keys)' => [Packages\Payment\Pages\GatewayAddPage::class, 'addKeys'],
            'gateway wizard module enable' => [Packages\Payment\Pages\GatewayAddPage::class, 'enableProviderModule'],
            'gateway update' => [Packages\Payment\Pages\GatewayEditPage::class, 'updateGateway'],
            'invoice refund' => [Packages\Payment\Surfaces\InvoiceRefundSurface::class, 'refund'],
            'invoice chargeback' => [Packages\Payment\Surfaces\InvoiceChargebackSurface::class, 'chargeback'],
            'purchases unblock' => [Packages\Payment\Pages\InvoiceViewPage::class, 'unblockPurchases'],
            'invoice mark paid' => [Packages\Payment\Pages\InvoiceViewPage::class, 'markInvoicePaid'],
            'invoice mark paid (open amount)' => [Packages\Payment\Surfaces\InvoiceMarkPaidSurface::class, 'markPaid'],
            'invoices bulk mark paid' => [Packages\Payment\Pages\InvoiceListPage::class, 'bulkMarkInvoicesPaid'],
            'gateway notification replay' => [Packages\Payment\Surfaces\WebhookEventSurface::class, 'replay'],
            'role create' => [Packages\Roles\Surfaces\RoleCreateSurface::class, 'createRole'],
            'role save (display + permissions)' => [Packages\Roles\Pages\RoleEditorPage::class, 'updateRole'],
            'role delete' => [Packages\Roles\Pages\RoleEditorPage::class, 'deleteRole'],
            'role members add' => [Packages\Roles\Pages\RoleEditorPage::class, 'addRoleMembers'],
            'role member remove' => [Packages\Roles\Pages\RoleEditorPage::class, 'removeRoleMember'],
            'server connect token reset' => [Packages\Server\Surfaces\ServerEditSurface::class, 'resetConnectToken'],
            'panel connection save' => [Packages\Server\Surfaces\PanelConnectionSurface::class, 'save'],
            'panel console command' => [Packages\Server\Surfaces\ServerEditSurface::class, 'sendPanelCommand'],
            'panel import saving the keys' => [
                Packages\Server\Pages\ServerImportPage::class,
                'fetchPanelServers',
                ['save_connection' => '1'],
            ],
            'flute key connect' => [Packages\MainSettings\Surfaces\FluteKeySurface::class, 'connectKey'],
            'flute key disconnect' => [Packages\MainSettings\Surfaces\FluteKeySurface::class, 'disconnectKey'],
            'user edit' => [Packages\User\Surfaces\UserEditSurface::class, 'update'],
            'user password' => [Packages\User\Surfaces\UserEditSurface::class, 'resetPassword'],
            'user social link add' => [Packages\User\Surfaces\UserEditSurface::class, 'addSocial'],
            'role reorder' => [Packages\Roles\Pages\RoleEditorPage::class, 'reorderRoles'],
            'player card role assign' => [Packages\Players\Surfaces\PlayerRoleSurface::class, 'assign'],
            'player card role extend' => [Packages\Players\Pages\PlayerCardPage::class, 'extendUserRole'],
            'player card role revoke' => [Packages\Players\Pages\PlayerCardPage::class, 'revokeUserRole'],
            'player card data erase' => [Packages\Players\Pages\PlayerCardPage::class, 'eraseUserData'],
            'player card user delete' => [Packages\Players\Pages\PlayerCardPage::class, 'deleteUser'],
            'player card two-factor reset' => [Packages\Players\Pages\PlayerCardPage::class, 'resetUserTwoFactor'],
            'player card pending email apply' => [Packages\Players\Pages\PlayerCardPage::class, 'applyPendingEmail'],
            'player card ban' => [Packages\Players\Surfaces\PlayerBanSurface::class, 'ban'],
            'player card unban' => [Packages\Players\Pages\PlayerCardPage::class, 'unblockUser'],
            'player card sessions clear' => [Packages\Players\Pages\PlayerCardPage::class, 'clearUserSessions'],
            'player card session end' => [Packages\Players\Pages\PlayerCardPage::class, 'terminateSession'],
            'player card email verify' => [Packages\Players\Pages\PlayerCardPage::class, 'verifyUserEmail'],
            'player merge' => [Packages\Players\Pages\PlayerCardPage::class, 'mergePlayer'],
            'player unmerge' => [Packages\Players\Pages\PlayerCardPage::class, 'unmergePlayer'],
            'player identity unlink' => [Packages\Players\Pages\PlayerCardPage::class, 'unlinkIdentity'],
            'player balance adjust' => [Packages\Players\Surfaces\PlayerBalanceSurface::class, 'adjust'],
            'cosmetic pack from url' => [Packages\Cosmetics\Pages\CosmeticPackListPage::class, 'installFromUrl'],
            'cosmetic pack git token' => [
                Packages\Cosmetics\Pages\CosmeticPackListPage::class,
                'savePackSource',
                ['token' => 'ghp_x'],
            ],
            'cosmetic pack install with token' => [
                Packages\Cosmetics\Pages\CosmeticPackListPage::class,
                'installPack',
                ['token' => 'ghp_x'],
            ],
            'discord bot keys' => [Packages\Roles\Pages\RoleEditorPage::class, 'saveDiscordKeys'],
            'studio site script publish' => [StudioSiteSurface::class, 'publish', ['layers' => [SiteScript::LAYER]]],
            'studio site template publish' => [
                StudioSiteSurface::class,
                'publish',
                ['layers' => [SkeletonStore::LAYER]],
            ],
            'studio live version rollback' => [StudioSiteSurface::class, 'rollback'],
            'studio site script undo' => [StudioSiteSurface::class, 'restore', ['layer' => SiteScript::LAYER]],
            'studio site template undo' => [StudioSiteSurface::class, 'restore', ['layer' => SkeletonStore::LAYER]],
            'studio site script save' => [StudioScriptsSurface::class, 'save'],
            'studio site script reset' => [StudioScriptsSurface::class, 'reset'],
            'studio site template save' => [StudioSkeletonSurface::class, 'save'],
            'studio site template reset' => [StudioSkeletonSurface::class, 'reset'],
            'first two-factor setup start' => [TwoFactorWireSurface::class, 'startSetup'],
            'first two-factor setup confirm' => [TwoFactorWireSurface::class, 'confirmSetup'],
        ];
    }

    /**
     * @param class-string $class
     * @param array<string, mixed> $input
     */
    #[DataProvider('gated')]
    public function test_action_requires_elevation(string $class, string $action, array $input = []): void
    {
        $ctx = new PageContext($input, [], static fn(): bool => true);
        $descriptor = (new \ReflectionClass($class))
            ->newInstanceWithoutConstructor()
            ->actions($ctx)
            ->get($action);

        self::assertNotNull($descriptor, "{$class}::{$action} is not registered");
        self::assertTrue($descriptor->needsElevation($ctx), "{$class}::{$action} lost requiresElevation()");
        $moderation = in_array($this->dataName(), self::MODERATION, true);
        self::assertSame(
            $moderation ? ElevationClass::Moderation : ElevationClass::Strict,
            $descriptor->elevationClass(),
            "{$class}::{$action} changed its class",
        );
        if ($moderation) {
            self::assertSame(
                999_001,
                $descriptor->elevationAccount(new PageContext(['id' => '999001'], [], static fn(): bool => true)),
                "{$class}::{$action} must name the account, or one's own account stops being strict",
            );
        }
    }

    public function test_the_moderation_rows_cover_exactly_the_listed_actions(): void
    {
        self::assertSame([], array_diff(self::MODERATION, array_keys(self::gated())));
    }

    public function test_profile_card_power_actions_require_elevation(): void
    {
        $routes = [];
        foreach (( new \ReflectionClass(ProfileAdminActionsController::class) )->getMethods() as $method) {
            foreach ($method->getAttributes(Post::class) as $attribute) {
                $route = $attribute->newInstance();
                $gates = array_values(array_filter($route->getMiddleware(), static fn(string $name): bool => str_starts_with(
                    $name,
                    'elevated',
                )));
                $routes[substr((string) strrchr($route->getUri(), '/'), 1)] = $gates;
            }
        }
        ksort($routes);

        self::assertSame(
            [
                'add-balance' => ['elevated'],
                'ban' => ['elevated:moderation,id'],
                'clear-sessions' => ['elevated:moderation,id'],
                'remove-balance' => ['elevated'],
                'toggle-approved' => ['elevated:moderation,id'],
                'toggle-verified' => ['elevated:moderation,id'],
                'unban' => ['elevated:moderation,id'],
            ],
            $routes,
        );
    }

    public function test_studio_publish_without_code_layers_needs_no_elevation(): void
    {
        $ctx = new PageContext(['layers' => ['texts', 'css', 'theme']], [], static fn(): bool => true);
        $descriptor = (new \ReflectionClass(StudioSiteSurface::class))
            ->newInstanceWithoutConstructor()
            ->actions($ctx)
            ->get('publish');

        self::assertNotNull($descriptor);
        self::assertFalse($descriptor->needsElevation($ctx));
    }

    /**
     * Settings sudo is per field: secrets, mail transport and security policy
     * prompt when they change; site name, footer and SEO never do.
     */
    public function test_settings_sudo_follows_sensitive_fields(): void
    {
        $registry = new SettingsRegistry();
        foreach ([
            SiteSection::class,
            FooterSection::class,
            MailingSection::class,
            SecuritySection::class,
        ] as $section) {
            ( new $section() )->register($registry);
        }

        $sensitive = [];
        foreach (['site', 'footer', 'mailing', 'security'] as $id) {
            foreach ($registry->definitionsFor($id) as $definition) {
                if ($definition->sensitive) {
                    $sensitive[] = $definition->key;
                }
            }
        }

        foreach ([
            'app.url',
            'mail.host',
            'mail.password',
            'auth.step_up_enabled',
            'auth.two_factor.force',
            'auth.captcha.recaptcha.secret_key',
            'auth.captcha.turnstile.secret_key',
        ] as $key) {
            self::assertContains($key, $sensitive, "{$key} lost ->sensitive()");
        }
        foreach (['app.name', 'app.copyright', 'app.footer_description', 'mail.from'] as $key) {
            self::assertNotContains($key, $sensitive, "{$key} must save without sudo");
        }

        require_once self::projectPath('tests/Support/translator_stub.php');
        $stored = static fn(string $key): mixed => (
            [
                'mail.password' => 'old',
                'auth.step_up_enabled' => true,
                'auth.elevation_ttl' => 900,
                'auth.elevation_max' => 14400,
                'auth.elevation_moderation_ttl' => 43200,
            ][$key] ?? null
        );
        $labels = static fn(array $input): array => SettingsPage::sensitiveChangeLabels(
            new PageContext($input, [], static fn(): bool => true),
            $registry,
            $stored,
        );

        self::assertSame([], $labels(['_section' => 'site', 'name' => 'New name']));
        self::assertSame([], $labels(['_section' => 'mailing', 'password' => 'old', 'from' => 'a@b.c']));
        self::assertCount(1, $labels(['_section' => 'mailing', 'password' => 'new']));

        $asked = ['_section' => 'security', 'elevation_ttl' => '900', 'elevation_max' => '14400'];
        $same = $asked + ['step_up' => 'sensitive', 'elevation_moderation_ttl' => '43200'];

        self::assertSame([], $labels($same), 'saving the section as stored never prompts');
        self::assertSame(
            ['admin-main-settings.labels.step_up'],
            $labels(['_section' => 'security', 'step_up' => 'never']),
        );
        self::assertSame(
            ['admin-main-settings.labels.elevation_moderation_ttl'],
            $labels($asked + ['step_up' => 'all']),
        );
        self::assertSame(['admin-main-settings.labels.elevation_ttl'], $labels(['elevation_ttl' => '7200'] + $same));
        self::assertSame(['admin-main-settings.labels.elevation_max'], $labels(['elevation_max' => '86400'] + $same));
        self::assertSame(['admin-main-settings.labels.elevation_moderation_ttl'], $labels([
            'elevation_moderation_ttl' => '604800',
        ] + $same));
        self::assertSame([], $labels(['step_up' => 'sometimes'] + $same), 'a word outside the choice changes nothing');
    }
}
