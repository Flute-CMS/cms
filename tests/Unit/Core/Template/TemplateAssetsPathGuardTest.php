<?php

declare(strict_types = 1);

namespace {
    require_once dirname(__DIR__, 3) . '/Support/template_assets_stub.php';
}

namespace Flute\Tests\Unit\Core\Template {
    use Flute\Core\Template\TemplateAssets;
    use Flute\Tests\Support\FluteTestCase;

    final class TemplateAssetsPathGuardTest extends FluteTestCase
    {
        public function test_asset_function_rejects_traversal_before_copying_private_file(): void
        {
            $privateAsset = self::projectPath('storage/private-template-asset.js');
            file_put_contents($privateAsset, 'window.privateAsset = true;');

            try {
                $assets = new TemplateAssets();

                self::assertSame('', $assets->assetFunction('../storage/private-template-asset.js'));
            } finally {
                @unlink($privateAsset);
            }
        }

        public function test_asset_function_rejects_absolute_paths_outside_app(): void
        {
            $privateAsset = self::projectPath('storage/private-template-asset.js');
            file_put_contents($privateAsset, 'window.privateAsset = true;');

            try {
                $assets = new TemplateAssets();

                self::assertSame('', $assets->assetFunction($privateAsset));
            } finally {
                @unlink($privateAsset);
            }
        }
    }
}
