<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Page\Controllers;

use Flute\Core\Database\Entities\PageBlock;
use Flute\Core\Modules\Page\Controllers\Concerns\HandlesLayoutRequests;
use Flute\Core\Modules\Page\Controllers\Concerns\HandlesWidgetRendering;
use Flute\Core\Modules\Page\Services\PageManager;
use Flute\Core\Modules\Page\Services\WidgetManager;
use Flute\Core\Modules\Page\Widgets\Contracts\WidgetInterface;
use Flute\Core\Router\Annotations\Delete;
use Flute\Core\Router\Annotations\Middleware;
use Flute\Core\Router\Annotations\Post;
use Flute\Core\Router\Annotations\Route;
use Flute\Core\Support\BaseController;
use Flute\Core\Support\FluteRequest;
use Flute\Core\Validator\FluteValidator;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

#[Route('api/pages/')]
#[Middleware(['can:admin.pages', 'csrf'])]
class WidgetController extends BaseController
{
    use HandlesLayoutRequests;
    use HandlesWidgetRendering;

    protected FluteValidator $validator;

    protected PageManager $pageManager;

    protected WidgetManager $widgetManager;

    /**
     * @param FluteValidator $validator     The validator service.
     * @param PageManager    $pageManager   The page manager service.
     * @param WidgetManager  $widgetManager The widget manager service.
     */
    public function __construct(
        FluteValidator $validator,
        PageManager $pageManager,
        WidgetManager $widgetManager,
    ) {
        $this->validator = $validator;
        $this->pageManager = $pageManager;
        $this->widgetManager = $widgetManager;
    }

    /**
     * @param FluteRequest $fluteRequest The incoming request.
     * @param int          $id           The ID of the widget to delete.
     */
    #[Delete('delete-widget/{id}', name: 'pages.deleteWidget')]
    public function deleteWidget(FluteRequest $fluteRequest, int $id): Response
    {
        $widget = PageBlock::findByPK($id);

        if (!$widget) {
            $message = 'Widget not found';
            $this->toast($message, 'error');

            return $this->json(['error' => $message], 404);
        }

        try {
            $widget->delete();
            $this->pageManager->clearRenderedPageCache();
            $this->toast(__('def.widget_deleted'), 'success');

            return response()->make();
        } catch (Throwable $e) {
            logs('modules')->error("Failed to delete widget ID {$id}: " . $e->getMessage());
            $message = is_debug() ? $e->getMessage() : 'Failed to delete widget. Please try again later.';
            $this->toast($message, 'error');

            return $this->json([
                'error' => $message,
            ], 500);
        }
    }

    /**
     * @param FluteRequest $fluteRequest The incoming request containing widget data.
     */
    #[Post('render-widget', name: 'pages.renderWidget')]
    public function renderWidget(FluteRequest $fluteRequest): JsonResponse
    {
        $rules = [
            'widget_name' => 'required|string',
            'settings' => 'nullable',
        ];

        if (!$this->validator->validate($fluteRequest->input(), $rules)) {
            return $this->handleValidationError();
        }

        $widgetName = $fluteRequest->input('widget_name');

        try {
            $widget = $this->widgetManager->getWidget($widgetName);

            if ($widget === null) {
                return $this->json([
                    'html' => '<div class="widget-error">Widget not found</div>',
                ], 404);
            }

            $settings = $this->resolveWidgetSettings($widget, $fluteRequest->input('settings'));

            $html = $this->renderWidgetCached($widget, $widgetName, $settings);

            return $this->json([
                'html' => $html,
                'settings' => $settings,
                'hasSettings' => $widget->hasSettings(),
            ]);
        } catch (Throwable $e) {
            logs('modules')->error("Failed to render widget {$widgetName}: " . $e->getMessage());

            return $this->json([
                'html' => '<div class="widget-error">Failed to render widget. Please try again later.</div>',
            ], 500);
        }
    }

