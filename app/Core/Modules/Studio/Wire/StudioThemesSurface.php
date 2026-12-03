<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Wire;

use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Modules\Studio\Http\StudioBoot;
use Flute\Core\Modules\Studio\Themes\ThemeSwitch;
use Flute\Core\Wire\Contracts\StaffSurface;

/**
 * The Studio theme switch: list, preview on the canvas for this editor, make active for everyone.
 */
final class StudioThemesSurface implements StaffSurface
{
    public const SURFACE_ID = 'studio.themes';

    public const EVENT = 'studio:themes.state';

    public const CHECK_EVENT = 'studio:themes.check';

    public function __construct(
        private readonly ThemeSwitch $switch,
    ) {
    }

    public function id(): string
    {
        return self::SURFACE_ID;
    }

    public function authorize(PageContext $context): bool
    {
        return $context->can(ThemeSwitch::RIGHT);
    }

    public function actions(PageContext $context): ActionRegistry
    {
        return (new ActionRegistry())
            ->register(ActionDescriptor::make('state')
                ->readOnly()
                ->handler(fn(PageContext $ctx) => $this->state(
                    trim((string) $ctx->input('run', '')),
                    trim((string) $ctx->input('theme', '')),
                )))
            ->register(ActionDescriptor::make('preview')->handler(fn(PageContext $ctx) => $this->preview($ctx)))
            // The publish dialog asks before it publishes anything: same right and sudo as the switch itself,
            // so a refused check or a cancelled prompt stops the whole step with nothing changed.
            ->register(ActionDescriptor::make('check')
                ->authorize(ThemeSwitch::ACTIVATE_RIGHT)
                ->requiresElevation()
                ->handler(fn(PageContext $ctx) => $this->check(trim((string) $ctx->input('key', '')))))
            ->register(ActionDescriptor::make('activate')
                ->authorize(ThemeSwitch::ACTIVATE_RIGHT)
                ->requiresElevation()
                ->handler(fn(PageContext $ctx) => $this->activate($ctx)));
    }

    public function renderFragment(string $fragmentId, PageContext $context): ?string
    {
        return null;
    }

    /** @param string $theme the draft theme the asking tab shows on its canvas ('' = the one handed to it) */
    private function state(string $run = '', string $theme = ''): ActionResult
    {
        $state = $this->switch->state($run);

        return ActionResult::make()->event(self::EVENT, [
            ...$state,
            'markup' => self::markup($theme !== '' ? $theme : (string) ( $state['preview'] ?? '' )),
        ]);
    }

    /**
     * The page views a markup draft theme overrides, for the review card and the publish dialog.
     *
     * @return null|array{key: string, name: string, views: list<string>, count: int}
     */
    private static function markup(string $key): ?array
    {
        try {
            return $key === '' ? null : StudioBoot::assistant()?->markupDraft($key);
        } catch (\Throwable) {
            return null;
        }
    }

    private function preview(PageContext $context): ActionResult
    {
        $key = trim((string) $context->input('key', ''));

        try {
            $this->switch->preview($key === '' ? null : $key);
        } catch (\RuntimeException $e) {
            return $this->state()->toast(__('studio-themes.preview_failed', ['reason' => self::first($e)]), 'error');
        }

        return $this->state();
    }

    private function check(string $key): ActionResult
    {
        try {
            $this->switch->check($key);
        } catch (\RuntimeException $e) {
            return ActionResult::make()->event(self::CHECK_EVENT, [
                'key' => $key,
                'ok' => false,
                'error' => self::first($e),
            ]);
        }

        return ActionResult::make()->event(self::CHECK_EVENT, ['key' => $key, 'ok' => true, 'error' => '']);
    }

    private function activate(PageContext $context): ActionResult
    {
        $key = trim((string) $context->input('key', ''));

        try {
            $this->switch->activate($key);
        } catch (\RuntimeException $e) {
            return $this->state()->toast(__('studio-themes.activate_failed', ['reason' => self::first($e)]), 'error');
        }

        return $this->state()->toast(__('studio-themes.activated'), 'success');
    }

    /** The first error line of a check report is what the toast can hold. */
    private static function first(\RuntimeException $e): string
    {
        $lines = explode("\n", $e->getMessage());
        $errors = array_values(array_filter($lines, static fn(string $l): bool => str_starts_with($l, 'ERROR ')));

        return mb_substr($errors[0] ?? $lines[0], 0, 240);
    }
}
