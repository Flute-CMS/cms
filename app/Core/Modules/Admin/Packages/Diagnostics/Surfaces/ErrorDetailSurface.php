<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Diagnostics\Surfaces;

use Flute\Admin\Packages\Diagnostics\Support\CrashLocator;
use Flute\Admin\Packages\Diagnostics\Support\ErrorDetailSchema;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\ComponentRenderer;
use Flute\Admin\UI\Surface\Contracts\AdminSurface;
use Flute\Core\Database\Entities\CrashGroup;

/**
 * One crash group, opened over the errors list. Read-only, so the page-level admin.boss check is the whole authorization.
 */
final class ErrorDetailSurface implements AdminSurface
{
    public const ID = 'diagnostics.error';

    public function id(): string
    {
        return self::ID;
    }

    public function authorize(PageContext $context): bool
    {
        return $context->can('admin.boss');
    }

    public function actions(PageContext $context): ActionRegistry
    {
        return new ActionRegistry();
    }

    public function resolveRecord(PageContext $context): ?object
    {
        return CrashLocator::group($context);
    }

    public function recordAbility(): ?string
    {
        return null;
    }

    public function recordFallbackPermission(): ?string
    {
        return null;
    }

    public function render(PageContext $context): ?string
    {
        $group = $this->resolveRecord($context);

        if (!$group instanceof CrashGroup) {
            return null;
        }

        // Ask Flute AI from a selection carries the whole group as context.
        return (
            '<div data-ai-selectable data-ai-ref="'
            . e((string) json_encode([
                'kind' => 'error',
                'id' => $group->fingerprint,
                'label' => mb_substr($group->message, 0, 160),
            ], JSON_UNESCAPED_UNICODE))
            . '">'
            . ( new ComponentRenderer() )->render(ErrorDetailSchema::for($group))
            . '</div>'
        );
    }
}
