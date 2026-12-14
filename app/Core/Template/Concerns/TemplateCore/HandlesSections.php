<?php

declare(strict_types = 1);

namespace Flute\Core\Template\Concerns\TemplateCore;

use Flute\Core\Http\CspNonce;
use Throwable;

trait HandlesSections
{
    /** @var null|array<string, string> */
    private ?array $sectionMarkup = null;

    public function addStyle(string $css): void
    {
        if ($this->loadedStyles[$css] ?? false) {
            return;
        }

        $this->prependToSection('head', sprintf("<link rel='stylesheet' href='%s' type='text/css'>", $css));
        $this->loadedStyles[$css] = true;
    }

    public function prependToSection(string $section, string $content): void
    {
        $this->sectionPushes[$section][] = $content;
        $this->sectionMarkup = null;
    }

    /** Everything one page collected: pushed markup, the styles and scripts it already printed, its form errors. */
    public function clearSectionPushes(): void
    {
        $this->sectionPushes = [];
        $this->sectionMarkup = null;
        $this->partialAnswer = null;
        $this->assetUrls = [];
        $this->loadedStyles = [];
        $this->loadedScripts = [];

        if (isset($this->globals['errors'])) {
            $this->addGlobal('errors', new \Illuminate\Support\ViewErrorBag());
        }
    }

    /**
     * The callback runs when a view first asks for the sections — a response that renders no view
     * (JSON, a redirect, a page served from the page cache) never pays for it.
     */
    public function prependToSectionDeferred(string $section, callable $callback): void
    {
        $this->sectionPushes[$section][] = $callback(...);
        $this->sectionMarkup = null;
    }

    /** @return array<string, string> */
    private function sectionMarkup(): array
    {
        if ($this->sectionMarkup !== null) {
            return $this->sectionMarkup;
        }

        $sections = array_map(static fn(array $contents): string => implode(
            '',
            $contents,
        ), $this->resolvedSectionPushes());

        // A view inside a deferred push sees only the sections resolved so far.
        if (!$this->resolvingSections) {
            $this->sectionMarkup = $sections;
        }

        return $sections;
    }

    /**
     * @return array<string, list<string>>
     */
    public function resolvedSectionPushes(): array
    {
        $resolved = [];

        // A deferred item renders a view, whose composer asks for the sections again: that inner call
        // gets what is rendered so far and leaves the rest to the outer one.
        $outer = !$this->resolvingSections;
        $this->resolvingSections = true;

        try {
            // Again after a pass that rendered something: an item may have pushed into a section already read.
            do {
                $rendered = false;
                $resolved = [];

                foreach (array_keys($this->sectionPushes) as $section) {
                    for ($i = 0; $i < count($this->sectionPushes[$section]); $i++) {
                        $item = $this->sectionPushes[$section][$i];

                        if ($item instanceof \Closure) {
                            if (!$outer) {
                                continue;
                            }

                            try {
                                $item = $this->shellOnly($section) ? '' : $this->renderDeferred($item);
                            } catch (Throwable $e) {
                                logs('templates')->error("Error rendering section '{$section}': " . $e->getMessage());
                                $item = '';
                            }

                            $this->sectionPushes[$section][$i] = $item;
                            $rendered = true;
                        }

                        $resolved[$section][] = $item;
                    }
                }
            } while ($rendered);
        } finally {
            if ($outer) {
                $this->resolvingSections = false;
            }
        }

        return $resolved;
    }

    /**
     * A view that fails inside a deferred item makes the view factory drop its whole render state, and that
     * state is the page's too: the page would then fail on its next `@endpush` or `</x-...>`. A changed
     * render depth is the sign of it, whether the item let the error out or swallowed it.
     */
    private function renderDeferred(\Closure $item): string
    {
        $factory = $this->viewFactory ?? null;
        if ($factory === null) {
            return (string) $item();
        }
        $state = ( static fn(): array => get_object_vars($factory) )->bindTo(null, $factory)();

        try {
            return (string) $item();
        } finally {
            ( static function () use ($factory, $state): void {
                if (get_object_vars($factory)['renderCount'] === $state['renderCount']) {
                    return;
                }
                foreach ($state as $name => $value) {
                    $factory->{$name} = $value;
                }
            } )->bindTo(null, $factory)();
        }
    }

    /**
     * The page's frame — its header and the end of the body — is not in a fragment that htmx swaps into
     * a page already showing it: what was deferred into it is not rendered for that answer.
     */
    private function shellOnly(string $section): bool
    {
        if ($section !== 'footer' && !str_starts_with($section, 'navbar')) {
            return false;
        }

        $this->partialAnswer ??= !is_admin_path() && request()->htmx()->omitsLayoutShell();

        return $this->partialAnswer;
    }

    public function prependTemplateToSection(string $section, string $template, array $data = []): void
    {
        if (!$this->shouldRenderSection($section)) {
            return;
        }

        $this->prependToSectionDeferred($section, function () use ($template, $data) {
            try {
                return $this->render($template, $data)->render();
            } catch (Throwable $e) {
                logs('templates')->error("Error rendering template '{$template}': " . $e->getMessage());

                return '';
            }
        });
    }

    public function prependYoyoToSection(string $section, string $component, array $data = []): void
    {
        $this->prependToSectionDeferred($section, static function () use ($component, $data) {
            try {
                return \Yoyo\yoyo_render($component, $data);
            } catch (Throwable $e) {
                logs('templates')->error("Error rendering Yoyo component '{$component}': " . $e->getMessage());

                return '';
            }
        });
    }

    public function shouldRenderSection(string $section): bool
    {
        $path = request()->getPathInfo();

        if (str_starts_with($section, 'profile_') && !str_contains((string) $path, '/profile')) {
            return false;
        }

        return !( str_starts_with($section, 'navbar') && is_admin_path() );
    }

    public function flushSectionPushes(): void
    {
        foreach ($this->resolvedSectionPushes() as $section => $content) {
            $this->viewFactory->startPush($section);

            foreach ($content as $item) {
                echo $item;
            }

            $this->viewFactory->stopPush();
        }
    }

    public function addInlineScript(string $scriptContent): void
    {
        $this->prependToSection('footer', sprintf('<script%s>%s</script>', CspNonce::attribute(), $scriptContent));
    }

    public function addScript(string $js): void
    {
        if ($this->loadedScripts[$js] ?? false) {
            return;
        }

        $this->prependToSection('footer', sprintf("<script src='%s' defer%s></script>", $js, CspNonce::attribute()));
        $this->loadedScripts[$js] = true;
    }
}
