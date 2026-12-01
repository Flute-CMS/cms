<?php

namespace Flute\Tests\Unit\Sections;

use Flute\Core\Modules\Sections\Document\SectionDocumentException;
use Flute\Core\Modules\Sections\Fields\Field;
use Flute\Core\Modules\Sections\Fields\SettingsValidator;
use Flute\Tests\Support\FluteTestCase;

final class CatalogFieldsTest extends FluteTestCase
{
    public function test_number_accepts_integer_within_range(): void
    {
        $clean = ( new SettingsValidator() )->validate(['limit' => ' 6 '], [Field::number('limit')->range(1, 12)]);
        self::assertSame('6', $clean['limit']);

        $clean = ( new SettingsValidator() )->validate(['limit' => 3], [Field::number('limit')->range(1, 12)]);
        self::assertSame('3', $clean['limit']);
    }

    public function test_number_rejects_non_numeric_and_out_of_range(): void
    {
        try {
            ( new SettingsValidator() )->validate(['limit' => 'abc'], [Field::number('limit')->range(1, 12)]);
            self::fail('expected exception');
        } catch (SectionDocumentException $e) {
            self::assertSame('invalid_number', $e->errors['limit']);
        }

        try {
            ( new SettingsValidator() )->validate(['limit' => '99'], [Field::number('limit')->range(1, 12)]);
            self::fail('expected exception');
        } catch (SectionDocumentException $e) {
            self::assertSame('out_of_range', $e->errors['limit']);
        }

        try {
            ( new SettingsValidator() )->validate(['limit' => '1.5'], [Field::number('limit')]);
            self::fail('expected exception');
        } catch (SectionDocumentException $e) {
            self::assertSame('invalid_number', $e->errors['limit']);
        }
    }

    public function test_select_accepts_only_declared_options(): void
    {
        $field = Field::select('columns')->options(['2' => '2', '3' => '3', '4' => '4'])->default('3');

        $clean = ( new SettingsValidator() )->validate(['columns' => '4'], [$field]);
        self::assertSame('4', $clean['columns']);

        $clean = ( new SettingsValidator() )->validate([], [$field]);
        self::assertSame('3', $clean['columns']);

        try {
            ( new SettingsValidator() )->validate(['columns' => '5'], [$field]);
            self::fail('expected exception');
        } catch (SectionDocumentException $e) {
            self::assertSame('invalid_option', $e->errors['columns']);
        }
    }

    public function test_toggle_normalizes_to_flag_string(): void
    {
        $field = Field::toggle('accent');

        $clean = ( new SettingsValidator() )->validate(['accent' => '1'], [$field]);
        self::assertSame('1', $clean['accent']);

        $clean = ( new SettingsValidator() )->validate(['accent' => '0'], [$field]);
        self::assertSame('', $clean['accent']);

        // a missing checkbox = off
        $clean = ( new SettingsValidator() )->validate([], [$field]);
        self::assertSame('', $clean['accent']);

        // the "on" default fills a missing value
        $clean = ( new SettingsValidator() )->validate([], [Field::toggle('accent')->default('1')]);
        self::assertSame('1', $clean['accent']);

        try {
            ( new SettingsValidator() )->validate(['accent' => ['x']], [$field]);
            self::fail('expected exception');
        } catch (SectionDocumentException $e) {
            self::assertSame('invalid_type', $e->errors['accent']);
        }
    }

    public function test_color_accepts_hex_and_normalizes_case(): void
    {
        $clean = ( new SettingsValidator() )->validate(['bg' => '#A1b2C3'], [Field::color('bg')]);
        self::assertSame('#a1b2c3', $clean['bg']);

        $clean = ( new SettingsValidator() )->validate(['bg' => '#Ff0'], [Field::color('bg')]);
        self::assertSame('#ff0', $clean['bg']);

        $clean = ( new SettingsValidator() )->validate([], [Field::color('bg')]);
        self::assertSame('', $clean['bg']);
    }

    public function test_color_rejects_non_hex_and_css_injection(): void
    {
        foreach (['red', 'url(javascript:x)', '#12345', '#gggggg', 'background:url(x)'] as $bad) {
            try {
                ( new SettingsValidator() )->validate(['bg' => $bad], [Field::color('bg')]);
                self::fail("expected exception for {$bad}");
            } catch (SectionDocumentException $e) {
                self::assertSame('invalid_color', $e->errors['bg'], $bad);
            }
        }
    }

