<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Sections;

use Flute\Core\Modules\Sections\Document\SectionDocumentException;
use Flute\Core\Modules\Sections\Fields\Field;
use Flute\Core\Modules\Sections\Fields\SettingsValidator;
use Flute\Tests\Support\FluteTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class IconFieldValidationTest extends FluteTestCase
{
    public function test_icon_path_and_empty_value_are_accepted(): void
    {
        self::assertSame('sl.linear.star', $this->validate('sl.linear.star')['icon']);
        self::assertSame('', $this->validate('')['icon']);
    }

    public function test_icon_type_is_exposed_on_the_field(): void
    {
        self::assertSame(Field::ICON, Field::icon('icon')->type());
    }

    public function test_overlong_icon_path_is_rejected(): void
    {
        $this->expectException(SectionDocumentException::class);
        $this->validate('ph.bold.' . str_repeat('a', 80));
    }

    #[DataProvider('invalidIcons')]
    public function test_values_that_are_not_an_icon_path_are_rejected(string $value): void
    {
        try {
            $this->validate($value);
            self::fail('expected exception for: ' . $value);
        } catch (SectionDocumentException $e) {
            self::assertSame('invalid_icon', $e->errors['icon'], $value);
        }
    }

    /** @return array<string, array{string}> */
    public static function invalidIcons(): array
    {
        return [
            'markup' => ['<svg onload=x>'],
            'script scheme' => ['javascript:alert(1)'],
            'path traversal' => ['ph/../../etc'],
            'no package' => ['star'],
            'spaces' => ['sl.linear.star bold'],
        ];
    }

    private function validate(string $value): array
    {
        return ( new SettingsValidator() )->validate(['icon' => $value], [Field::icon('icon')]);
    }
}
