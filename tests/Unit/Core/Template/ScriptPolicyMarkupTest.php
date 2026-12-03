<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Template;

use Flute\Core\Theme\Authoring\ThemeLint;
use Flute\Tests\Support\FluteTestCase;
use Flute\Tests\Support\ProjectFiles;

final class ScriptPolicyMarkupTest extends FluteTestCase
{
    public function test_every_core_and_standard_view_runs_under_the_script_policy(): void
    {
        $offenders = [];

        foreach (['app/Core', 'app/Themes/standard'] as $root) {
            foreach (ProjectFiles::under(self::projectPath($root), '.blade.php') as $file) {
                foreach (ThemeLint::policyIssues((string) file_get_contents($file)) as $issue) {
                    $offenders[] = substr($file, strlen(self::projectPath()) + 1) . ': ' . $issue;
                }
            }
        }

        self::assertSame([], $offenders);
    }

    public function test_the_lint_refuses_what_the_policy_would_block(): void
    {
        self::assertSame([], ThemeLint::policyIssues(
            '<script @nonce>go()</script><script type="application/json">{}</script><script src="/a.js" @nonce></script>'
            . '<img data-img-error="remove" alt="online">',
        ));

        foreach ([
            '<script>go()</script>',
            '<script src="/a.js" defer></script>',
            '<img src="x" onerror="this.remove()">',
            '<form hx-post="/x" hx-on::after-request="go()">',
            '<button type="button"
                onclick="go()">',
        ] as $markup) {
            self::assertNotSame([], ThemeLint::policyIssues($markup), $markup);
        }
    }
}
