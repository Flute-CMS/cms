<?php

namespace Flute\Tests\Unit\Sections;

use Flute\Core\Modules\Sections\Fields\Field;
use Flute\Core\Modules\Sections\Sections\DataPolicy;
use Flute\Core\Modules\Sections\Sections\Section;
use Flute\Core\Modules\Sections\Sections\SectionMeta;
use Flute\Core\Modules\Sections\Sections\SectionRegistry;
use Flute\Tests\Support\FluteTestCase;

final class FakeSection extends Section
{
    public static function key(): string
    {
        return 'fake';
    }

    public static function meta(): SectionMeta
    {
        return new SectionMeta('sections.fake', 'sl.linear.box', 'test', DataPolicy::none());
    }

    public static function fields(): array
    {
        return [Field::text('title')->required()->max(20)->default('Т')];
    }

    public static function view(): string
    {
        return 'sections::sections.fake';
    }
}

final class SectionRegistryTest extends FluteTestCase
{
    public function test_register_get_has_all(): void
    {
        $registry = new SectionRegistry();
        $registry->register(FakeSection::class);
        self::assertTrue($registry->has('fake'));
        self::assertSame(FakeSection::class, $registry->get('fake'));
        self::assertNull($registry->get('missing'));
        self::assertSame(['fake' => FakeSection::class], $registry->all());
    }

    public function test_duplicate_key_and_non_section_are_rejected(): void
    {
        $registry = new SectionRegistry();
        $registry->register(FakeSection::class);

        $this->expectException(\InvalidArgumentException::class);
        $registry->register(FakeSection::class);
    }

    public function test_non_section_class_is_rejected(): void
    {
        $registry = new SectionRegistry();
        $this->expectException(\InvalidArgumentException::class);
        $registry->register(\stdClass::class);
    }

    public function test_default_settings_come_from_field_defaults(): void
    {
        self::assertSame(['title' => 'Т'], FakeSection::defaultSettings());
    }
}
