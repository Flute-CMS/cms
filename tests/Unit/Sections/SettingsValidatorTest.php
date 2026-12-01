<?php

namespace Flute\Tests\Unit\Sections;

use Flute\Core\Modules\Sections\Document\SectionDocumentException;
use Flute\Core\Modules\Sections\Fields\Field;
use Flute\Core\Modules\Sections\Fields\SettingsValidator;
use Flute\Tests\Support\FluteTestCase;

final class SettingsValidatorTest extends FluteTestCase
{
    private function fields(): array
    {
        return [
            Field::text('title')->required()->max(10),
            Field::textarea('subtitle')->max(20),
            Field::link('url'),
        ];
    }

    public function test_unknown_keys_are_dropped_and_values_trimmed(): void
    {
        $clean = ( new SettingsValidator() )->validate([
            'title' => '  Привет ',
            'hacker' => 'x',
            'url' => '/ok',
        ], $this->fields());
        self::assertSame('Привет', $clean['title']);
        self::assertArrayNotHasKey('hacker', $clean);
        self::assertSame('/ok', $clean['url']);
    }

    public function test_missing_required_field_fails(): void
    {
        try {
            ( new SettingsValidator() )->validate([], $this->fields());
            self::fail('expected exception');
        } catch (SectionDocumentException $e) {
            self::assertSame('required', $e->errors['title']);
        }
    }

    public function test_too_long_and_invalid_url_fail(): void
    {
        try {
            ( new SettingsValidator() )->validate([
                'title' => 'очень-длинный-заголовок',
                'url' => 'javascript:x',
            ], $this->fields());
            self::fail('expected exception');
        } catch (SectionDocumentException $e) {
            self::assertSame('too_long', $e->errors['title']);
            self::assertSame('invalid_url', $e->errors['url']);
        }
    }

    public function test_a_link_follows_the_site_link_rule(): void
    {
        $accepted = [
            'mailto:a@b.test' => 'mailto:a@b.test',
            'steam://connect/1.2.3.4' => 'steam://connect/1.2.3.4',
            '#faq' => '#faq',
            't.me/site' => 'https://t.me/site',
            'https://example.test/x' => 'https://example.test/x',
            '/servers' => '/servers',
        ];
        foreach ($accepted as $value => $stored) {
            $clean = ( new SettingsValidator() )->validate(['title' => 'x', 'url' => $value], $this->fields());
            self::assertSame($stored, $clean['url'], $value);
        }

        foreach (["java\tscript:alert(1)", 'data:text/html,x', 'vbscript:x'] as $value) {
            try {
                ( new SettingsValidator() )->validate(['title' => 'x', 'url' => $value], $this->fields());
                self::fail($value);
            } catch (SectionDocumentException $e) {
                self::assertSame('invalid_url', $e->errors['url'], $value);
            }
        }
    }

    public function test_whitespace_only_value_fails_required(): void
    {
        try {
            ( new SettingsValidator() )->validate(['title' => '   '], $this->fields());
            self::fail('expected exception');
        } catch (SectionDocumentException $e) {
            self::assertSame('required', $e->errors['title']);
        }
    }

    public function test_default_value_fills_missing_field(): void
    {
        $clean = ( new SettingsValidator() )->validate([], [Field::text('title')
            ->required()
            ->max(20)
            ->default('Заголовок')]);
        self::assertSame('Заголовок', $clean['title']);
    }
}
