<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Page\Services;

use Flute\Core\Http\CspNonce;
use Flute\Core\Modules\Page\Widgets\ActivePromoCodesWidget;
use Flute\Core\Modules\Page\Widgets\ContentWidget;
use Flute\Core\Modules\Page\Widgets\Contracts\WidgetInterface;
use Flute\Core\Modules\Page\Widgets\EditorWidget;
use Flute\Core\Modules\Page\Widgets\EmptyWidget;
use Flute\Core\Modules\Page\Widgets\RecentPaymentsWidget;
use Flute\Core\Modules\Page\Widgets\TopDonorsWidget;
use Flute\Core\Modules\Page\Widgets\UserMiniProfileWidget;
use Flute\Core\Modules\Page\Widgets\UsersNewWidget;
use Flute\Core\Modules\Page\Widgets\UsersOnlineWidget;
use Flute\Core\Modules\Page\Widgets\UsersTodayWidget;
use InvalidArgumentException;
use Psr\Container\ContainerInterface;

class WidgetManager
{
    /**
     * @var array<string, string>
     */
    protected array $widgets = [];

    protected ContainerInterface $container;

    /**
     * @param ContainerInterface $container The DI container.
     */
    public function __construct(ContainerInterface $container)
    {
        $this->container = $container;
    }

    public function registerWidget(string $name, string $class): void
    {
        if ($name === '' || $name !== trim($name) || !preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]*$/', $name)) {
            throw new InvalidArgumentException("Widget name '{$name}' is invalid.");
        }

        if (!class_exists($class)) {
            throw new InvalidArgumentException("Class {$class} does not exist.");
        }

        if (!in_array(WidgetInterface::class, class_implements($class))) {
            throw new InvalidArgumentException("Class {$class} must implement WidgetInterface.");
        }

        if (isset($this->widgets[$name])) {
            if ($this->widgets[$name] !== $class) {
                throw new InvalidArgumentException("Widget already exists - {$name}");
            }
        }

        $this->widgets[$name] = $class;

        $base = preg_replace('/Widget$/', '', $name);
        if ($base && !isset($this->widgets[$base])) {
            $this->widgets[$base] = $class;
        }
        $kebab = strtolower(preg_replace('/([a-z])([A-Z])/', '$1-$2', $base));
        if ($kebab && !isset($this->widgets[$kebab])) {
            $this->widgets[$kebab] = $class;
        }
        $kebabUcFirst = ucfirst($kebab);
        if ($kebabUcFirst && !isset($this->widgets[$kebabUcFirst])) {
            $this->widgets[$kebabUcFirst] = $class;
        }
    }

    /**
     * @return array<string, WidgetInterface>
     */
    public function getWidgets(): array
    {
        $instances = [];
        $seenClasses = [];

        foreach ($this->widgets as $name => $class) {
            if (isset($seenClasses[$class])) {
                continue;
            }

            $seenClasses[$class] = true;

            try {
                $instance = $this->container->get($class);

                if (
                    !$instance instanceof WidgetInterface
                    || method_exists($instance, 'isVisible') && !$instance->isVisible()
                ) {
                    continue;
                }

                $instances[$name] = $instance;
            } catch (\Throwable $e) {
                if (function_exists('is_debug') && is_debug()) {
                    throw $e;
                }

                if (function_exists('logs')) {
                    logs()->error("Widget '{$name}' ({$class}) failed to instantiate: " . $e->getMessage(), [
                        'exception' => $e,
                    ]);
                }
            }
        }

        return $instances;
    }

    public function getWidget(string $name): ?WidgetInterface
    {
        if (!isset($this->widgets[$name])) {
            if (function_exists('logs')) {
                logs()->warning("Widget {$name} is not registered in the system.");
            }

            return null;
        }

        try {
            return $this->container->get($this->widgets[$name]);
        } catch (\Throwable $e) {
            if (function_exists('is_debug') && is_debug()) {
                throw $e;
            }

            if (function_exists('logs')) {
                logs()->error("Widget '{$name}' failed to instantiate: " . $e->getMessage(), [
                    'exception' => $e,
                ]);
            }

            return null;
        }
    }

    public function registerDefaultWidgets(): void
    {
        $this->registerWidget('UsersNew', UsersNewWidget::class);
        $this->registerWidget('UsersOnline', UsersOnlineWidget::class);
        $this->registerWidget('UsersToday', UsersTodayWidget::class);
        $this->registerWidget('RecentPayments', RecentPaymentsWidget::class);
        $this->registerWidget('TopDonors', TopDonorsWidget::class);
        $this->registerWidget('ActivePromoCodes', ActivePromoCodesWidget::class);
        $this->registerWidget('Empty', EmptyWidget::class);
        $this->registerWidget('UserMiniProfile', UserMiniProfileWidget::class);
        $this->registerWidget('Editor', EditorWidget::class);
        $this->registerWidget('Content', ContentWidget::class);
    }

    public function getWidgetsByCategory(): array
    {
        $categories = [];
        foreach ($this->getWidgets() as $name => $widget) {
            $category = $widget->getCategory();
            if (!isset($categories[$category])) {
                $categories[$category] = [];
            }
            $categories[$category][$name] = $widget;
        }

        return $categories;
    }

    /** The widget's markup, kept for its cache time; the CSP nonce it used travels with the kept copy. */
    public function renderCached(WidgetInterface $widget, string $widgetName, array $settings): ?string
    {
        $cacheTime = method_exists($widget, 'getCacheTime') ? $widget->getCacheTime() : 0;

        if ($cacheTime > 0) {
            $cacheKey =
                'widget.markup.' . $widgetName . '.' . app()->getLang() . '.' . md5((string) json_encode($settings));

            $kept = cache()->callback(
                $cacheKey,
                static function () use ($widget, $widgetName, $settings): array {
                    $startTime = microtime(true);
                    $html = $widget->render($settings);
                    WidgetRenderTiming::add($widgetName, microtime(true) - $startTime);

                    return ['html' => $html, 'nonce' => CspNonce::used()];
                },
                $cacheTime,
            );

            return is_array($kept) && is_string($kept['html'] ?? null)
                ? CspNonce::carry($kept['html'], is_string($kept['nonce'] ?? null) ? $kept['nonce'] : null)
                : null;
        }

        $startTime = microtime(true);
        $html = $widget->render($settings);
        WidgetRenderTiming::add($widgetName, microtime(true) - $startTime);

        return $html;
    }
}