    /**
     * @param FluteRequest $fluteRequest The incoming request containing widgets data.
     */
    #[Post('render-widgets', name: 'pages.renderWidgets')]
    public function renderWidgets(FluteRequest $fluteRequest): JsonResponse
    {
        $rules = [
            'widgets' => 'required|array',
            'widgets.*.widget_name' => 'required|string',
            'widgets.*.settings' => 'nullable',
        ];

        if (!$this->validator->validate($fluteRequest->input(), $rules)) {
            return $this->handleValidationError();
        }

        $widgetsData = $fluteRequest->input('widgets', []);
        $results = [];

        foreach ($widgetsData as $index => $widgetData) {
            $widgetName = $widgetData['widget_name'] ?? '';

            try {
                $widget = $this->widgetManager->getWidget($widgetName);

                if ($widget === null) {
                    $results[] = [
                        'html' => '<div class="widget-error">Widget not found</div>',
                        'settings' => [],
                        'hasSettings' => false,
                    ];

                    continue;
                }

                $settings = $this->resolveWidgetSettings($widget, $widgetData['settings'] ?? null);

                $html = $this->renderWidgetCached($widget, $widgetName, $settings);

                $results[] = [
                    'html' => $html,
                    'settings' => $settings,
                    'hasSettings' => $widget->hasSettings(),
                ];
            } catch (Throwable $e) {
                logs('modules')->error("Failed to render widget {$widgetName}: " . $e->getMessage());

                $errorHtml = is_debug()
                    ? '<div class="widget-error">Error: ' . htmlspecialchars($e->getMessage()) . '</div>'
                    : '<div class="widget-error">Failed to render widget. Please try again later.</div>';

                $results[] = [
                    'html' => $errorHtml,
                    'settings' => [],
                    'hasSettings' => false,
                ];
            }
        }

        return $this->json($results);
    }

    #[Post('widgets/buttons', name: 'pages.getWidgetButtons')]
    public function getButtons(FluteRequest $request): JsonResponse
    {
        $rules = [
            'widget_name' => 'required|string',
        ];

        if (!$this->validator->validate($request->input(), $rules)) {
            return $this->handleValidationError();
        }

        $widgetName = $request->input('widget_name');

        try {
            $widget = $this->widgetManager->getWidget($widgetName);

            if ($widget === null) {
                return $this->json(['error' => 'Widget not found'], 404);
            }

            $buttons = $widget->getButtons();

            if (!$buttons) {
                return $this->json([], 200);
            }

            return $this->json($buttons, 200);
        } catch (Throwable $e) {
            logs('modules')->error("Failed to get buttons for widget {$widgetName}: " . $e->getMessage());

            return $this->handleError($e, 'Failed to get widget buttons');
        }
    }

    /**
     * @param FluteRequest $request The incoming request.
     */
    #[Post('widgets/handle-action', name: 'pages.handleWidgetAction')]
    public function handleAction(FluteRequest $request): JsonResponse
    {
        $rules = [
            'widget_name' => 'required|string',
            'action' => 'required|string',
            'widgetId' => 'nullable|string',
        ];

        if (!$this->validator->validate($request->input(), $rules)) {
            $errors = collect($this->validator->getErrors()->getMessages());

            return $this->json([
                'error' => $errors->first()[0] ?? 'Invalid input',
                'errors' => $errors->toArray(),
            ], 422);
        }

        $widgetName = $request->input('widget_name');
        $action = $request->input('action');
        $widgetId = $request->input('widgetId');

        try {
            $widget = $this->widgetManager->getWidget($widgetName);

            if ($widget === null) {
                return $this->json(['error' => 'Widget not found'], 404);
            }

            $result = $widget->handleAction($action, $widgetId);

            return $this->json($result ?: ['success' => true]);
        } catch (Throwable $e) {
            logs('modules')->error("Failed to handle action '{$action}' for widget {$widgetName}: " . $e->getMessage());

            return $this->handleError($e, 'Failed to handle widget action');
        }
    }

    /**
     * @param FluteRequest $request The incoming request instance.
     */
    #[Post('widgets/settings-form', name: 'pages.widgetSettingsForm')]
    public function settingsForm(FluteRequest $request): JsonResponse|string
    {
        $rules = [
            'widget_name' => 'required|string',
            'settings' => 'nullable|string',
        ];

        if (!$this->validator->validate($request->input(), $rules)) {
            return $this->handleValidationError();
        }

        $widgetName = $request->input('widget_name');

        try {
            $widget = $this->widgetManager->getWidget($widgetName);

            if ($widget === null) {
                return "<div class='widget-error'>" . __('def.widget_not_found', ['name' => $widgetName]) . '</div>';
            }

            if (!$widget->hasSettings()) {
                return "<div class='widget-no-settings'>" . __('def.widget_no_settings') . '</div>';
            }

            return $this->settingsFormHtml($widget, $this->resolveWidgetSettings($widget, $request->input('settings')));
        } catch (Throwable $e) {
            if (is_debug()) {
                throw $e;
            }
            logs('modules')->error("Failed to get settings form for widget {$widgetName}: " . $e->getMessage());

            return "<div class='widget-error'>" . __('def.widget_not_found', ['name' => $widgetName]) . '</div>';
        }
    }

