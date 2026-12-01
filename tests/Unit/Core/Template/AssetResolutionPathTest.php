<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Template;

use Flute\Core\Template\Concerns\AssetResolution;
use Flute\Tests\Support\FluteTestCase;
use ReflectionMethod;

/**
 * `applyAssetReplacement()` normalises an asset expression to a repo-relative path.
 * Only the leading app/ is the PSR-4 root: an inner app/ segment is part of the asset path.
 */
final class AssetResolutionPathTest extends FluteTestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        require_once dirname(__DIR__, 3) . '/Support/logs_stub.php';
    }

    public function test_only_the_leading_app_segment_is_stripped(): void
    {
        self::assertSame(
            'Themes/standard/assets/scripts/x.js',
            $this->normalize('app/Themes/standard/assets/scripts/x.js'),
        );
        self::assertSame(
            'Themes/standard/assets/scripts/x.js',
            $this->normalize('/app/Themes/standard/assets/scripts/x.js'),
        );
    }

    public function test_an_inner_app_segment_survives(): void
    {
        self::assertSame(
            'Modules/Example/Resources/assets/scripts/app/main.js',
            $this->normalize('app/Modules/Example/Resources/assets/scripts/app/main.js'),
        );
        self::assertSame('assets/scripts/app/main.js', $this->normalize('assets/scripts/app/main.js'));
    }

    private function normalize(string $expression): string
    {
        $host = new class {
            use AssetResolution;
        };

        $method = new ReflectionMethod($host, 'applyAssetReplacement');
        $method->setAccessible(true);

        return (string) $method->invoke($host, $expression);
    }
}
