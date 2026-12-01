<?php

use Flute\Core\Modules\Studio\Frame\FrameEditor;

if (!function_exists('frame')) {
    /** A frame setting the active theme declares in theme.json: published, the draft in Studio, else its default. */
    function frame(string $key): mixed
    {
        $editor = app(FrameEditor::class); // @mago-expect analysis:mixed-assignment — container lookups are untyped

        return $editor instanceof FrameEditor ? $editor->get($key) : null;
    }
}

if (!function_exists('site_brand')) {
    /** @return array{logo: array{dark: string, light: string}, name: string, showName: bool} */
    function site_brand(): array
    {
        $editor = app(FrameEditor::class); // @mago-expect analysis:mixed-assignment — container lookups are untyped

        if (!$editor instanceof FrameEditor) {
            throw new LogicException('Studio frame editor is not bound');
        }

        return $editor->brand();
    }
}

if (!function_exists('site_skeleton')) {
    /** The site's skeleton override for <body>, or null: the theme renders its own default. */
    function site_skeleton(\Illuminate\Contracts\View\Factory $env, array $vars = []): ?string
    {
        try {
            return app(\Flute\Core\Modules\Studio\Skeleton\SkeletonRenderer::class)->render($env, $vars);
        } catch (\Throwable) {
            return null;
        }
    }
}
