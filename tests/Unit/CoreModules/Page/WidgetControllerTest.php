<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Page\Controllers {
    if (!function_exists(__NAMESPACE__ . '\\is_debug')) {
        function is_debug(): bool
        {
            return false;
        }
    }
}

namespace Flute\Tests\Unit\CoreModules\Page {
    use Flute\Core\Modules\Page\Controllers\WidgetController;
    use Flute\Core\Modules\Page\Services\PageManager;
    use Flute\Core\Modules\Page\Services\WidgetManager;
    use Flute\Core\Modules\Page\Services\WidgetRenderTiming;
    use Flute\Core\Support\FluteRequest;
    use Flute\Tests\Support\FluteTestCase;
    use Flute\Tests\Unit\CoreModules\Page\Fixtures\NoFlashPageWidgetValidator;
    use Flute\Tests\Unit\CoreModules\Page\Fixtures\PageWidgetControllerSettingsWidget;
    use Flute\Tests\Unit\CoreModules\Page\Fixtures\PageWidgetTestContainer;
    use Flute\Tests\Unit\CoreModules\Page\Fixtures\TestablePageWidgetController;
    use Symfony\Component\HttpFoundation\JsonResponse;

    final class WidgetControllerTest extends FluteTestCase
    {
        protected function setUp(): void
        {
            WidgetRenderTiming::reset();
        }

        protected function tearDown(): void
        {
            WidgetRenderTiming::reset();
        }

        public function test_render_widget_returns_404_payload_for_missing_widget(): void
        {
            $controller = $this->controllerWithWidgets();
            $request = FluteRequest::create('/api/widgets/render', 'POST', [
                'widget_name' => 'MissingWidget',
            ]);

            $response = $controller->renderWidget($request);
            $payload = $this->decodeJson($response);

            self::assertSame(404, $response->getStatusCode());
            self::assertSame('<div class="widget-error">Widget not found</div>', $payload['html']);
        }

        public function test_render_widget_uses_array_settings_from_request_instead_of_defaults(): void
        {
            $controller = $this->controllerWithWidgets(PageWidgetControllerSettingsWidget::class);
            $request = FluteRequest::create('/api/widgets/render', 'POST', [
                'widget_name' => 'SettingsWidget',
                'settings' => [
                    'title' => 'Custom title',
                ],
            ]);

            $response = $controller->renderWidget($request);
            $payload = $this->decodeJson($response);

            self::assertSame(200, $response->getStatusCode());
            self::assertSame('<section>Custom title</section>', $payload['html']);
            self::assertSame(['title' => 'Custom title'], $payload['settings']);
            self::assertSame(['SettingsWidget' => 1], WidgetRenderTiming::counts());
        }

        public function test_render_widget_falls_back_to_default_settings_for_non_array_json_shape(): void
        {
            $controller = $this->controllerWithWidgets(PageWidgetControllerSettingsWidget::class);
            $request = FluteRequest::create('/api/widgets/render', 'POST', [
                'widget_name' => 'SettingsWidget',
                'settings' => '"not-an-array"',
            ]);

            $response = $controller->renderWidget($request);
            $payload = $this->decodeJson($response);

            self::assertSame(200, $response->getStatusCode());
            self::assertSame('<section>Default title</section>', $payload['html']);
            self::assertSame(['title' => 'Default title'], $payload['settings']);
        }

        public function test_settings_form_falls_back_to_defaults_for_invalid_json_settings(): void
        {
            $controller = $this->controllerWithWidgets(PageWidgetControllerSettingsWidget::class);
            $request = FluteRequest::create('/api/widgets/settings', 'POST', [
                'widget_name' => 'SettingsWidget',
                'settings' => '"not-an-array"',
            ]);

            self::assertSame('<input name="title" value="Default title">', $controller->settingsForm($request));
        }

        public function test_an_engine_error_is_answered_as_a_500_payload(): void
        {
            $handleError = new \ReflectionMethod(WidgetController::class, 'handleError');

            $response = $handleError->invoke($this->controllerWithWidgets(), new \Error('boom'), 'Failed');

            self::assertSame(500, $response->getStatusCode());
            self::assertArrayHasKey('error', $this->decodeJson($response));
        }

        private function controllerWithWidgets(string ...$widgetClasses): WidgetController
        {
            $entries = [];
            foreach ($widgetClasses as $widgetClass) {
                $entries[$widgetClass] = new $widgetClass();
            }

            $widgetManager = new WidgetManager(new PageWidgetTestContainer($entries));
            foreach ($widgetClasses as $widgetClass) {
                $widgetManager->registerWidget('SettingsWidget', $widgetClass);
            }

            return new TestablePageWidgetController(
                new NoFlashPageWidgetValidator(),
                $this->createStub(PageManager::class),
                $widgetManager,
            );
        }

        private function decodeJson(JsonResponse $response): array
        {
            $payload = json_decode((string) $response->getContent(), true);

            self::assertIsArray($payload);

            return $payload;
        }
    }
}
