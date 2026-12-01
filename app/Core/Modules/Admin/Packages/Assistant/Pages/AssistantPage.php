<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Assistant\Pages;

use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;

/** The AI workspace without an implementation: the panel itself, locked, its notice offering the subscription. */
final class AssistantPage extends Page
{
    public function title(): ?string
    {
        return 'admin.shell.ai.title';
    }

    public function permission(): string|array|null
    {
        return 'admin.ai';
    }

    public function schema(PageContext $ctx): Schema
    {
        return Schema::make([Component::make('ai-workspace', 'ai-workspace')->props(['enabled' => false])]);
    }
}
