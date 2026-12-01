<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Page;

use Flute\Core\Modules\Page\Services\WidgetManager;
use Flute\Tests\Support\FluteTestCase;
use Flute\Tests\Unit\CoreModules\Page\Fixtures\PageWidgetManagerAlternateTestWidget;
use Flute\Tests\Unit\CoreModules\Page\Fixtures\PageWidgetManagerTestWidget;
use Flute\Tests\Unit\CoreModules\Page\Fixtures\PageWidgetTestContainer;
use InvalidArgumentException;

final class WidgetManagerTest extends FluteTestCase
{
    public function test_get_widget_returns_null_for_unregistered_widget(): void
    {
        $manager = new WidgetManager(new PageWidgetTestContainer());

        self::assertNull($manager->getWidget('MissingWidget'));
    }

    public function test_register_widget_rejects_duplicate_name_with_different_class(): void
    {
        $manager = new WidgetManager(new PageWidgetTestContainer());
        $manager->registerWidget('DuplicateWidget', PageWidgetManagerTestWidget::class);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Widget already exists - DuplicateWidget');

        $manager->registerWidget('DuplicateWidget', PageWidgetManagerAlternateTestWidget::class);
    }

    public function test_register_widget_rejects_invalid_names_before_they_reach_runtime_lookup(): void
    {
        $manager = new WidgetManager(new PageWidgetTestContainer());

        foreach (['', ' BlankWidget', 'BlankWidget ', 'bad widget', '../bad'] as $name) {
            try {
                $manager->registerWidget($name, PageWidgetManagerTestWidget::class);
                self::fail("Widget name {$name} should be rejected.");
            } catch (InvalidArgumentException $e) {
                self::assertStringContainsString('is invalid', $e->getMessage());
            }
        }

        self::assertNull($manager->getWidget('bad widget'));
    }

    public function test_registration_aliases_resolve_to_the_same_widget_without_duplicate_listing(): void
    {
        $widget = new PageWidgetManagerTestWidget();
        $manager = new WidgetManager(new PageWidgetTestContainer([
            PageWidgetManagerTestWidget::class => $widget,
        ]));

        $manager->registerWidget('SampleWidget', PageWidgetManagerTestWidget::class);
        $manager->registerWidget('SampleWidget', PageWidgetManagerTestWidget::class);

        self::assertSame($widget, $manager->getWidget('SampleWidget'));
        self::assertSame($widget, $manager->getWidget('Sample'));
        self::assertSame($widget, $manager->getWidget('sample'));
        self::assertSame(['SampleWidget' => $widget], $manager->getWidgets());
    }

    public function test_register_widget_rejects_existing_class_without_widget_contract(): void
    {
        $manager = new WidgetManager(new PageWidgetTestContainer());

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('must implement WidgetInterface');

        $manager->registerWidget('PlainClass', \stdClass::class);
    }
}