    /**
     * @param FluteRequest $request The incoming request containing widget settings.
     */
    #[Post('widgets/save-settings', name: 'pages.saveWidgetSettings')]
    public function saveSettings(FluteRequest $request): JsonResponse|string
    {
        $rules = [
            'widget_name' => 'required|string',
        ];

        if (!$this->validator->validate($request->input(), $rules)) {
            return $this->handleValidationError();
        }

        $widgetName = $request->input('widget_name');

        try {
            $widget = $this->widgetManager->getWidget($widgetName);

            if ($widget === null) {
                return $this->json(['error' => 'Widget not found'], 404);
            }

            $input = $request->input();

            if ($widget->validateSettings($input) !== true) {
                return $this->settingsFormHtml($widget, $this->resolveWidgetSettings($widget, $request));
            }

            $savedSettings = $widget->saveSettings($input);
            $renderedHtml = $widget->render($savedSettings);

            return $this->json([
                'success' => true,
                'html' => $renderedHtml,
                'settings' => $savedSettings,
            ]);
        } catch (InvalidArgumentException $e) {
            return $this->json(['error' => 'Widget not found'], 404);
        } catch (Throwable $e) {
            logs('modules')->error("Failed to save settings for widget {$widgetName}: " . $e->getMessage());

            if (is_debug()) {
                throw $e;
            }

            try {
                $widget = $this->widgetManager->getWidget($widgetName);

                if ($widget !== null) {
                    return $this->settingsFormHtml($widget, $this->resolveWidgetSettings($widget, $request));
                }
            } catch (Throwable $innerE) {
                if (function_exists('logs')) {
                    logs('modules')->debug(
                        "Failed to rebuild settings form for widget {$widgetName}: " . $innerE->getMessage(),
                    );
                }
            }

            return $this->handleError($e, 'Failed to save widget settings');
        }
    }

    #[Post('widgets/buttons-batch', name: 'pages.getWidgetButtonsBatch')]
    public function getButtonsBatch(FluteRequest $request): JsonResponse
    {
        $rules = [
            'widget_names' => 'required|array',
            'widget_names.*' => 'required|string',
        ];

        if (!$this->validator->validate($request->input(), $rules)) {
            return $this->handleValidationError();
        }

        $widgetNames = $request->input('widget_names', []);
        $results = [];

        foreach ($widgetNames as $widgetName) {
            try {
                $widget = $this->widgetManager->getWidget($widgetName);
                $buttons = $widget?->getButtons();
                $results[$widgetName] = $buttons ?: [];
            } catch (Throwable $e) {
                logs('modules')->error("Failed to get buttons for widget {$widgetName}: " . $e->getMessage());
                $results[$widgetName] = [];
            }
        }

        return $this->json($results);
    }

    protected function handleError(Throwable $e, string $defaultMessage = 'An error occurred'): JsonResponse
    {
        $message = is_debug() ? $e->getMessage() : $defaultMessage . '. Please try again later.';
        $this->toast($message, 'error');

        return $this->json([
            'error' => $message,
            'debug' => is_debug()
                ? [
                    'message' => $e->getMessage(),
                    'file' => basename($e->getFile()) . ':' . $e->getLine(),
                ] : null,
        ], 500);
    }

    private function settingsFormHtml(WidgetInterface $widget, array $settings): string
    {
        $formHtml = $widget->renderSettingsForm($settings);

        return is_string($formHtml)
            ? $formHtml
            : "<div class='widget-no-settings'>" . __('def.widget_no_settings') . '</div>';
    }

    private function handleValidationError(): JsonResponse
    {
        $errors = collect($this->validator->getErrors()->getMessages());
        $firstError = $errors->first()[0] ?? 'Invalid input.';

        return $this->json([
            'error' => $firstError,
            'errors' => $errors->toArray(),
        ], 422);
    }
}
