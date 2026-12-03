<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use Flute\Admin\Platform\Actions\Button;
use Flute\Tests\Support\FluteTestCase;
use InvalidArgumentException;

final class AdminButtonParametersTest extends FluteTestCase
{
    public function test_button_parameters_keep_zero_false_and_string_zero_values(): void
    {
        $button = Button::make('save')->parameters([
            'id' => 0,
            'enabled' => false,
            'page' => '0',
            'empty' => '',
            'missing' => null,
            'name' => 'Alice',
        ]);

        self::assertSame('{"id":0,"enabled":false,"page":"0","name":"Alice"}', $button->get('yoyo:vals'));
    }

    public function test_button_href_rejects_script_schemes(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unsafe button href scheme.');

        Button::make('open')->href(' javascript:alert(1)');
    }

    public function test_button_href_accepts_relative_and_http_urls(): void
    {
        $relative = Button::make('profile')->href('/admin/users/1');
        $external = Button::make('docs')->href('https://example.com/docs');

        self::assertSame('/admin/users/1', $relative->get('href'));
        self::assertSame('https://example.com/docs', $external->get('href'));
        self::assertTrue($relative->get('isLink'));
        self::assertSame('_blank', $external->get('target'));
    }
}
