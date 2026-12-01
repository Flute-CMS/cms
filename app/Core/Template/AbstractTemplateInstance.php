<?php

declare(strict_types = 1);

namespace Flute\Core\Template;

use Flute\Core\App;

abstract class AbstractTemplateInstance
{
    protected App $app;

    protected Blade $blade;

    protected TemplateAssets $templateAssets;

    protected string $cachePath;

    protected string $theme;

    protected string $viewsPath;
}
