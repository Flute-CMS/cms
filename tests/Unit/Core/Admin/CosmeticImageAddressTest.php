<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use Flute\Admin\Packages\AvatarFrames\Support\CosmeticItemWriter;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\AvatarFrame;
use Flute\Core\Enums\CosmeticKind;
use Flute\Tests\Support\FluteTestCase;

final class CosmeticImageAddressTest extends FluteTestCase
{
    public function test_the_image_is_a_web_link_or_a_path_inside_public(): void
    {
        require_once self::projectPath('tests/Support/translator_stub.php');
        require_once self::projectPath('tests/Support/localization_config_stub.php');
        $refused = static fn(string $image): bool => isset(
            CosmeticItemWriter::fill(
                new AvatarFrame(),
                CosmeticKind::Frame,
                new PageContext(['name' => 'Frame', 'image' => $image], [], static fn(): bool => true),
            )['image'],
        );

        self::assertFalse($refused('assets/uploads/frame.png'));
        self::assertFalse($refused('/assets/uploads/frame.png'));
        self::assertFalse($refused('https://cdn.example.test/frame.png'));
        self::assertTrue($refused('../config/database.php'));
        self::assertTrue($refused('assets/../../.env'));
        self::assertTrue($refused('//evil.example/frame.png'));
        self::assertTrue($refused('javascript:alert(1)'));
        self::assertFalse($refused('http://127.0.0.1:8088/assets/uploads/frame.png'));
    }
}
