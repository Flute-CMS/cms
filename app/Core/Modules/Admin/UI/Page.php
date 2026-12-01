<?php

declare(strict_types = 1);

namespace Flute\Admin\UI;

use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Schema\Schema;

/**
 * Abstract page: a pure declaration (schema and actions) with no request state; a null permission means open to any authenticated admin.
 */
abstract class Page
{
    abstract public function schema(PageContext $ctx): Schema;

    public function actions(PageContext $ctx): ActionRegistry
    {
        return new ActionRegistry();
    }

    public function title(): ?string
    {
        return null;
    }

    /**
     * The level the top-bar trail puts before this page, such as the record a sub-page works on.
     *
     * @return array{label: string, href: string}|null
     */
    public function crumbParent(PageContext $ctx): ?array
    {
        return null;
    }

    /**
     * @return null|string|string[]
     */
    public function permission(): string|array|null
    {
        return null;
    }

    /** False when the address names nothing: the visitor gets a 404 before any permission is asked. */
    public function exists(PageContext $ctx): bool
    {
        return true;
    }

    /**
     * Delegates to the context authorizer when a permission is declared, so tests can inject a fake.
     */
    public function authorize(PageContext $ctx): bool
    {
        $permission = $this->permission();

        if ($permission === null || $permission === [] || $permission === '') {
            return true;
        }

        return $ctx->can($permission);
    }
}
