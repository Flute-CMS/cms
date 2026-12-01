<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Inserts;

use Flute\Core\Runtime\RequestMark;
use Illuminate\View\Compilers\CompilerInterface;
use Illuminate\View\Engines\CompilerEngine;

/** The stock Blade engine plus ViewTrail::mark() on each view's output; installed for the Studio canvas only. */
final class ViewMarkingEngine extends CompilerEngine
{
    private ?bool $enabled = null;

    private readonly RequestMark $request;

    /** @param \Closure(): bool $mark */
    public function __construct(
        CompilerInterface $compiler,
        private readonly ViewTrail $trail,
        private readonly \Closure $mark,
    ) {
        parent::__construct($compiler);
        $this->request = new RequestMark();
    }

    /** @param string $path */
    public function get($path, array $data = []): string
    {
        $html = parent::get($path, $data);

        if ($this->request->changed()) {
            $this->enabled = null;
        }

        $this->enabled ??= ( $this->mark )();

        return $this->enabled ? ViewTrail::mark($html, $this->trail->nameOf($path)) : $html;
    }
}
