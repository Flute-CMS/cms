<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Routing;

use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Support\AdminUI;
use Flute\Core\Support\BaseController;
use Symfony\Component\HttpFoundation\Response;

/**
 * Renders one component of a page as an HTML fragment for targeted HTMX swaps. Only components the page declared can be returned.
 */
final class FragmentController extends BaseController
{
    public function show(Page $page, PageContext $context): Response
    {
        if (!$page->authorize($context)) {
            return $this->respondWithError(__('def.permission_denied'), Response::HTTP_FORBIDDEN);
        }

        $fragmentId = $context->input('_fragment');
        if (!is_string($fragmentId) || $fragmentId === '') {
            return $this->respondWithError(__('def.unknown_error'), Response::HTTP_NOT_FOUND);
        }

        $component = $this->find($page->schema($context)->components(), $fragmentId);
        if ($component === null) {
            return $this->respondWithError(__('def.unknown_error'), Response::HTTP_NOT_FOUND);
        }

        $schemaHtml = AdminUI::renderer()->renderComponent($component);

        return response()->view('admin::ui.fragment', [
            'schemaHtml' => $schemaHtml,
        ]);
    }

    /**
     * Depth-first search for a component by id.
     *
     * @param list<Component> $components
     */
    private function find(array $components, string $id): ?Component
    {
        foreach ($components as $component) {
            if ($component->getId() === $id) {
                return $component;
            }

            $found = $this->find($component->getChildren(), $id);
            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }
}
