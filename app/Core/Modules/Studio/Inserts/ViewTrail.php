<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Inserts;

use Flute\Core\Runtime\RequestMark;
use Flute\Core\Template\Blade;
use Illuminate\View\Engines\CompilerEngine;
use Illuminate\View\Engines\EngineResolver;
use Illuminate\View\View;

/**
 * Which Blade views a response was built from: names only for `view:` inserts, stamped only in the Studio canvas.
 * Visitor markup is never stamped.
 */
final class ViewTrail
{
    public const ATTR = 'data-fs-view';

    private const UNMARKED = ['script', 'style', 'link', 'meta', 'title', 'base', 'template', 'noscript', 'head'];

    /** @var array<string, string> compiled source path => view name */
    private array $paths = [];

    /** @var array<string, true> */
    private array $names = [];

    private bool $installed = false;

    private bool $marking = false;

    /** Built at boot, so a worker keeps it between requests: what one response rendered must not reach the next. */
    private readonly RequestMark $request;

    public function __construct()
    {
        $this->request = new RequestMark();
    }

    /**
     * Idempotent: a worker calls it on every request, and the composer and the engine go onto its one Blade once.
     *
     * @param \Closure(): bool|null $mark stamping switch, asked once per request
     */
    public function install(Blade $blade, ?\Closure $mark = null): void
    {
        if (!$this->installed) {
            $this->installed = true;
            $blade->composer('*', function (View $view): void {
                $this->record($view->getName(), $view->getPath());
            });
        }

        if ($mark === null || $this->marking) {
            return;
        }

        $this->marking = true;

        $resolver = $blade->getEngineResolver();
        if (!$resolver instanceof EngineResolver) {
            return;
        }
        $inner = $resolver->resolve('blade');

        if ($inner instanceof CompilerEngine) {
            $resolver->register(
                'blade',
                fn(): ViewMarkingEngine => new ViewMarkingEngine($inner->getCompiler(), $this, $mark),
            );
        }
    }

    public function record(string $name, string $path): void
    {
        $this->forgetLastRequest();
        $this->names[$name] = true;
        $this->paths[$path] = $name;
    }

    public function nameOf(string $path): string
    {
        $this->forgetLastRequest();

        return $this->paths[$path] ?? '';
    }

    /** @return list<string> */
    public function names(): array
    {
        $this->forgetLastRequest();

        return array_keys($this->names);
    }

    private function forgetLastRequest(): void
    {
        if ($this->request->changed()) {
            $this->names = [];
            $this->paths = [];
        }
    }

    /** Adds the view name to every top-level element that does not carry one from a deeper view. */
    public static function mark(string $html, string $name): string
    {
        if ($name === '' || !str_contains($html, '<')) {
            return $html;
        }

        $attr = ' ' . self::ATTR . '="' . htmlspecialchars($name, ENT_QUOTES) . '"';
        $out = '';
        $cursor = 0;

        foreach (HtmlTagScanner::scan($html) as $el) {
            if ($el['parent'] !== -1 || in_array($el['tag'], self::UNMARKED, true)) {
                continue;
            }

            $open = substr($html, $el['openStart'], $el['openEnd'] - $el['openStart']);

            if (str_contains($open, ' ' . self::ATTR . '=')) {
                continue;
            }

            $at = $el['openStart'] + 1 + strlen($el['tag']);
            $out .= substr($html, $cursor, $at - $cursor) . $attr;
            $cursor = $at;
        }

        return $cursor === 0 ? $html : $out . substr($html, $cursor);
    }
}
