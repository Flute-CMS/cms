<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Sections;

use Flute\Core\Modules\Sections\Document\StoredRichText;
use Flute\Core\Modules\Sections\Sections\Catalog\StackSection;
use Flute\Core\Modules\Sections\Sections\Catalog\TextSection;
use Flute\Core\Modules\Sections\Sections\SectionRegistry;
use Flute\Tests\Support\FluteTestCase;

final class StoredRichTextTest extends FluteTestCase
{
    public function test_a_link_saved_before_the_fix_loses_its_address_and_clean_text_stays_as_it_is(): void
    {
        $registry = new SectionRegistry();
        $registry->register(TextSection::class);
        $registry->register(StackSection::class);

        $clean = '<p>Hi <a href="https://example.test/?a=1&amp;b=2">rules</a></p>';
        $doc = [
            'version' => 3,
            'sections' => [
                [
                    'id' => 's_text0001',
                    'type' => 'ui.text',
                    'settings' => ['body' => '<p><a href="javascript:alert(1)">x</a></p>'],
                ],
                [
                    'id' => 's_stack001',
                    'type' => StackSection::key(),
                    'settings' => [],
                    'children' => [['id' => 's_text0002', 'type' => 'ui.text', 'settings' => ['body' => $clean]]],
                ],
            ],
            'i18n' => ['en' => ['s_text0001:body' => ['t' => '<a href="javascript&#58;alert(2)">y</a>', 'h' => 'abc']]],
        ];

        $fixed = StoredRichText::recheck($doc, $registry);

        self::assertSame('<p><a>x</a></p>', $fixed['sections'][0]['settings']['body']);
        self::assertSame('<a>y</a>', $fixed['i18n']['en']['s_text0001:body']['t']);
        self::assertSame('abc', $fixed['i18n']['en']['s_text0001:body']['h']);
        self::assertSame($clean, $fixed['sections'][1]['children'][0]['settings']['body']);
        self::assertSame($fixed, StoredRichText::recheck($fixed, $registry));

        $untouched = $doc;
        unset($untouched['i18n']);
        $untouched['sections'] = [$doc['sections'][1]];
        self::assertSame($untouched, StoredRichText::recheck($untouched, $registry));
    }
}
