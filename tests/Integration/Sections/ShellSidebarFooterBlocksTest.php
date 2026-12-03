<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Sections;

use Flute\Core\Database\Entities\FooterItem;
use Flute\Core\Database\Entities\FooterSocial;
use Flute\Core\Modules\Studio\Shell\Blocks\ShellCopyright;
use Flute\Core\Modules\Studio\Shell\Blocks\ShellLinks;
use Flute\Core\Modules\Studio\Shell\Blocks\ShellSearch;
use Flute\Core\Modules\Studio\Shell\Blocks\ShellSidebarMenu;
use Flute\Core\Modules\Studio\Shell\Blocks\ShellSocials;
use Flute\Core\Modules\Studio\Shell\Blocks\ShellTheme;
use Flute\Tests\Support\IntegrationTestCase;
use Flute\Tests\Support\Sections\ShellParity;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ShellSidebarFooterBlocksTest extends IntegrationTestCase
{
    use ShellParity;

    /** [class, variant, settings, logged in] */
    public static function cases(): array
    {
        return [
            'sidebar-menu' => [ShellSidebarMenu::class, 'default', [], false],
            'search sidebar' => [ShellSearch::class, 'sidebar', [], true],
            'search header' => [ShellSearch::class, 'default', [], true],
            'theme menu' => [ShellTheme::class, 'default', ['placement' => 'top-end'], false],
            'theme segmented' => [ShellTheme::class, 'segmented', [], false],
            'socials footer' => [ShellSocials::class, 'default', [], false],
            'socials sidebar' => [ShellSocials::class, 'sidebar', [], false],
            'links' => [ShellLinks::class, 'default', [], false],
            'copyright' => [ShellCopyright::class, 'default', [], false],
        ];
    }

    #[DataProvider('cases')]
    public function test_template_matches_view(string $class, string $variant, array $settings, bool $user): void
    {
        $app = $this->bootApp('/rules');

        try {
            if ($user) {
                $this->actAsUser();
            }
            // The site's own footer may be empty: the test brings what these blocks show.
            if ($class === ShellSocials::class) {
                footer()->socials()->add(self::footerSocial());
            }
            if ($class === ShellLinks::class) {
                footer()->add(self::footerItem(9001, 'SEAM-LINK', 'rules'));
            }

            self::assertTrue($class::shown($settings + $class::defaultSettings(), $variant), 'nothing to compare');

            [$blade, $template] = $this->renderBoth($app, $class, $variant, $settings);
            self::assertShellParity($blade, $template, $class);
        } finally {
            $this->forgetUsers();
        }
    }

    public function test_footer_links_keep_mailto_relative_and_anchor_urls(): void
    {
        $app = $this->bootApp('/rules');
        // A relative link is made absolute by the site address, which the shipped config leaves empty.
        config()->set('app.url', 'https://flute.test');
        $item = self::footerItem(9001, 'Contact', null);
        $item->children = [
            self::footerItem(9002, 'Mail us', 'mailto:team@example.com'),
            self::footerItem(9003, 'Rules', 'rules'),
            self::footerItem(9004, 'FAQ', '#faq'),
        ];
        footer()->add($item);

        [$blade, $template] = $this->renderBoth($app, ShellLinks::class);

        self::assertShellParity($blade, $template, ShellLinks::class);
        self::assertStringContainsString('href="mailto:team@example.com"', $template);
        self::assertStringContainsString('href="#faq"', $template);
        self::assertMatchesRegularExpression('~href="https?://[^"]+/rules"~', $template);
    }

    private static function footerSocial(): FooterSocial
    {
        $social = new FooterSocial();
        $social->id = 9101;
        $social->name = 'SEAM-SOCIAL';
        $social->icon = 'si.brands.discord';
        $social->url = 'https://discord.com';

        return $social;
    }

    private static function footerItem(int $id, string $title, ?string $url): FooterItem
    {
        $item = new FooterItem();
        $item->id = $id;
        $item->title = $title;
        $item->icon = null;
        $item->url = $url;
        $item->new_tab = false;

        return $item;
    }
}
