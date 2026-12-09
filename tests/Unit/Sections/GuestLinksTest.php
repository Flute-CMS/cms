<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Sections;

use Flute\Core\Modules\Sections\Support\GuestLinks;
use PHPUnit\Framework\TestCase;

final class GuestLinksTest extends TestCase
{
    public function test_a_button_to_an_auth_page_is_dropped_with_its_label(): void
    {
        $settings = GuestLinks::strip([
            'title' => 'Hi',
            'cta_label' => 'Join',
            'cta_url' => '/register',
            'cta2_label' => 'Sign in',
            'cta2_url' => 'https://example.com/login/',
        ], 'example.com');

        self::assertSame(
            ['title' => 'Hi', 'cta_label' => '', 'cta_url' => '', 'cta2_label' => '', 'cta2_url' => ''],
            $settings,
        );
    }

    public function test_other_links_stay(): void
    {
        $settings = [
            'cta_label' => 'Rules',
            'cta_url' => '/registration-rules',
            'cta2_label' => 'Elsewhere',
            'cta2_url' => 'https://other.net/register',
        ];

        self::assertSame($settings, GuestLinks::strip($settings, 'example.com'));
    }
}