    public function test_server_accepts_positive_integer_id(): void
    {
        $clean = ( new SettingsValidator() )->validate(['srv' => '3'], [Field::server('srv')]);
        self::assertSame('3', $clean['srv']);

        $clean = ( new SettingsValidator() )->validate(['srv' => 7], [Field::server('srv')]);
        self::assertSame('7', $clean['srv']);

        $clean = ( new SettingsValidator() )->validate([], [Field::server('srv')]);
        self::assertSame('', $clean['srv']);
    }

    public function test_server_rejects_zero_negative_and_garbage(): void
    {
        foreach (['0', '-2', 'abc', '1.5', ['3']] as $bad) {
            try {
                ( new SettingsValidator() )->validate(['srv' => $bad], [Field::server('srv')]);
                self::fail('expected exception for ' . json_encode($bad));
            } catch (SectionDocumentException $e) {
                self::assertSame('invalid_server', $e->errors['srv'], json_encode($bad));
            }
        }
    }

    public function test_repeater_validates_rows_and_drops_empty_ones(): void
    {
        $field = Field::repeater('cards')->max(4)->fields([
            Field::text('title')->required()->max(10),
            Field::textarea('text')->max(20),
        ]);

        $clean = ( new SettingsValidator() )->validate(
            [
                'cards' => [
                    ['title' => ' Один ', 'text' => 'текст', 'junk' => 'x'],
                    ['title' => '', 'text' => ''], // an empty form row is dropped
                    ['title' => 'Два'],
                ],
            ],
            [$field],
        );

        self::assertCount(2, $clean['cards']);
        self::assertSame('Один', $clean['cards'][0]['title']);
        self::assertSame('текст', $clean['cards'][0]['text']);
        self::assertArrayNotHasKey('junk', $clean['cards'][0]);
        self::assertSame('Два', $clean['cards'][1]['title']);
        self::assertSame('', $clean['cards'][1]['text']);

        $clean = ( new SettingsValidator() )->validate([], [$field]);
        self::assertSame([], $clean['cards']);
    }

    public function test_repeater_reports_row_paths_and_required_subfields(): void
    {
        $field = Field::repeater('items')->fields([
            Field::text('question')->required()->max(10),
            Field::textarea('answer')->max(20),
        ]);

        // a partly filled row with an empty required subfield: the error carries the row's path
        try {
            ( new SettingsValidator() )->validate(['items' => [['question' => '', 'answer' => 'есть']]], [$field]);
            self::fail('expected exception');
        } catch (SectionDocumentException $e) {
            self::assertSame('required', $e->errors['items.0.question']);
        }

        try {
            ( new SettingsValidator() )->validate(['items' => [['question' => ['x']]]], [$field]);
            self::fail('expected exception');
        } catch (SectionDocumentException $e) {
            self::assertSame('invalid_type', $e->errors['items.0.question']);
        }
    }

    public function test_repeater_enforces_item_cap_and_row_shape(): void
    {
        $field = Field::repeater('items')
            ->max(2)
            ->item('sections.studio.rows.question')
            ->fields([
                Field::text('question')->required(),
            ]);

        try {
            ( new SettingsValidator() )->validate([
                'items' => [
                    ['question' => '1'],
                    ['question' => '2'],
                    ['question' => '3'],
                ],
            ], [$field]);
            self::fail('expected exception');
        } catch (SectionDocumentException $e) {
            self::assertSame('too_many', $e->errors['items']);
            self::assertSame(['max' => 2, 'item' => 'sections.studio.rows.question'], $e->limits['items']);
        }

        try {
            ( new SettingsValidator() )->validate(['items' => 'nope'], [$field]);
            self::fail('expected exception');
        } catch (SectionDocumentException $e) {
            self::assertSame('invalid_type', $e->errors['items']);
        }

        try {
            ( new SettingsValidator() )->validate(['items' => ['nope']], [$field]);
            self::fail('expected exception');
        } catch (SectionDocumentException $e) {
            self::assertSame('invalid', $e->errors['items.0']);
        }
    }
}
