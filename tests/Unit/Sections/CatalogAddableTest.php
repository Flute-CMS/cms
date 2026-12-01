<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Sections;

use Flute\Core\Modules\Sections\Document\SectionDocumentException;
use Flute\Core\Modules\Sections\Fields\SettingsValidator;
use Flute\Core\Modules\Sections\Sections\Section;
use Flute\Tests\Support\FluteTestCase;

/**
 * A block added from the palette starts from defaultSettings(): a required field without a default makes creation fail.
 */
final class CatalogAddableTest extends FluteTestCase
{
    private const ROOTS = [
        __DIR__
            . '/../../../app/Core/Modules/Sections/Sections/Catalog' => 'Flute\\Core\\Modules\\Sections\\Sections\\Catalog\\',
    ];

    public function test_every_section_can_be_created_from_its_own_defaults(): void
    {
        $validator = new SettingsValidator();
        $checked = 0;
        $broken = [];

        foreach (self::sections() as $class) {
            $fields = $class::fields();

            if ($fields === [] || $class::opaqueSettings()) {
                continue;
            }

            try {
                $validator->validate($class::defaultSettings(), $fields);
            } catch (SectionDocumentException $e) {
                $broken[] = $class::key() . ': ' . json_encode($e->errors, JSON_UNESCAPED_UNICODE);
            }

            $checked++;
        }

        self::assertSame(
            [],
            $broken,
            'a required field needs a default, otherwise the block cannot be added from the palette',
        );
        self::assertGreaterThan(15, $checked);
    }

    /** @return list<class-string<Section>> */
    private static function sections(): array
    {
        $out = [];

        foreach (self::ROOTS as $dir => $namespace) {
            foreach ((array) glob($dir . '/*.php') as $file) {
                $class = $namespace . basename((string) $file, '.php');

                if (!class_exists($class) || ( new \ReflectionClass($class) )->isAbstract()) {
                    continue;
                }

                $out[] = $class;
            }
        }

        return $out;
    }
}
