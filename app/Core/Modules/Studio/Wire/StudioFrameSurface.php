<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Wire;

use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Modules\Sections\Document\StaleRevisionException;
use Flute\Core\Modules\Sections\Sections\SectionRegistry;
use Flute\Core\Modules\Studio\Frame\FrameEditor;
use Flute\Core\Modules\Studio\Frame\FrameSchema;
use Flute\Core\Modules\Studio\Http\StudioBoot;
use Flute\Core\Modules\Studio\Shell\ShellBlock;
use Flute\Core\Wire\Contracts\StaffSurface;

/**
 * Frame panel actions. Publishing is the shared site publish: the frame is one more layer of the same draft.
 * `theme` names the theme the canvas shows: a `/wire` call itself always runs on the active one ({@see \Flute\Core\Modules\Studio\Themes\CanvasScope}).
 */
final class StudioFrameSurface implements StaffSurface
{
    public const SURFACE_ID = 'studio.frame';

    public const PERMISSION = 'sections.theme';

    public const EVENT_STATE = 'studio:frame.state';

    public const EVENT_ABOUT = 'studio:frame.about';

    /** `brand.<field>` keys address the core brand, everything else the theme's schema. */
    public const BRAND_PREFIX = 'brand.';

    public function __construct(
        private readonly FrameEditor $editor,
        private readonly SectionRegistry $sections,
        private readonly FrameSchema $schema,
    ) {
    }

    public function id(): string
    {
        return self::SURFACE_ID;
    }

    public function authorize(PageContext $context): bool
    {
        return function_exists('user') && user()->canAny([self::PERMISSION, 'sections.edit']);
    }

    public function actions(PageContext $context): ActionRegistry
    {
        return (new ActionRegistry())
            ->register(ActionDescriptor::make('update')
                ->authorize(self::PERMISSION)
                ->handler(fn(PageContext $ctx) => $this->update($ctx)))
            ->register(ActionDescriptor::make('reset')
                ->authorize(self::PERMISSION)
                ->handler(fn(PageContext $ctx) => $this->reset($ctx)))
            ->register(
                ActionDescriptor::make('state')
                    ->handler(fn(PageContext $ctx) => ActionResult::make()->event(self::EVENT_STATE, $this->payload(
                        'draft',
                        $this->theme($ctx),
                        schema: true,
                    )))
                    ->readOnly(),
            )
            ->register(
                ActionDescriptor::make('read')
                    ->handler(fn(PageContext $ctx) => $this->about($ctx))
                    ->readOnly(),
            );
    }

    public function renderFragment(string $fragmentId, PageContext $context): ?string
    {
        return null;
    }

    private function update(PageContext $context): ActionResult
    {
        $key = $this->text($context, 'key');
        $value = $this->text($context, 'value');
        $revision = $this->revision($context);
        $theme = $this->theme($context);

        return $this->guard($theme, fn(): int => str_starts_with($key, self::BRAND_PREFIX)
            ? $this->editor->setBrand(substr($key, strlen(self::BRAND_PREFIX)), $value, $revision)
            : $this->editor->set($key, $value, $revision, $theme));
    }

    private function reset(PageContext $context): ActionResult
    {
        $key = $this->text($context, 'key');
        $theme = $this->theme($context);

        return $this->guard($theme, fn(): int => $this->editor->reset(
            $key === '' ? null : $key,
            $this->revision($context),
            $theme,
        ));
    }

    /** A frame block's inspector card: what it shows that lives outside Studio. */
    private function about(PageContext $context): ActionResult
    {
        $type = $this->text($context, 'type');
        $class = $this->sections->get($type);
        $about = $class !== null && is_subclass_of($class, ShellBlock::class)
            ? $class::about($this->text($context, 'slot'))
            : null;

        return ActionResult::make()->event(self::EVENT_ABOUT, ['type' => $type, 'about' => $about]);
    }

    private function guard(string $theme, callable $mutation): ActionResult
    {
        try {
            $mutation();
        } catch (StaleRevisionException) {
            return ActionResult::make()
                ->toast(__('studio.theme.stale'), 'error')
                ->event(self::EVENT_STATE, $this->payload('stale', $theme));
        } catch (\InvalidArgumentException) {
            return ActionResult::make()
                ->toast(__('studio.frame.panel.invalid'), 'error')
                ->event(self::EVENT_STATE, $this->payload('invalid', $theme));
        }

        return ActionResult::make()->event(self::EVENT_STATE, $this->payload('draft', $theme));
    }

    /** Only `state` carries the labelled schema (the canvas may now show a theme with other settings); answers ride HX-Trigger. */
    private function payload(string $status, string $theme, bool $schema = false): array
    {
        $state = $this->editor->state($theme);
        $payload = [
            'status' => $status,
            'revision' => $state['revision'],
            'theme' => $state['theme'],
            'name' => $state['name'],
            'own' => $state['own'],
            'values' => $state['values'],
            'brand' => $state['brand'],
            'dirty' => $state['dirty'],
        ];

        return $schema ? $payload + ['schema' => StudioBoot::frame($state)['schema']] : $payload;
    }

    /** The canvas's theme when it names one that exists, else the active one. */
    private function theme(PageContext $context): string
    {
        return $this->schema->edited($this->text($context, 'theme'));
    }

    private function revision(PageContext $context): int
    {
        $revision = $context->input('revision', 0); // @mago-expect analysis:mixed-assignment — request input is untyped

        return is_numeric($revision) ? (int) $revision : 0;
    }

    private function text(PageContext $context, string $key): string
    {
        $value = $context->input($key, ''); // @mago-expect analysis:mixed-assignment — request input is untyped

        return is_scalar($value) ? trim((string) $value) : '';
    }
}
