<?php

declare(strict_types = 1);

namespace Flute\Tests\Architecture;

use Flute\Tests\Support\FluteTestCase;

/**
 * Module-isolation lint: green against the committed baseline; fixtures prove new violations fail.
 */
final class ModuleIsolationTest extends FluteTestCase
{
    private static function analyzer(string $path): ModuleIsolationAnalyzer
    {
        require_once self::projectPath('tests/Architecture/ModuleIsolationAnalyzer.php');

        return new ModuleIsolationAnalyzer($path);
    }

    /**
     * @return list<string>
     */
    private static function baseline(): array
    {
        $baseline = require self::projectPath('tests/Architecture/module-isolation-baseline.php');

        return is_array($baseline) ? $baseline : [];
    }

    public function test_live_tree_has_no_new_isolation_violations(): void
    {
        $analyzer = self::analyzer(self::projectPath('app/Modules'));
        $baseline = self::baseline();

        $new = [];
        foreach ($analyzer->analyze() as $violation) {
            $signature = ModuleIsolationAnalyzer::signature($violation);
            if (!in_array($signature, $baseline, true)) {
                $new[] = $signature . ' (' . $violation['file'] . ')';
            }
        }

        self::assertSame(
            [],
            $new,
            "New module-isolation violations detected (not in baseline):\n"
            . implode("\n", $new)
            . "\n\nFix the import (use the other module's \\Contracts\\ or \\Services\\ and declare it in"
            . ' module.json), or — only for an accepted pre-existing case — add it to'
            . ' tests/Architecture/module-isolation-baseline.php.',
        );
    }

    public function test_new_violation_in_fixture_is_detected(): void
    {
        $analyzer = self::analyzer(self::projectPath('tests/Architecture/Fixtures/modules'));

        $signatures = array_map(static fn(array $v): string => ModuleIsolationAnalyzer::signature(
            $v,
        ), $analyzer->analyze());

        // Beta\Internal reached from Alpha → private import.
        self::assertContains('private_import|Alpha->Beta|Flute\\Modules\\Beta\\Internal\\SecretEngine', $signatures);

        // Gamma is not declared in Alpha's module.json → undeclared dependency.
        self::assertContains(
            'undeclared_dependency|Alpha->Gamma|Flute\\Modules\\Gamma\\Repositories\\GammaRepository',
            $signatures,
        );

        // Gamma\Repositories is also a private import.
        self::assertContains(
            'private_import|Alpha->Gamma|Flute\\Modules\\Gamma\\Repositories\\GammaRepository',
            $signatures,
        );

        // Beta\Services (public, declared) must NOT be flagged.
        foreach ($signatures as $signature) {
            self::assertStringNotContainsString('Beta\\Services\\BetaService', $signature);
        }
    }

    public function test_clean_fixture_has_no_violations(): void
    {
        $analyzer = self::analyzer(self::projectPath('tests/Architecture/Fixtures/clean'));

        self::assertSame([], $analyzer->analyze());
    }

    public function test_empty_or_missing_modules_path_is_safe(): void
    {
        $analyzer = self::analyzer(self::projectPath('tests/Architecture/Fixtures/__does_not_exist__'));

        self::assertSame([], $analyzer->analyze());
    }
}
