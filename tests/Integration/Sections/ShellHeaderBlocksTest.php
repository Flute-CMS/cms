<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Sections;

use Flute\Core\Database\Entities\PaymentGateway;
use Flute\Core\Modules\Payments\Recipients\AccountRecipientResolver;
use Flute\Core\Modules\Sections\Renderer\BlockOverrides;
use Flute\Core\Modules\Sections\Renderer\SectionRenderer;
use Flute\Core\Modules\Sections\Sections\SectionContext;
use Flute\Core\Modules\Sections\Sections\SectionRegistry;
use Flute\Core\Modules\Studio\Shell\Blocks\ShellBalance;
use Flute\Core\Modules\Studio\Shell\Blocks\ShellCrumbs;
use Flute\Core\Modules\Studio\Shell\Blocks\ShellLanguage;
use Flute\Core\Modules\Studio\Shell\Blocks\ShellNavMenu;
use Flute\Core\Modules\Studio\Shell\Blocks\ShellNotifications;
use Flute\Core\Modules\Studio\Shell\Blocks\ShellProfile;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Flute\Tests\Support\IntegrationTestCase;
use Flute\Tests\Support\Sections\ShellParity;
use Flute\Tests\Support\Sections\TemplateOverrides;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ShellHeaderBlocksTest extends IntegrationTestCase
{
    use ShellParity;

    /** [class, variant, settings, logged in] */
    public static function cases(): array
    {
        return [
            'nav-menu' => [ShellNavMenu::class, 'default', [], false],
            'profile guest' => [ShellProfile::class, 'default', [], false],
            'profile user' => [ShellProfile::class, 'default', [], true],
            'notifications' => [ShellNotifications::class, 'default', [], true],
            'language header' => [ShellLanguage::class, 'default', ['placement' => 'bottom-end'], false],
            'language footer' => [ShellLanguage::class, 'footer', ['placement' => 'top-end'], false],
            'balance' => [ShellBalance::class, 'default', [], true],
            'balance guest' => [ShellBalance::class, 'guest', [], false],
            'crumbs' => [ShellCrumbs::class, 'default', [], false],
        ];
    }

    #[DataProvider('cases')]
    public function test_template_matches_view(string $class, string $variant, array $settings, bool $user): void
    {
        $app = $this->bootApp('/rules');
        $gateway = null;

        try {
            if ($user) {
                $this->actAsUser();
            }
            if ($class === ShellBalance::class) {
                $gateway = self::topUpOpen();
            }

            self::assertTrue($class::shown($settings + $class::defaultSettings(), $variant), 'nothing to compare');

            [$blade, $template] = $this->renderBoth($app, $class, $variant, $settings);
            self::assertShellParity($blade, $template, $class);
        } finally {
            $this->forgetUsers();
            if ($gateway !== null) {
                db()->delete('payment_gateways', ['id' => $gateway->id])->run();
                cache()->delete('flute.payment_gateways');
            }
        }
    }

    /** A top-up anyone may make, a guest for another account too: an enabled gateway of the test's own. */
    private static function topUpOpen(): PaymentGateway
    {
        config()->set('app.balance_enabled', true);
        config()->set('lk.guest_topup', true);
        // What the provider registers outside the console.
        app(SurfaceRegistry::class)->add(SurfaceKeys::PAYMENT_RECIPIENT, AccountRecipientResolver::class, 20);

        $gateway = new PaymentGateway();
        $gateway->name = 'PHPUnit shell balance';
        $gateway->adapter = 'PhpunitShellBalance';
        $gateway->image = null;
        $gateway->enabled = true;
        $gateway->saveOrFail();
        cache()->delete('flute.payment_gateways');

        return $gateway;
    }

    public function test_parts_render_only_under_override(): void
    {
        $app = $this->bootApp('/');

        try {
            $this->actAsUser();
            $registry = new SectionRegistry();
            $registry->register(ShellProfile::class);
            $doc = [
                'version' => 3,
                'sections' => [['id' => 'p1', 'type' => 'shell.profile', 'variant' => 'default', 'settings' => []]],
            ];

            $plain = ( new SectionRenderer($registry) )->render($doc, new SectionContext());
            self::assertSame(
                1,
                substr_count($plain, 'data-profile-dropdown'),
                'menu rendered once by the view, not again as a part',
            );

            $app->bind(BlockOverrides::class, new TemplateOverrides($registry));
            $forked = ( new SectionRenderer($registry) )->render($doc, new SectionContext());
            self::assertSame(1, substr_count($forked, 'data-profile-dropdown'));
        } finally {
            $this->forgetUsers();
        }
    }
}
