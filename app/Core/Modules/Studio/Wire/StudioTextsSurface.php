<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Wire;

use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Modules\Sections\Document\StaleRevisionException;
use Flute\Core\Modules\Studio\Texts\TextOverrides;
use Flute\Core\Wire\Contracts\StaffSurface;

/**
 * Translation overrides from the canvas. Publishing is the shared site publish: texts are one more layer of the same draft.
 */
final class StudioTextsSurface implements StaffSurface
{
    public const SURFACE_ID = 'studio.texts';

    public const PERMISSION = 'sections.edit';

    public const EVENT_STATE = 'studio:texts.state';

    private const KEYS_MAX = 20;

    public function __construct(
        private readonly TextOverrides $texts,
    ) {
    }

    public function id(): string
    {
        return self::SURFACE_ID;
    }

    public function authorize(PageContext $context): bool
    {
        return function_exists('user') && user()->can(self::PERMISSION);
    }

    public function actions(PageContext $context): ActionRegistry
    {
        return (new ActionRegistry())
            ->register(ActionDescriptor::make('set')
                ->authorize(self::PERMISSION)
                ->handler(fn(PageContext $ctx) => $this->set($ctx)))
            ->register(ActionDescriptor::make('reset')
                ->authorize(self::PERMISSION)
                ->handler(fn(PageContext $ctx) => $this->reset($ctx)))
            ->register(ActionDescriptor::make('keys')
                ->readOnly()
                ->authorize(self::PERMISSION)
                ->handler(fn(PageContext $ctx) => $this->keys($ctx)));
    }

    public function renderFragment(string $fragmentId, PageContext $context): ?string
    {
        return null;
    }

    private function set(PageContext $context): ActionResult
    {
        return $this->guard(fn(): int => $this->texts->set(
            $this->text($context, 'locale'),
            $this->text($context, 'key'),
            $this->text($context, 'value'),
            $this->revision($context),
        ));
    }

    private function reset(PageContext $context): ActionResult
    {
        return $this->guard(fn(): int => $this->texts->reset(
            $this->text($context, 'locale'),
            $this->text($context, 'key'),
            $this->revision($context),
        ));
    }

    /**
     * Original and current draft text for each asked key, for the editor's popover.
     *
     * @mago-ignore analysis:mixed-assignment
     */
    private function keys(PageContext $context): ActionResult
    {
        $locale = $this->text($context, 'locale');
        $asked = $context->input('keys', []);
        $overrides = $this->texts->list($locale);
        $keys = [];

        foreach (array_slice(is_array($asked) ? $asked : [], 0, self::KEYS_MAX) as $key) {
            $key = is_string($key) ? $key : '';

            try {
                $keys[$key] = [
                    'original' => $this->texts->original($locale, $key),
                    'value' => $overrides[$key] ?? null,
                ];
            } catch (\InvalidArgumentException) {
                continue;
            }
        }

        return ActionResult::make()->event(self::EVENT_STATE, [
            'status' => 'keys',
            'revision' => $this->texts->revision(),
            'keys' => $keys,
        ]);
    }

    /** @param callable(): int $mutation */
    private function guard(callable $mutation): ActionResult
    {
        try {
            $revision = $mutation();
        } catch (StaleRevisionException) {
            return $this->failure('stale', __('studio.theme.stale'));
        } catch (\InvalidArgumentException $e) {
            $reason = $e->getMessage();

            return (
                str_starts_with($reason, 'missing:')
                    ? $this->failure('missing', __('studio.texts.missing', ['list' => substr($reason, 8)]))
                    : $this->failure($reason, __('studio.texts.invalid_' . $reason))
            );
        }

        return ActionResult::make()->event(self::EVENT_STATE, ['status' => 'draft', 'revision' => $revision]);
    }

    private function failure(string $status, string $message): ActionResult
    {
        return ActionResult::make()
            ->toast($message, 'error')
            ->event(self::EVENT_STATE, [
                'status' => $status,
                'message' => $message,
                'revision' => $this->texts->revision(),
            ]);
    }

    private function revision(PageContext $context): int
    {
        $revision = $context->input('revision', 0); // @mago-expect analysis:mixed-assignment — request input is untyped

        return is_numeric($revision) ? (int) $revision : 0;
    }

    private function text(PageContext $context, string $key): string
    {
        $value = $context->input($key, ''); // @mago-expect analysis:mixed-assignment — request input is untyped

        return is_scalar($value) ? (string) $value : '';
    }
}
