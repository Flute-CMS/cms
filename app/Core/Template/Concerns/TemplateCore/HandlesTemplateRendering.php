<?php

declare(strict_types = 1);

namespace Flute\Core\Template\Concerns\TemplateCore;

use Flute\Core\Events\AfterRenderEvent;
use Flute\Core\Events\BeforeRenderEvent;
use Illuminate\View\View;
use Throwable;

trait HandlesTemplateRendering
{
    protected function runTemplate(string $path, array $variables, array $mergeData = []): View
    {
        $startRender = microtime(true);
        $path = $this->searchReplacementForInterface($path);

        $event = $this->beforeRenderEvent($path, $variables);
        $view = $event->getView();

        try {
            $content = $this->blade->make($view, $event->getData(), $mergeData);
        } catch (Throwable $e) {
            $root = $e;
            while ($root->getPrevious() !== null) {
                $root = $root->getPrevious();
            }

            if ($root !== $e) {
                throw $root;
            }

            throw $e;
        }

        $elapsed = microtime(true) - $startRender;

        \Flute\Core\Template\TemplateRenderTiming::add($view, $elapsed);

        if (!$content instanceof View) {
            throw new \LogicException('Blade rendered ' . $content::class . ' instead of ' . View::class);
        }

        return $this->afterRenderEvent($content);
    }

    protected function beforeRenderEvent(string $template, array $variables = []): BeforeRenderEvent
    {
        $event = new BeforeRenderEvent($template, $variables);
        events()->dispatch($event, BeforeRenderEvent::NAME);

        return $event;
    }

    protected function afterRenderEvent(View $view): View
    {
        $event = new AfterRenderEvent($view);

        return events()->dispatch($event, AfterRenderEvent::NAME)->getView();
    }
}
