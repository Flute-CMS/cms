<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Http;

/**
 * The assistant's place in the Studio editor, filled by whoever binds it in the container (an AI module).
 * Unbound (or boot() null): no AI mode, chat or canvas scripts; the topbar's AI button offers the subscription.
 */
interface StudioAssistant
{
    /** The editor's boot `ai` for the current editor; null hides the assistant for them. */
    public function boot(): ?array;

    /** The editor's boot `markup` (page markup by the assistant); null = not offered. */
    public function markup(): ?array;

    /** Blade view rendered at the end of the editor shell when boot() is not null. */
    public function view(): string;

    /**
     * Canvas files loaded when boot() is not null, as asset paths.
     *
     * @return array{css: list<string>, js: list<string>}
     */
    public function canvasAssets(): array;

    /**
     * The page views a markup draft theme overrides, for the themes card and the publish dialog.
     *
     * @return null|array{key: string, name: string, views: list<string>, count: int}
     */
    public function markupDraft(string $key): ?array;
}
