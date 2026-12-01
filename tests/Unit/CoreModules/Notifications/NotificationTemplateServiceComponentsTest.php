<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Notifications;

use Flute\Tests\Support\FluteTestCase;
use Flute\Tests\Unit\CoreModules\Notifications\Fixtures\ExposedNotificationTemplateService;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;

final class NotificationTemplateServiceComponentsTest extends FluteTestCase
{
    public function test_actions_buttons_are_extracted_from_nested_component_trees(): void
    {
        $service = new ExposedNotificationTemplateService();
        $components = [
            [
                'type' => 'group',
                'children' => [
                    [
                        'type' => 'actions',
                        'buttons' => [
                            ['label' => 'Open', 'action' => 'navigate', 'url' => '/profile'],
                        ],
                    ],
                ],
            ],
            [
                'type' => 'actions',
                'buttons' => [
                    ['label' => 'Dismiss', 'action' => 'dismiss'],
                ],
            ],
        ];

        self::assertTrue($service->containsButtons($components));
        self::assertSame(
            [
                ['label' => 'Open', 'action' => 'navigate', 'url' => '/profile'],
                ['label' => 'Dismiss', 'action' => 'dismiss'],
            ],
            $service->buttons($components),
        );
    }

    public function test_malformed_actions_component_does_not_crash_button_detection_or_extraction(): void
    {
        $service = new ExposedNotificationTemplateService();
        $components = [
            [
                'type' => 'actions',
                'buttons' => 'not-an-array',
            ],
            [
                'type' => 'container',
                'children' => [
                    [
                        'type' => 'actions',
                        'buttons' => null,
                    ],
                ],
            ],
        ];

        self::assertFalse($service->containsButtons($components));
        self::assertSame([], $service->buttons($components));
    }

    #[DataProvider('malformedRequiredTemplateFields')]
    public function test_register_template_rejects_malformed_required_provider_fields_before_persistence(
        array $templateData,
    ): void {
        $service = new ExposedNotificationTemplateService();

        $this->expectException(InvalidArgumentException::class);

        try {
            $service->registerTemplate($templateData, 'BrokenModule');
        } finally {
            self::assertSame([], $service->savedTemplates);
        }
    }

    public static function malformedRequiredTemplateFields(): array
    {
        return [
            'missing key' => [['title' => 'Title', 'content' => 'Content']],
            'array key' => [['key' => ['bad'], 'title' => 'Title', 'content' => 'Content']],
            'blank title' => [['key' => 'module.event', 'title' => ' ', 'content' => 'Content']],
            'array content' => [['key' => 'module.event', 'title' => 'Title', 'content' => ['bad']]],
        ];
    }
}
