<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Page;

use Flute\Core\Modules\Page\Widgets\AbstractWidget;
use Flute\Core\Modules\Page\Widgets\ContentWidget;
use Flute\Tests\Support\FluteTestCase;

final class WidgetContractsTest extends FluteTestCase
{
    public function test_abstract_widget_defaults_are_stable_for_new_widgets(): void
    {
        $widget = new ContractFixtureWidget();

        self::assertSame([], $widget->getSettings());
        self::assertFalse($widget->hasSettings());
        self::assertFalse($widget->renderSettingsForm(['unexpected' => 'value']));
        self::assertTrue($widget->validateSettings(['bad' => ['shape']]));
        self::assertSame([], $widget->saveSettings(['bad' => ['shape']]));
        self::assertSame(6, $widget->getDefaultWidth());
        self::assertSame(2, $widget->getMinWidth());
        self::assertSame([], $widget->getButtons());
        self::assertSame([], $widget->handleAction('delete', '../../id'));
        self::assertSame('general', $widget->getCategory());
        self::assertSame('', $widget->getDescription());
    }

    public function test_content_widget_is_hidden_system_widget_without_mutable_settings(): void
    {
        $widget = new ContentWidget();

        self::assertSame('system', $widget->getCategory());
        self::assertSame('sl.linear.file-text', $widget->getIcon());
        self::assertFalse($widget->hasSettings());
        self::assertSame([], $widget->getSettings());
        self::assertFalse($widget->renderSettingsForm(['title' => 'ignored']));
        self::assertTrue($widget->validateSettings(['title' => ['bad' => 'shape']]));
        self::assertSame([], $widget->saveSettings(['title' => ['bad' => 'shape']]));
        self::assertSame(12, $widget->getDefaultWidth());
        self::assertSame(4, $widget->getMinWidth());
        self::assertSame([], $widget->getButtons());
        self::assertSame([], $widget->handleAction('anything', 'content'));
        self::assertFalse($widget->isRemovable());
        self::assertFalse($widget->isVisible());
    }
}

final class ContractFixtureWidget extends AbstractWidget
{
    public function getName(): string
    {
        return 'Contract Fixture';
    }

    public function getIcon(): string
    {
        return 'ph.regular.test';
    }

    public function render(array $settings): ?string
    {
        return '<div>fixture</div>';
    }
}
