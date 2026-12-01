<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Studio;

use Flute\Core\Modules\Studio\Content\ContentEditor;
use PHPUnit\Framework\TestCase;

/** Whole-document writes by an editor without `sections.css` must not carry node CSS. */
final class ContentEditorCssGateTest extends TestCase
{
    public function testKeepsCurrentCssAndDropsSmuggledCss(): void
    {
        $current = [
            [
                'id' => 'a',
                'css' => 'color: red',
                'classes' => 'card',
                'children' => [['id' => 'b', 'css' => 'margin: 0']],
            ],
        ];
        $incoming = [
            [
                'id' => 'a',
                'css' => '</style><script>x</script>',
                'classes' => 'evil',
                'children' => [[
                    'id' => 'b',
                    'classes' => 'evil',
                ]],
            ],
            ['id' => 'new', 'css' => 'evil', 'classes' => 'evil'],
        ];

        $map = self::call('cssById', $current);
        $result = self::call('keepCss', $incoming, $map);

        self::assertSame('color: red', $result[0]['css']);
        self::assertSame('card', $result[0]['classes']);
        self::assertSame('margin: 0', $result[0]['children'][0]['css']);
        self::assertArrayNotHasKey('classes', $result[0]['children'][0]);
        self::assertArrayNotHasKey('css', $result[1]);
        self::assertArrayNotHasKey('classes', $result[1]);
    }

    private static function call(string $method, mixed ...$args): array
    {
        return ( new \ReflectionMethod(ContentEditor::class, $method) )->invoke(null, ...$args);
    }
}
