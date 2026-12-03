<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Schema;

use Flute\Admin\UI\Support\Runtime;
use RuntimeException;

/**
 * Walks a Schema or Component tree and renders it to HTML: each type maps to the Blade partial admin::ui.schema.{type}.
 * Unknown types: in dual mode a safe HTML comment; in new mode it throws, so the miss shows in development.
 */
final class ComponentRenderer
{
    public function render(Schema $schema): string
    {
        $html = '';

        foreach ($schema->components() as $component) {
            $html .= $this->renderComponent($component);
        }

        return $html;
    }

    public function renderComponent(Component $component): string
    {
        $view = $this->viewName($component);

        if (!$this->viewExists($view)) {
            return $this->handleUnknown($component);
        }

        $render = fn(Component $child): string => $this->renderComponent($child);

        return (string) view($view, [
            'component' => $component,
            'render' => $render,
        ])->toHtml();
    }

    /**
     * Blade view name for a component type; public so the mapping is unit-testable.
     */
    public function viewName(Component $component): string
    {
        return 'admin::ui.schema.' . $component->getType();
    }

    private function viewExists(string $view): bool
    {
        if (!function_exists('template')) {
            return false;
        }

        return template()->getBlade()->exists($view);
    }

    /**
     * Fallback for a component whose partial is missing.
     */
    private function handleUnknown(Component $component): string
    {
        $type = $component->getType();

        if (Runtime::isNew()) {
            throw new RuntimeException(sprintf('No renderer for admin UI component type "%s".', $type));
        }

        // Sanitize the type so the comment can never break out of the comment.
        $safeType = preg_replace('/[^A-Za-z0-9._-]/', '', $type) ?? '';

        return sprintf('<!-- unknown component: %s -->', $safeType);
    }
}
