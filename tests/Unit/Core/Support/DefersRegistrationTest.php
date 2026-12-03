<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Support;

use Flute\Core\Contracts\SitemapProvider;
use Flute\Core\Modules\Sections\Sections\SectionRegistry;
use Flute\Core\Sitemap\SitemapProviderRegistry;
use Flute\Core\Support\Concerns\DefersRegistration;
use Flute\Tests\Support\FluteTestCase;

final class DefersRegistrationTest extends FluteTestCase
{
    public function test_a_class_is_built_at_the_first_read_and_keeps_its_place(): void
    {
        $registry = new class {
            use DefersRegistration;

            /** @var list<object> */
            private array $entries = [];

            public function register(object|string $entry): void
            {
                $this->defer($entry, $this->admit(...));
            }

            private function admit(object $entry): void
            {
                $this->entries[] = $entry;
            }

            /** @return list<object> */
            public function all(): array
            {
                $this->settle($this->admit(...));

                return $this->entries;
            }
        };
        $built = 0;
        $first = new \stdClass();
        $last = new \stdClass();

        $registry->register($first);
        $registry->register(static function () use (&$built): object {
            $built++;

            return new \ArrayObject();
        });
        $registry->register($last);
        self::assertSame(0, $built);

        $all = $registry->all();
        $registry->all();

        self::assertSame(1, $built);
        self::assertSame($first, $all[0]);
        self::assertInstanceOf(\ArrayObject::class, $all[1]);
        self::assertSame($last, $all[2]);
    }

    public function test_an_entry_of_a_wrong_type_is_skipped_and_the_rest_stays(): void
    {
        $registry = new SitemapProviderRegistry();
        $good = $this->createStub(SitemapProvider::class);

        $registry->register(\stdClass::class);
        $registry->register($good);

        self::assertSame([$good], $registry->all());
    }

    public function test_a_lazy_section_that_is_no_section_is_dropped_when_read(): void
    {
        $registry = new SectionRegistry();
        $registry->lazy('demo.block', \stdClass::class);

        self::assertNull($registry->get('demo.block'));
        self::assertSame([], $registry->all());
    }
}
