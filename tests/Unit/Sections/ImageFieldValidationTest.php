<?php

namespace Flute\Tests\Unit\Sections;

use Flute\Core\Modules\Sections\Document\SectionDocumentException;
use Flute\Core\Modules\Sections\Fields\Field;
use Flute\Core\Modules\Sections\Fields\SettingsValidator;
use Flute\Tests\Support\FluteTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class ImageFieldValidationTest extends FluteTestCase
{
    /** @return array<Field> */
    private function fields(): array
    {
        return [Field::image('image')];
    }

    private function validate(string $value): array
    {
        return ( new SettingsValidator() )->validate(['image' => $value], $this->fields());
    }

    public function test_upload_path_is_accepted(): void
    {
        $clean = $this->validate('assets/uploads/x.png');
        self::assertSame('assets/uploads/x.png', $clean['image']);
    }

    public function test_empty_value_is_accepted(): void
    {
        $clean = $this->validate('');
        self::assertSame('', $clean['image']);
    }

    #[DataProvider('invalidImages')]
    public function test_invalid_values_are_rejected(string $value): void
    {
        try {
            $this->validate($value);
            self::fail('expected exception for: ' . $value);
        } catch (SectionDocumentException $e) {
            self::assertSame('invalid_image', $e->errors['image'], $value);
        }
    }

    /** @return array<string, array{string}> */
    public static function invalidImages(): array
    {
        return [
            'path traversal' => ['../etc/passwd'],
            'hotlink url' => ['https://evil/x.png'],
            'svg extension' => ['assets/uploads/x.svg'],
            'dotdot inside assets' => ['assets/../x.png'],
        ];
    }
}
